@extends('layout')
@section('title', 'Transaction receipt')
@section('content')
@php($types = ['in'=>'Stock-in','out'=>'Stock-out','adjustment'=>'Stock adjustment','reversal'=>'Stock reversal'])
<div class="page-header">
    <div><p class="eyebrow">Davao MedCare Inventory System</p><h1>{{ $types[$transaction->type] }} receipt</h1><p class="mono">{{ $transaction->reference }}</p></div>
    <div class="actions no-print"><a class="button secondary" href="{{ url('/transactions') }}">Transactions</a><button type="button" class="primary" data-print>Print receipt</button></div>
</div>
<section class="panel">
    <ul class="list">
        <li><span>Movement date</span><strong>{{ $transaction->posted_on }}</strong></li>
        <li><span>Recorded by</span><strong>{{ $transaction->actor }}</strong></li>
        @if($transaction->supplier)<li><span>Supplier</span><strong>{{ $transaction->supplier }}</strong></li>@endif
        @if($transaction->requester)<li><span>Requested by</span><strong>{{ $transaction->requester }}</strong></li>@endif
        @if($transaction->notes)<li><span>Notes</span><strong>{{ $transaction->notes }}</strong></li>@endif
        @if($transaction->archived_at)<li><span>Archive status</span><strong>Archived</strong></li>@endif
        @if($reversal)<li><span>Reversed by</span><a href="{{ url('/transactions/'.$reversal->id) }}">{{ $reversal->reference }}</a></li>@endif
        @if($transaction->reverses_id)<li><span>Original movement</span><a href="{{ url('/transactions/'.$transaction->reverses_id) }}">View original</a></li>@endif
    </ul>
</section>
<section class="panel">
    <h2>Batch allocations</h2>
    <div class="table-wrap"><table><thead><tr><th>Item</th><th>Lot</th><th>Expiry date</th><th class="num">Quantity change</th><th class="num">Unit inventory cost</th></tr></thead><tbody>
    @foreach($lines as $line)
        <tr><td>{{ $line->name }}<small>{{ $line->code }} · {{ $line->unit }}</small></td><td>{{ $line->lot }}</td><td>{{ $line->expiry_date ?: 'Non-expiring' }}</td><td class="num">{{ $line->quantity > 0 ? '+' : '' }}{{ $line->quantity }}</td><td class="num">₱{{ number_format($line->unit_cost, 4) }}</td></tr>
    @endforeach
    </tbody></table></div>
</section>
@can('admin')
    <div class="split equal no-print">
        <section class="panel"><h2>{{ $transaction->archived_at ? 'Restore from archive' : 'Archive transaction' }}</h2>
            <form method="post" action="{{ url('/transactions/'.$transaction->id.'/archive') }}" data-confirm="Change this transaction’s archive status?">
                @csrf<input name="archived" type="hidden" value="{{ $transaction->archived_at ? '0' : '1' }}">
                <button class="secondary">{{ $transaction->archived_at ? 'Restore' : 'Archive' }}</button>
            </form>
        </section>
        @if(!$reversal && $transaction->type !== 'reversal')
            <section class="panel"><h2>Reverse transaction</h2>
                <form class="stack" method="post" action="{{ url('/transactions/'.$transaction->id.'/reverse') }}" data-confirm="Post a compensating stock movement?">
                    @csrf<label class="field">Reason<textarea name="reason" maxlength="2000" required>{{ old('reason') }}</textarea></label>
                    <div><button class="danger">Post reversal</button></div>
                </form>
            </section>
        @endif
    </div>
@endcan
@endsection
