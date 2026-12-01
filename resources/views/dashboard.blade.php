@extends('layout')
@section('title', 'Dashboard')
@section('content')
<section class="hero">
    <div><p class="eyebrow">Inventory overview</p><h1>Dashboard</h1><p>Monitor stock, replenishment, and upcoming expiries.</p></div>
    <div class="actions"><a href="{{ url('/stock/in') }}" class="button primary">Receive stock</a><a href="{{ url('/stock/out') }}" class="button secondary">Issue stock</a></div>
</section>
<div class="cards">
    <a class="metric" href="{{ url('/catalog/items') }}"><span>Active items</span><strong>{{ number_format($items) }}</strong><small>Item catalog</small></a>
    <a class="metric" href="{{ url('/reports/stock') }}"><span>Inventory value</span><strong>₱{{ number_format($value, 2) }}</strong><small>Moving weighted average · PHP</small></a>
    <a class="metric" href="{{ url('/reports/stock?status=low') }}"><span>Low stock</span><strong>{{ number_format($lowCount) }}</strong><small>Below reorder level</small></a>
    <a class="metric" href="{{ url('/reports/expiry') }}"><span>Near expiry</span><strong>{{ number_format($near) }}</strong><small>{{ number_format($expired) }} expired batches on hand</small></a>
</div>
<div class="split">
    <section class="panel">
        <div class="section-title"><h2>Stock movements</h2><small>Last 7 days · Units</small></div>
        @include('partials.movements')
    </section>
    <section class="panel">
        <div class="section-title"><h2>Inventory by category</h2><small>Active items</small></div>
        @forelse($categories as $category)
            <div class="category-meter"><div><span>{{ $category->name }}</span><strong>{{ $category->total }}</strong></div><meter min="0" max="{{ max(1, $items) }}" value="{{ $category->total }}" aria-label="{{ $category->name }}"></meter></div>
        @empty<p class="empty">No active categories with items.</p>@endforelse
    </section>
</div>
<div class="split">
    <section class="panel">
        <div class="section-title"><h2>Recent transactions</h2><a href="{{ url('/transactions') }}">View history</a></div>
        <div class="table-wrap"><table><thead><tr><th>Movement</th><th>Recorded by</th><th>Date</th></tr></thead><tbody>
        @forelse($recent as $movement)
            <tr><td><a href="{{ url('/transactions/'.$movement->id) }}">{{ ['in'=>'Stock-in','out'=>'Stock-out','adjustment'=>'Adjustment','reversal'=>'Reversal'][$movement->type] }}</a></td><td>{{ $movement->actor }}</td><td class="nowrap">{{ $movement->posted_on }}</td></tr>
        @empty<tr><td colspan="3" class="empty">No movements posted yet.</td></tr>@endforelse
        </tbody></table></div>
    </section>
    <section class="panel">
        <div class="section-title"><h2>Reorder watch</h2><a href="{{ url('/reports/stock?status=low') }}">View low stock</a></div>
        <ul class="list">
            @forelse($lowItems as $item)<li><span>{{ $item->name }} <small>{{ $item->code }}</small></span><span class="tag warn">{{ $item->available }} / {{ $item->reorder_level }}</span></li>
            @empty<li class="empty">No items below their reorder level.</li>@endforelse
        </ul>
    </section>
</div>
<div class="split">
    <section class="panel"><h2>Recently added items</h2><ul class="list">
        @forelse($recentItems as $item)<li><span>{{ $item->name }}</span><small>{{ $item->code }}</small></li>@empty<li class="empty">No items yet.</li>@endforelse
    </ul></section>
    <section class="panel"><h2>Pending work</h2><ul class="list">
        @if($orders !== null)<li><a href="{{ url('/orders') }}">Open purchase orders</a><strong>{{ $orders }}</strong></li>@endif
        <li><a href="{{ url('/permissions') }}">Permission requests</a><strong>{{ $requests }}</strong></li>
    </ul></section>
</div>
@endsection
