@extends('layout')
@section('title', $adjustmentHistory ? 'Stock Adjustment History' : 'Transactions')
@section('content')
@php
    $path = $adjustmentHistory ? '/transactions/adjustments' : '/transactions';
    $views = ['active' => 'Active', 'archived' => 'Archived', 'all' => $adjustmentHistory ? 'All adjustments' : 'All transactions'];
    $types = ['in' => 'Stock-in', 'out' => 'Stock-out', 'adjustment' => 'Adjustment', 'reversal' => 'Reversal'];
    $filterTypes = $adjustmentHistory ? ['adjustment' => 'Adjustment', 'reversal' => 'Reversal'] : $types;
@endphp
@include('partials.document-print', ['landscape' => true, 'printFilters' => [
    'View' => $views[$mode], 'Search' => $filters['q'] ?? null, 'From' => $filters['from'] ?? null, 'To' => $filters['to'] ?? null,
    'Type' => $types[$filters['type'] ?? ''] ?? null, 'Item' => $items->get($filters['item'] ?? null),
    'Supplier' => $suppliers->get($filters['supplier'] ?? null), 'Recorded by' => $actors->get($filters['actor'] ?? null),
]])
@include('partials.page', [
    'heading' => $adjustmentHistory ? 'Stock Adjustment History' : 'Transactions',
    'subtitle' => $adjustmentHistory ? 'Review stock adjustments and their reversals.' : 'Search posted stock movements and open printable records.',
])
<div class="tabs no-print">
    @if($adjustmentHistory)
        <a href="{{ url('/transactions') }}">Transactions</a>
    @endif
    @foreach($views as $key => $label)
        <a href="{{ url($path.'?view='.$key) }}" class="{{ $mode === $key ? 'current' : '' }}">{{ $label }}</a>
    @endforeach
    @if(!$adjustmentHistory && $canViewAdjustments)
        <a href="{{ url('/transactions/adjustments') }}">Stock Adjustment History</a>
    @endif
    <button class="secondary" type="button" data-print>Print current page</button>
</div>
<section class="panel">
    <form class="filter" method="get">
        <input type="hidden" name="view" value="{{ $mode }}">
        <label class="field">Search<input name="q" value="{{ request('q') }}" placeholder="Reference or requester"></label>
        <label class="field">From<input type="date" name="from" value="{{ request('from') }}"></label>
        <label class="field">To<input type="date" name="to" value="{{ request('to') }}"></label>
        <label class="field">Type<select name="type"><option value="">All types</option>@foreach($filterTypes as $key => $label)@if($key !== 'adjustment' || $canViewAdjustments)<option value="{{ $key }}" @selected(request('type') === $key)>{{ $label }}</option>@endif @endforeach</select></label>
        @foreach(['item'=>['Item',$items],'supplier'=>['Supplier',$suppliers],'actor'=>['Recorded by',$actors]] as $key => [$label,$options])
            <label class="field">{{ $label }}<select name="{{ $key }}"><option value="">All</option>@foreach($options as $id => $name)<option value="{{ $id }}" @selected(request($key) == $id)>{{ $name }}</option>@endforeach</select></label>
        @endforeach
        <div class="actions"><button class="secondary">Apply filters</button><a href="{{ url($path.'?view='.$mode) }}">Reset</a>
            @include('partials.export-excel')
        </div>
    </form>
    <div class="table-wrap"><table><thead><tr><th>Reference</th><th>Type</th><th>Date</th><th>Supplier / requester</th><th>Recorded by</th><th>Status</th></tr></thead><tbody>
    @forelse($rows as $row)
        <tr><td><a class="mono" href="{{ url('/transactions/'.$row->id) }}">{{ $row->reference }}</a></td><td>{{ $types[$row->type] }}</td><td class="nowrap">{{ $row->posted_on }}</td><td>{{ $row->supplier ?? $row->requester ?? '-' }}</td><td>{{ $row->actor }}</td><td><span class="tag {{ $row->archived_at ? '' : 'good' }}">{{ $row->archived_at ? 'Archived' : 'Posted' }}</span></td></tr>
    @empty<tr><td colspan="6" class="empty">{{ $adjustmentHistory ? 'No matching stock adjustments.' : 'No matching transactions.' }}</td></tr>@endforelse
    </tbody></table></div>
    @include('partials.pages')
</section>

@endsection
