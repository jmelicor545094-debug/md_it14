@extends('layout')
@section('title', $title)
@section('content')
@php
    $printFilters = ['Search' => $filters['q'] ?? null];
    if ($filterDate) {
        $printFilters += ['From' => $filters['from'] ?? null, 'To' => $filters['to'] ?? null];
    }
    $statusLabels = $type === 'stock' ? ['low' => 'Low stock', 'on_order' => 'On order'] :
        ($type === 'expiry' ? ['near' => 'Near expiry', 'expired' => 'Expired', 'quarantined' => 'Quarantined'] : []);
    $printFilters['Status'] = $statusLabels[$status] ?? null;
@endphp
@include('partials.document-print', ['landscape' => in_array($type, ['deliveries','activity'], true)])
@include('partials.page', ['heading' => $title, 'subtitle' => $type === 'expiry' ? 'Expiry-tracked batches within the '.$threshold.'-day warning window.' : null, 'action' => $type === 'expiry' && auth()->user()->can('admin') ? ['/expiry/cleanup', 'Preview expired cleanup'] : null])
<div class="tabs no-print">
    @foreach($reports as $key => $label)<a href="{{ url('/reports/'.$key) }}" class="{{ $key === $type ? 'current' : '' }}">{{ $label }}</a>@endforeach
    <a href="{{ url('/transactions?view=all') }}">All transactions</a>
    <a href="{{ url('/transactions?view=archived') }}">Archived transactions</a>
    <button type="button" class="secondary" data-print>Print current page</button>
</div>
@if($type === 'expiry')
    @can('admin')
    <section class="panel no-print"><form class="filter" method="post" action="{{ url('/expiry/settings') }}">
        @csrf<label class="field">Near-expiry warning (days)<input type="number" name="near_expiry_days" value="{{ old('near_expiry_days', $threshold) }}" min="1" max="730" required></label><div><button class="secondary">Save threshold</button></div>
    </form></section>
    @endcan
@endif
<div class="report-band">
    <div><strong>{{ number_format($rows->total()) }}</strong><span>{{ $type === 'expiry' ? 'Matching batches' : 'Matching records' }}</span></div>
    @if($type === 'stock')<div><strong>₱{{ number_format($total,2) }}</strong><span>Filtered inventory value</span></div>@endif
    @if($type === 'expiry')<div><strong>{{ $threshold }} days</strong><span>Configured warning window</span></div>@endif
</div>
@if($movements)
    <section class="panel"><div class="section-title"><h2>Daily stock movements</h2><small>Last 7 days · Units</small></div>@include('partials.movements')</section>
    <div class="split">
        <section class="panel">@include('partials.category-value')</section>
        <section class="panel">@include('partials.expiry-risk')</section>
    </div>
