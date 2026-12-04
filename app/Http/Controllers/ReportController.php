<?php

namespace App\Http\Controllers;

use App\DashboardSeries;
use App\ExcelExport;
use App\Inventory;
use App\PermissionGrant;
use Illuminate\Database\Query\Builder;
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
        $threshold = $this->threshold();
        $near = $this->expiryRows($threshold)->where('b.expiry_date', '>', Inventory::today())->count();
        $expired = Inventory::expired()->count();
        $categories = DB::table('categories as c')->join('items as i', 'i.category_id', '=', 'c.id')
            ->where('i.active', true)->selectRaw('c.name, COUNT(*) AS total')
            ->groupBy('c.id', 'c.name')->orderByDesc('total')->limit(6)->get();
        $recent = DB::table('inventory_transactions as t')->join('users as u', 'u.id', '=', 't.actor_id')
            ->when($request->user()->cannot(PermissionGrant::VIEW_ADJUSTMENTS),
                fn ($query) => $query->whereNotExists(Inventory::adjustmentRecords()->whereColumn('adjustment_record.id', 't.id')))
            ->whereNull('t.archived_at')->latest('t.id')->limit(6)->get(['t.*', 'u.name as actor']);
        $movements = $this->movements();
        $categoryValues = $this->categoryValues();
        $expiryRisk = $this->expiryRisk($threshold);
        $admin = $request->user()->can('admin');
        $orders = $admin ? DB::table('purchase_orders')->whereIn('status', ['draft', 'ordered', 'partial'])->count() : null;
        $requests = DB::table('permission_requests')->where('status', 'pending')
            ->when(! $admin, fn ($q) => $q->where('requester_id', $request->user()->id))->count();

        $currentYear = now('Asia/Manila')->year;
        $year = (int) ($request->validate(['year' => 'nullable|integer|between:1900,2100'])['year'] ?? $currentYear);
        $months = DashboardSeries::months($year);
        $coverage = DashboardSeries::coverage();
        $history = DashboardSeries::history();
        $change = $history ? bcsub($history[29]['value'], $history[22]['value'], 6) : null;
        $annualOrders = $admin ? DashboardSeries::purchases($year) : [];
        $riskUnits = $this->expiryRisk($threshold, true);
        return response()->view('dashboard', compact('year','currentYear','months','coverage','history','change','annualOrders','riskUnits','items', 'value', 'lowCount', 'lowItems', 'recentItems', 'near',
            'expired', 'categories', 'recent', 'movements', 'categoryValues', 'expiryRisk', 'threshold',
            'orders', 'requests'))->header('Cache-Control', 'private, no-store');
    }

    private function movements(): array
    {
        $today = now('Asia/Manila')->startOfDay();
        $groups = DB::table('transaction_lines as l')->join('inventory_transactions as t', 't.id', '=', 'l.inventory_transaction_id')
            ->whereBetween('t.posted_on', [$today->copy()->subDays(6)->toDateString(), $today->toDateString()])
            ->whereIn('t.type', ['in', 'out'])
            ->selectRaw("t.posted_on, SUM(CASE WHEN t.type = 'in' THEN l.quantity ELSE 0 END) AS received,
                SUM(CASE WHEN t.type = 'out' THEN -l.quantity ELSE 0 END) AS issued")
            ->groupBy('t.posted_on')->get()->keyBy('posted_on');

        return array_map(function ($offset) use ($today, $groups) {
            $day = $today->copy()->subDays($offset);
            $record = $groups->get($day->toDateString());

            return ['label' => $day->format('D'), 'date' => $day->toDateString(),
                'received' => (int) ($record->received ?? 0), 'issued' => (int) ($record->issued ?? 0)];
        }, range(6, 0));
    }

    private function categoryValues(): array
    {
        return DB::query()->fromSub(Inventory::stock(), 'stock')
            ->where('stock.on_hand', '>', 0)
            ->selectRaw('stock.category AS label, SUM(stock.value) AS value')
            ->groupBy('stock.category_id', 'stock.category')->orderByDesc('value')->orderBy('label')
            ->get()->map(function ($category) {
                $value = is_float($category->value) ? sprintf('%.6F', $category->value) : (string) $category->value;
                $rounded = bcadd($value, '0.005', 2);

                return ['label' => $category->label, 'value' => $value,
                    'formatted' => '₱'.preg_replace('/\B(?=(\d{3})+\.)/', ',', $rounded)];
            })->all();
    }

    private function expiryRisk(int $threshold, bool $units = false): array
    {
        $today = now('Asia/Manila')->startOfDay();
        $date = $today->toDateString();
        $within30 = $today->copy()->addDays(30)->toDateString();
        $windowEnd = $today->copy()->addDays(max(30, $threshold))->toDateString();
        $weight = $units ? 'b.remaining' : '1';
        $counts = Inventory::expiryTrackedBatches()->selectRaw("
            SUM(CASE WHEN b.expiry_date <= ? THEN {$weight} ELSE 0 END) AS expired,
            SUM(CASE WHEN b.expiry_date > ? AND b.expiry_date <= ? THEN {$weight} ELSE 0 END) AS within_30,
            SUM(CASE WHEN b.expiry_date > ? AND b.expiry_date <= ? THEN {$weight} ELSE 0 END) AS near,
            SUM(CASE WHEN b.expiry_date > ? THEN {$weight} ELSE 0 END) AS safe
        ", [$date, $date, $within30, $within30, $windowEnd, $windowEnd])->first();

        return [
            ['label' => 'Expired', 'count' => (int) $counts->expired],
            ['label' => 'Within 30 days', 'count' => (int) $counts->within_30],
            ['label' => $threshold > 30 ? "31–$threshold days" : '31+ days within the warning window', 'count' => (int) $counts->near],
            ['label' => 'Safe', 'count' => (int) $counts->safe],
        ];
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
                $query->orderBy('i.name')->orderBy('i.id');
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
                    $query->where('l.actor_id', $request->user()->id);
                }
                $dateColumn = 'l.created_at';
                break;

            case 'expiry':
                $threshold = $this->threshold();
                $query = $this->expiryRows($threshold)->where(fn ($q) => $q->where('i.name', 'like', $term)->orWhere('b.lot', 'like', $term)->orWhere('i.code', 'like', $term));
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

        if ($request->query('export') === 'xlsx') {
            abort_unless(in_array($type, ['stock', 'deliveries', 'expiry', 'activity'], true), 404);

            return $this->export($query, $type, $filters);
        }

        if ($type === 'stock') {
            $threshold = $this->threshold();
            $categoryValues = $this->categoryValues();
            $expiryRisk = $this->expiryRisk($threshold);
        }

        return response()->view('report', [
            'type' => $type, 'title' => self::REPORTS[$type], 'reports' => self::REPORTS,
            'categoryValues' => $categoryValues ?? [], 'expiryRisk' => $expiryRisk ?? [],
            'rows' => $query->paginate(20)->appends($filters), 'movements' => $movements, 'threshold' => $threshold,
            'total' => $total, 'status' => $status, 'filterDate' => $dateColumn !== null,
            'filters' => $filters,
        ])->header('Cache-Control', 'private, no-store');
    }

    private function export(Builder $query, string $type, array $filters)
    {
        switch ($type) {
            case 'stock':
                return ExcelExport::download($query, 'stock-summary', $filters,
                    ['SKU', 'Item', 'Category', 'Unit', 'Available', 'On hand', 'On order', 'Reorder level',
                        'Average cost (PHP)', 'Value (PHP)', 'Status'],
                    fn ($row) => [$row->code, $row->name, $row->category, $row->unit, $row->available,
                        $row->on_hand, $row->on_order, $row->reorder_level, ExcelExport::money($row->average_cost),
                        ExcelExport::money($row->value), $row->active ? 'Active' : 'Inactive'], range(4, 9));

            case 'deliveries':
                return ExcelExport::download($query, 'supplier-deliveries', $filters,
                    ['Receipt', 'Date', 'Supplier', 'Purchase order'],
                    fn ($row) => [$row->reference, $row->posted_on, $row->supplier, $row->order_reference]);

            case 'expiry':
                return ExcelExport::download($query, 'expiry', $filters,
                    ['SKU', 'Item', 'Internal Batch ID', 'Manufacturer lot', 'Expiry', 'Remaining', 'Status'],
                    fn ($row) => [$row->code, $row->name, Inventory::batchReference($row->id), $row->lot,
                        $row->expiry_date, $row->remaining, $row->quarantined ? 'Quarantined'
                            : ($row->expiry_date <= Inventory::today() ? 'Expired' : 'Near expiry')], [5]);

            case 'activity':
                // Do not include this download's audit entry or new entries arriving during streaming.
                $query->where('l.id', '<=', (clone $query)->max('l.id') ?? 0);

                // Raw details may contain contact data, account-change payloads, or tokens.
                return ExcelExport::download($query, 'activity-log', $filters,
                    ['Time', 'Actor', 'Action', 'Record'],
                    fn ($row) => [$row->created_at, $row->actor ?? 'System', ucfirst(str_replace('_', ' ', $row->action)),
                        str_replace('_', ' ', $row->subject).($row->subject_id ? ' #'.$row->subject_id : '')]);
        }
    }

    private function threshold(): int
    {
        return (int) (DB::table('inventory_settings')->where('id', 1)->value('near_expiry_days') ?? 90);
    }

    private function expiryRows(int $threshold)
    {
        return Inventory::expiryTrackedBatches()
            ->where('b.expiry_date', '<=', now('Asia/Manila')->addDays($threshold)->toDateString())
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
