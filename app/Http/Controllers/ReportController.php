<?php

namespace App\Http\Controllers;

use App\Inventory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ReportController extends Controller
{
    private const REPORTS = [
        'stock' => 'Stock summary', 'suppliers' => 'Supplier directory', 'deliveries' => 'Delivery history',
        'expiry' => 'Expiry watch', 'activity' => 'Activity log',
    ];

    public function dashboard(Request $request)
    {
        $active = Inventory::stock()->where('i.active', true);
        $items = (clone $active)->count();
        $value = Inventory::stock()->sum(DB::raw('COALESCE(balance.on_hand, 0) * i.average_cost'));
        $low = (clone $active)->whereRaw('COALESCE(balance.available, 0) < i.reorder_level');
        $lowCount = (clone $low)->count();
        $lowItems = $low->orderBy('i.name')->limit(6)->get();
        $recentItems = (clone $active)->orderByDesc('i.id')->limit(5)->get();
        $near = $this->expiryRows()->where('b.expiry_date', '>', Inventory::today())->count();
        $expired = Inventory::expired()->count();
        $categories = DB::table('categories as c')->join('items as i', 'i.category_id', '=', 'c.id')
            ->where('i.active', true)->selectRaw('c.name, COUNT(*) AS total')
            ->groupBy('c.id', 'c.name')->orderByDesc('total')->limit(6)->get();
        $recent = DB::table('inventory_transactions as t')->join('users as u', 'u.id', '=', 't.actor_id')
            ->whereNull('t.archived_at')->latest('t.id')->limit(6)->get(['t.*', 'u.name as actor']);
        $movements = $this->movements();
        $admin = $request->user()->can('admin');
        $orders = $admin ? DB::table('purchase_orders')->whereIn('status', ['draft', 'ordered', 'partial'])->count() : null;
        $requests = DB::table('permission_requests')->where('status', 'pending')
            ->when(! $admin, fn ($q) => $q->where('requester_id', $request->user()->id))->count();

        return view('dashboard', compact('items', 'value', 'lowCount', 'lowItems', 'recentItems', 'near',
            'expired', 'categories', 'recent', 'movements', 'orders', 'requests'));
    }

    private function movements(): array
    {
        $today = now('Asia/Manila')->startOfDay();
        $groups = DB::table('transaction_lines as l')->join('inventory_transactions as t', 't.id', '=', 'l.inventory_transaction_id')
            ->whereBetween('t.posted_on', [$today->copy()->subDays(6)->toDateString(), $today->toDateString()])
            ->selectRaw('t.posted_on, SUM(CASE WHEN l.quantity > 0 THEN l.quantity ELSE 0 END) AS received,
                SUM(CASE WHEN l.quantity < 0 THEN -l.quantity ELSE 0 END) AS issued')
            ->groupBy('t.posted_on')->get()->keyBy('posted_on');

        return array_map(function ($offset) use ($today, $groups) {
            $day = $today->copy()->subDays($offset);
            $record = $groups->get($day->toDateString());

            return ['label' => $day->format('D'), 'date' => $day->toDateString(),
                'received' => (int) ($record->received ?? 0), 'issued' => (int) ($record->issued ?? 0)];
        }, range(6, 0));
    }

    public function report(Request $request, string $type = 'stock')
    {
        $filters = $request->validate([
            'q' => 'nullable|string|max:120', 'from' => 'nullable|date_format:Y-m-d', 'to' => 'nullable|date_format:Y-m-d',
            'status' => 'nullable|in:all,near,expired,quarantined,low,on_order',
        ]);
        $term = '%'.($filters['q'] ?? '').'%';
        $status = $filters['status'] ?? 'all';
        $movements = null;
        $threshold = null;
        $total = null;
        $dateColumn = null;
        switch ($type) {
            case 'stock':
                $query = Inventory::stock()->where(fn ($q) => $q->where('i.name', 'like', $term)->orWhere('i.code', 'like', $term)->orWhere('c.name', 'like', $term));
                if ($status === 'low') {
                    $query->where('i.active', true)->whereRaw('COALESCE(balance.available, 0) < i.reorder_level');
                } elseif ($status === 'on_order') {
                    $query->where('pending.incoming', '>', 0);
                }
                $total = (clone $query)->sum(DB::raw('COALESCE(balance.on_hand, 0) * i.average_cost'));
                $query->orderBy('i.name');
                $movements = $this->movements();
                break;

            case 'suppliers':
                $query = DB::table('suppliers')->where(fn ($q) => $q->where('name', 'like', $term)->orWhere('contact_person', 'like', $term))->orderBy('name');
                break;

            case 'deliveries':
                $query = DB::table('inventory_transactions as t')->join('suppliers as s', 's.id', '=', 't.supplier_id')
                    ->leftJoin('purchase_orders as o', 'o.id', '=', 't.purchase_order_id')
                    ->where('t.type', 'in')
                    ->where(fn ($q) => $q->where('s.name', 'like', $term)->orWhere('t.reference', 'like', $term)->orWhere('o.reference', 'like', $term))
                    ->select('t.id', 't.posted_on', 't.reference', 's.name as supplier', 'o.reference as order_reference')
                    ->orderByDesc('t.posted_on')->orderByDesc('t.id');
                $dateColumn = 't.posted_on';
                break;

            case 'activity':
                $query = DB::table('activity_logs as l')->leftJoin('users as u', 'u.id', '=', 'l.actor_id')
                    ->where(fn ($q) => $q->where('l.action', 'like', $term)->orWhere('l.subject', 'like', $term)->orWhere('u.name', 'like', $term))
                    ->select('l.*', 'u.name as actor')->latest('l.id');
                if (! $request->user()->can('admin')) {
                    $query->where(fn ($q) => $q->where('l.actor_id', auth()->id())->orWhereIn('l.action', ['stock_in', 'stock_out', 'stock_adjustment', 'stock_reversal', 'expiry_cleanup']));
                }
                $dateColumn = 'l.created_at';
                break;

            case 'expiry':
                $threshold = $this->threshold();
                $query = $this->expiryRows()->where(fn ($q) => $q->where('i.name', 'like', $term)->orWhere('b.lot', 'like', $term)->orWhere('i.code', 'like', $term));
                if ($status === 'near') {
                    $query->where('b.expiry_date', '>', Inventory::today());
                } elseif ($status === 'expired') {
                    $query->where('b.expiry_date', '<=', Inventory::today());
                } elseif ($status === 'quarantined') {
                    $query->where('b.quarantined', true);
                }
                $dateColumn = 'b.expiry_date';
                break;
        }
        if ($dateColumn) {
            foreach (['from' => '>=', 'to' => '<='] as $filter => $operator) {
                if (! empty($filters[$filter])) {
                    $query->whereDate($dateColumn, $operator, $filters[$filter]);
                }
            }
        }

        return view('report', [
            'type' => $type, 'title' => self::REPORTS[$type], 'reports' => self::REPORTS,
            'rows' => $query->paginate(20)->withQueryString(), 'movements' => $movements, 'threshold' => $threshold,
            'total' => $total, 'status' => $status, 'filterDate' => $dateColumn !== null,
        ]);
    }

    private function threshold(): int
    {
        return (int) (DB::table('inventory_settings')->where('id', 1)->value('near_expiry_days') ?? 90);
    }

    private function expiryRows()
    {
        return DB::table('stock_batches as b')->join('items as i', 'i.id', '=', 'b.item_id')
            ->where('i.expiry_tracked', true)->where('b.remaining', '>', 0)
            ->where('b.expiry_date', '<=', now('Asia/Manila')->addDays($this->threshold())->toDateString())
            ->select('b.*', 'i.name', 'i.code')->orderBy('b.expiry_date')->orderBy('b.id');
    }

    public function cleanupPreview(Request $request)
    {
        $rows = Inventory::expired()->where('b.quarantined', false)->orderBy('b.id')->limit(100)
            ->get(['b.id', 'b.lot', 'b.expiry_date', 'b.remaining', 'i.name']);
        $ids = $rows->pluck('id')->all();
        $previewToken = hash('sha256', json_encode($ids, JSON_THROW_ON_ERROR));
        $request->session()->put('expiry_preview', ['token' => $previewToken, 'ids' => $ids]);

        return view('cleanup', compact('rows', 'previewToken'));
    }

    public function cleanup(Request $request)
    {
        $data = $request->validate(['confirm' => 'accepted', 'preview' => 'required|string|size:64']);
        $preview = $request->session()->get('expiry_preview', []);
        if (empty($preview['ids']) || ! hash_equals($preview['token'], $data['preview'])) {
            throw ValidationException::withMessages(['confirm' => 'Refresh the cleanup preview before confirming.']);
        }
        $ids = $preview['ids'];
        $changed = DB::transaction(function () use ($ids) {
            $eligible = Inventory::expired()->where('b.quarantined', false)->whereIn('b.id', $ids)
                ->orderBy('b.id')->lockForUpdate()->pluck('b.id');
            $count = DB::table('stock_batches')->whereIn('id', $eligible)->update(['quarantined' => true]);
            if ($count > 0) {
                Inventory::audit('expiry_cleanup', 'stock_batches', null, ['batch_ids' => $eligible->all(), 'count' => $count]);
            }

            return $count;
        }, 3);
        $request->session()->forget('expiry_preview');

        return redirect('/reports/expiry')->with('status', "$changed expired batches quarantined.");
    }

    public function expirySettings(Request $request)
    {
        $data = $request->validate(['near_expiry_days' => 'required|integer|min:1|max:730']);
        DB::transaction(function () use ($data) {
            DB::table('inventory_settings')->updateOrInsert(['id' => 1], $data);
            Inventory::audit('expiry_settings_updated', 'inventory_settings', 1, $data);
        });

        return back()->with('status', 'Expiry threshold saved.');
    }
}