@endif
<section class="panel {{ $type === 'stock' ? 'stock-ledger' : '' }}">
    @if($type === 'stock')<h2 class="print-only">Stock balances</h2>@endif
    <form method="get" class="filter">
        <label class="field">Search<input name="q" value="{{ request('q') }}"></label>
        @if($filterDate)
            <label class="field">From<input type="date" name="from" value="{{ request('from') }}"></label>
            <label class="field">To<input type="date" name="to" value="{{ request('to') }}"></label>
        @endif
        @if(in_array($type, ['stock','expiry'], true))
            <label class="field">Filter<select name="status">
                @foreach(($type === 'stock' ? ['all'=>'All items','low'=>'Low stock','on_order'=>'On order'] : ['all'=>'All expiry alerts','near'=>'Near expiry','expired'=>'Expired','quarantined'=>'Quarantined']) as $key => $label)
                    <option value="{{ $key }}" @selected($status === $key)>{{ $label }}</option>
                @endforeach
            </select></label>
        @endif
        <div class="actions"><button class="secondary">Apply filters</button><a href="{{ url('/reports/'.$type) }}">Reset</a>
            @if($type !== 'suppliers')@include('partials.export-excel')@endif
        </div>
    </form>
    @if($total !== null)<p><strong>Filtered inventory value</strong> ₱{{ number_format($total, 2) }} <small>· PHP · On-hand units valued at moving average cost</small></p>@endif
    <div class="table-wrap"><table>
    @switch($type)
    @case('stock')
        <thead><tr><th>Item</th><th>Category</th><th class="num">Available</th><th class="num">On hand</th><th class="num">On order</th><th class="num">Reorder level</th><th class="num">Avg. cost</th><th class="num">Value</th></tr></thead><tbody>
        @forelse($rows as $row)
            <tr><td>{{ $row->name }}<small>{{ $row->code }} · {{ $row->unit }}{{ $row->active ? '' : ' · Inactive' }}</small></td><td>{{ $row->category }}</td><td class="num">{{ $row->available }}@if($row->active)<small class="print-only stock-label">{{ $row->available <= 0 ? 'Out of stock' : ($row->available < $row->reorder_level ? 'Low stock' : 'In stock') }}</small>@endif</td><td class="num">{{ $row->on_hand }}</td><td class="num">{{ $row->on_order }}</td><td class="num">{{ $row->reorder_level }}</td><td class="num">₱{{ number_format($row->average_cost, 2) }}</td><td class="num">₱{{ number_format($row->value, 2) }}</td></tr>
        @empty<tr><td colspan="8" class="empty">No matching stock records.</td></tr>@endforelse
        @break
    @case('expiry')
        <thead><tr><th>Item</th><th>Internal Batch ID</th><th>Manufacturer lot</th><th>Expiry</th><th class="num">Remaining</th><th>Status</th></tr></thead><tbody>
        @forelse($rows as $row)
            @php($expired = $row->expiry_date <= \App\Inventory::today())
            <tr><td>{{ $row->name }}<small>{{ $row->code }}</small></td><td>{{ \App\Inventory::batchReference($row->id) }}</td><td>{{ $row->lot ?? 'Not specified' }}</td><td>{{ $row->expiry_date }}</td><td class="num">{{ $row->remaining }}</td><td><span class="tag {{ $expired ? 'bad' : 'warn' }}">{{ $row->quarantined ? 'Quarantined' : ($expired ? 'Expired' : 'Near expiry') }}</span></td></tr>
        @empty<tr><td colspan="6" class="empty">No matching expiry alerts.</td></tr>@endforelse
        @break
    @case('suppliers')
        <thead><tr><th>Supplier</th><th>Contact</th><th>Address</th><th>Delivery schedule</th><th>Status</th></tr></thead><tbody>
        @forelse($rows as $row)
            <tr><td><strong>{{ $row->name }}</strong></td><td>{{ $row->contact_person ?: '-' }}<small>{{ $row->phone }} {{ $row->email }}</small></td><td>{{ $row->address ?: '-' }}</td><td>{{ blank($row->delivery_schedule) ? 'Not specified' : $row->delivery_schedule }}</td><td>{{ $row->active ? 'Active' : 'Inactive' }}</td></tr>
        @empty<tr><td colspan="5" class="empty">No matching suppliers.</td></tr>@endforelse
        @break
    @case('deliveries')
        <thead><tr><th>Receipt</th><th>Date</th><th>Supplier</th><th>Purchase order</th></tr></thead><tbody>
        @forelse($rows as $row)
            <tr><td><a class="mono" href="{{ url('/transactions/'.$row->id) }}">{{ $row->reference }}</a></td><td>{{ $row->posted_on }}</td><td>{{ $row->supplier }}</td><td class="mono">{{ $row->order_reference ?? '—' }}</td></tr>
        @empty<tr><td colspan="4" class="empty">No matching deliveries.</td></tr>@endforelse
        @break
    @case('activity')
        <thead><tr><th>Time</th><th>Actor</th><th>Action</th><th>Record</th>@can('admin')<th>Details</th>@endcan</tr></thead><tbody>
        @forelse($rows as $row)
            <tr>
                <td>{{ $row->created_at }}</td>
                <td>{{ $row->actor ?? 'System' }}</td>
                <td>{{ ucfirst(str_replace('_',' ',$row->action)) }}</td>
                <td>{{ str_replace('_',' ',$row->subject) }} {{ $row->subject_id ? '#'.$row->subject_id : '' }}</td>
                @can('admin')
                    @php($adjustment = $row->action === 'stock_adjustment' ? json_decode($row->details ?? '', true) : null)
                    <td>
                        @if(isset($adjustment['batch_id'], $adjustment['reason'], $adjustment['before_quantity'], $adjustment['after_quantity']))
                            <small>{{ $adjustment['reason'] }} · {{ \App\Inventory::batchReference($adjustment['batch_id']) }} · {{ $adjustment['before_quantity'] }} → {{ $adjustment['after_quantity'] }}</small>
                            @if(filled($adjustment['notes'] ?? null))<small>{{ $adjustment['notes'] }}</small>@endif
                        @else
                            <small>{{ $row->details && $row->details !== '[]' ? $row->details : '-' }}</small>
                        @endif
                    </td>
                @endcan
            </tr>
        @empty<tr><td colspan="5" class="empty">No matching activity.</td></tr>@endforelse
        @break
    @endswitch
    </tbody></table></div>
    @include('partials.pages')
</section>

@endsection
