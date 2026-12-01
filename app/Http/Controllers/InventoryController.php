<?php

namespace App\Http\Controllers;

use App\Inventory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class InventoryController extends Controller
{
    public function form(string $type)
    {
        return view('stock-form', [
            'type' => $type, 'order' => null, 'items' => Inventory::stock()->where('i.active', true)->orderBy('i.name')->get(),
            'suppliers' => DB::table('suppliers')->where('active', true)->orderBy('name')->get(),
        ]);
    }

    public function post(Request $request, Inventory $inventory, string $type)
    {
        $data = $this->movementData($request, $type, false);
        $id = $inventory->post($type, $data);

        return redirect('/transactions/'.$id)->with('status', 'Stock movement posted.');
    }

    private function movementData(Request $request, string $type, bool $linked): array
    {
        $rules = [
            'posted_on' => 'required|date_format:Y-m-d|before_or_equal:'.Inventory::today(),
            'notes' => 'nullable|string|max:2000', 'lines' => 'required|array|min:1|max:30',
            'lines.*.item_id' => ['required', 'integer', 'exists:items,id'],
            'lines.*.quantity' => 'required|integer|min:1|max:1000000',
        ];
        if ($type === 'in') {
            $rules += [
                'lines.*.lot' => 'required|string|max:100',
                'lines.*.expiry_date' => 'nullable|date_format:Y-m-d',
                'lines.*.unit_cost' => 'required|decimal:0,4|min:0|max:9999999',
            ];
            if (! $linked) {
                $rules['supplier_id'] = 'required|integer|exists:suppliers,id';
            }
        } else {
            $rules['requester'] = 'required|string|max:160';
        }

        return $request->validate($rules);
    }

    public function index(Request $request)
    {
        $query = DB::table('inventory_transactions as t')->join('users as u', 'u.id', '=', 't.actor_id')
            ->leftJoin('suppliers as s', 's.id', '=', 't.supplier_id')
            ->select('t.*', 'u.name as actor', 's.name as supplier');
        $filters = $request->validate([
            'q' => 'nullable|string|max:120', 'from' => 'nullable|date_format:Y-m-d',
            'to' => 'nullable|date_format:Y-m-d', 'type' => 'nullable|in:in,out,adjustment,reversal',
            'item' => 'nullable|integer', 'actor' => 'nullable|integer', 'supplier' => 'nullable|integer',
            'view' => 'nullable|in:active,archived,all', 'print' => 'nullable|in:1',
        ]);
        $view = $filters['view'] ?? 'active';
        if ($view === 'active') {
            $query->whereNull('t.archived_at');
        } elseif ($view === 'archived') {
            $query->whereNotNull('t.archived_at');
        }
        if (! empty($filters['q'])) {
            $term = '%'.$filters['q'].'%';
            $query->where(fn ($q) => $q->where('t.reference', 'like', $term)->orWhere('t.requester', 'like', $term));
        }
        foreach (['from' => '>=', 'to' => '<='] as $key => $operator) {
            if (! empty($filters[$key])) {
                $query->where('t.posted_on', $operator, $filters[$key]);
            }
        }
        foreach (['type' => 'type', 'actor' => 'actor_id', 'supplier' => 'supplier_id'] as $key => $column) {
            if (! empty($filters[$key])) {
                $query->where('t.'.$column, $filters[$key]);
            }
        }
        if (! empty($filters['item'])) {
            $query->whereExists(fn ($q) => $q->from('transaction_lines as l')
                ->whereColumn('l.inventory_transaction_id', 't.id')->where('l.item_id', $filters['item']));
        }

        return view('transactions', [
            'rows' => $query->orderByDesc('t.posted_on')->orderByDesc('t.id')->paginate(isset($filters['print']) ? 100 : 15)->withQueryString(),
            'items' => DB::table('items')->orderBy('name')->pluck('name', 'id'),
            'suppliers' => DB::table('suppliers')->orderBy('name')->pluck('name', 'id'),
            'actors' => DB::table('users')->orderBy('name')->pluck('name', 'id'), 'mode' => $view,
        ]);
    }

    public function receipt(int $id)
    {
        $transaction = DB::table('inventory_transactions as t')->join('users as u', 'u.id', '=', 't.actor_id')
            ->leftJoin('suppliers as s', 's.id', '=', 't.supplier_id')
            ->select('t.*', 'u.name as actor', 's.name as supplier')->where('t.id', $id)->first();
        abort_unless($transaction, 404);
        $lines = DB::table('transaction_lines as l')->join('items as i', 'i.id', '=', 'l.item_id')
            ->join('stock_batches as b', 'b.id', '=', 'l.stock_batch_id')
            ->where('l.inventory_transaction_id', $id)->orderBy('l.id')
            ->select('l.*', 'i.name', 'i.code', 'i.unit', 'b.lot', 'b.expiry_date')->get();
        $reversal = DB::table('inventory_transactions')->where('reverses_id', $id)->first();

        return view('receipt', compact('transaction', 'lines', 'reversal'));
    }

    public function archive(Request $request, int $id)
    {
        $data = $request->validate(['archived' => 'required|boolean']);
        DB::transaction(function () use ($id, $data) {
            $record = DB::table('inventory_transactions')->lockForUpdate()->find($id);
            abort_unless($record, 404);
            if ((bool) $record->archived_at !== (bool) $data['archived']) {
                DB::table('inventory_transactions')->where('id', $id)->update(['archived_at' => $data['archived'] ? now() : null]);
                Inventory::audit($data['archived'] ? 'archived' : 'restored', 'inventory_transactions', $id);
            }
        });

        return back()->with('status', 'Archive status saved.');
    }

    public function reverse(Request $request, Inventory $inventory, int $id)
    {
        $data = $request->validate(['reason' => 'required|string|max:2000']);
        $reversal = $inventory->reverse($id, $data['reason']);

        return redirect('/transactions/'.$reversal)->with('status', 'Reversal posted.');
    }

    public function adjustForm()
    {
        $batches = DB::table('stock_batches as b')->join('items as i', 'i.id', '=', 'b.item_id')
            ->orderBy('i.name')->orderByDesc('b.received_on')->get(['b.*', 'i.name']);

        return view('adjustment', compact('batches'));
    }

    public function adjust(Request $request, Inventory $inventory)
    {
        $data = $request->validate([
            'batch_id' => 'required|integer|exists:stock_batches,id',
            'direction' => 'required|in:increase,decrease',
            'quantity' => 'required|integer|min:1|max:1000000', 'notes' => 'required|string|max:2000',
        ]);
        $id = $inventory->adjust($data);

        return redirect('/transactions/'.$id)->with('status', 'Stock adjustment posted.');
    }

    public function orders(Request $request)
    {
        $query = DB::table('purchase_orders as o')->join('suppliers as s', 's.id', '=', 'o.supplier_id')
            ->select('o.*', 's.name as supplier');
        if ($request->filled('q')) {
            $term = '%'.$request->string('q')->limit(120, '').'%';
            $query->where(fn ($q) => $q->where('o.reference', 'like', $term)->orWhere('s.name', 'like', $term));
        }
        if (in_array($request->query('status'), ['draft', 'ordered', 'partial', 'received', 'cancelled'], true)) {
            $query->where('o.status', $request->query('status'));
        }

        return view('orders', ['rows' => $query->latest('o.id')->paginate(15)->withQueryString()]);
    }

    public function orderForm()
    {
        $items = $this->lowStock()->orderBy('i.name')->get();
        $suppliers = DB::table('suppliers')->where('active', true)->orderBy('name')->get();

        return view('order-form', compact('items', 'suppliers'));
    }

    private function lowStock()
    {
        return Inventory::stock()->where('i.active', true)->whereRaw('COALESCE(balance.available, 0) < i.reorder_level');
    }

    public function saveOrder(Request $request)
    {
        $data = $request->validate([
            'supplier_id' => ['required', 'integer', Rule::exists('suppliers', 'id')->where('active', true)],
            'notes' => 'nullable|string|max:2000', 'lines' => 'required|array|min:1|max:30',
            'lines.*.item_id' => 'required|integer|distinct|exists:items,id',
            'lines.*.quantity' => 'required|integer|min:1|max:1000000',
        ]);
        $id = DB::transaction(function () use ($data) {
            $ids = array_column($data['lines'], 'item_id');
            DB::table('items')->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get();
            if ($this->lowStock()->whereIn('i.id', $ids)->count() !== count($ids)) {
                throw ValidationException::withMessages(['lines' => 'Choose active items below their reorder level.']);
            }
            $id = DB::table('purchase_orders')->insertGetId([
                'reference' => Inventory::reference('PO'), 'supplier_id' => $data['supplier_id'],
                'actor_id' => auth()->id(), 'notes' => $data['notes'] ?? null, 'status' => 'draft',
                'created_at' => now(), 'updated_at' => now(),
            ]);
            foreach ($data['lines'] as $line) {
                DB::table('purchase_order_lines')->insert([
                    'purchase_order_id' => $id, 'item_id' => $line['item_id'], 'ordered' => $line['quantity'],
                ]);
            }
            Inventory::audit('order_created', 'purchase_orders', $id, ['status' => 'draft']);

            return $id;
        }, 3);

        return redirect('/orders/'.$id)->with('status', 'Draft purchase order created.');
    }

    public function order(int $id)
    {
        $order = $this->getOrder($id);
        $items = $this->orderLines($id)->get()->keyBy('id');
        $receipts = DB::table('inventory_transactions')->where('purchase_order_id', $id)->latest('id')->get();
        $history = DB::table('activity_logs as l')->leftJoin('users as u', 'u.id', '=', 'l.actor_id')
            ->where('l.subject', 'purchase_orders')->where('l.subject_id', $id)
            ->latest('l.id')->get(['l.*', 'u.name as actor']);

        return view('order', compact('order', 'items', 'receipts', 'history'));
    }

    private function getOrder(int $id)
    {
        $order = DB::table('purchase_orders as o')->join('suppliers as s', 's.id', '=', 'o.supplier_id')
            ->select('o.*', 's.name as supplier')->where('o.id', $id)->first();
        abort_unless($order, 404);

        return $order;
    }

    private function orderLines(int $id)
    {
        return DB::table('purchase_order_lines as l')->join('items as i', 'i.id', '=', 'l.item_id')
            ->where('l.purchase_order_id', $id)->select('i.*', 'l.ordered', 'l.received')->orderBy('i.name');
    }

    public function orderStatus(Request $request, int $id)
    {
        $data = $request->validate(['status' => 'required|in:ordered,cancelled', 'reason' => 'required_if:status,cancelled|nullable|string|max:2000']);
        DB::transaction(function () use ($id, $data) {
            $order = DB::table('purchase_orders')->lockForUpdate()->find($id);
            abort_unless($order, 404);
            $allowed = $data['status'] === 'ordered' ? ['draft'] : ['draft', 'ordered', 'partial'];
            if (! in_array($order->status, $allowed, true)) {
                throw ValidationException::withMessages(['status' => 'That status change is unavailable.']);
            }
            DB::table('purchase_orders')->where('id', $id)->update(['status' => $data['status'], 'updated_at' => now()]);
            Inventory::audit('order_status_changed', 'purchase_orders', $id, $data + ['previous' => $order->status]);
        });

        return back()->with('status', 'Purchase order updated.');
    }

    public function receiveForm(int $id)
    {
        $order = $this->getOrder($id);
        abort_unless(in_array($order->status, ['ordered', 'partial'], true), 409);
        $items = $this->orderLines($id)->whereColumn('l.received', '<', 'l.ordered')->get();

        return view('stock-form', ['type' => 'in', 'order' => $order, 'items' => $items, 'suppliers' => collect()]);
    }

    public function receive(Request $request, Inventory $inventory, int $id)
    {
        $data = $this->movementData($request, 'in', true);
        $transaction = $inventory->post('in', $data, $id);

        return redirect('/transactions/'.$transaction)->with('status', 'Delivery received.');
    }
}
