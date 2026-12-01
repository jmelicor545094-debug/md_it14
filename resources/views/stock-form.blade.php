@extends('layout')
@php($heading = $order ? 'Receive purchase order' : ($type === 'in' ? 'Stock-in' : 'Stock-out'))
@section('title', $heading)
@section('content')
@include('partials.page', ['heading' => $heading, 'subtitle' => $order ? $order->reference.' · '.$order->supplier : ($type === 'in' ? 'Record received batches and their acquisition costs.' : 'Issue available stock to a person or department.')])
@if($items->isEmpty() || ($type === 'in' && !$order && $suppliers->isEmpty()))
    <div class="notice">An active item{{ $type === 'in' && !$order ? ' and supplier are' : ' is' }} required to post this movement.</div>
@endif
<form class="panel" method="post" action="{{ url($order ? '/orders/'.$order->id.'/receive' : '/stock/'.$type) }}" data-line-form>
    @csrf
    <div class="fields">
        <label class="field">{{ $type === 'in' ? 'Receipt date' : 'Issue date' }}<input name="posted_on" type="date" value="{{ old('posted_on', \App\Inventory::today()) }}" max="{{ \App\Inventory::today() }}" required></label>
        @if($type === 'in' && !$order)
            <label class="field">Supplier<select name="supplier_id" required><option value="">Select supplier</option>@foreach($suppliers as $supplier)<option value="{{ $supplier->id }}" @selected(old('supplier_id') == $supplier->id)>{{ $supplier->name }}</option>@endforeach</select></label>
        @elseif($type === 'out')
            <label class="field">Requesting department / person<input name="requester" value="{{ old('requester') }}" maxlength="160" required></label>
        @endif
        <label class="field full">{{ $order ? 'Delivery notes or discrepancy reason' : 'Notes' }}<textarea name="notes" maxlength="2000">{{ old('notes') }}</textarea></label>
    </div>
    <div class="section-title form-actions"><h2>Items</h2><button class="secondary" type="button" data-add-line>Add line</button></div>
    <div class="line-rows" data-lines>
        @foreach(old('lines', [0 => []]) as $index => $line)
            @include('partials.line', ['index' => $index, 'line' => $line])
        @endforeach
    </div>
    <template>@include('partials.line', ['index' => 'INDEX', 'line' => []])</template>
    <p class="muted">{{ $type === 'in' ? 'Enter a date for expiry-tracked batches. Leave it blank for non-expiring items.' : 'Expiry-tracked items use FEFO. Non-expiring items use FIFO.' }}</p>
    <div class="actions form-actions">
        <button class="primary" @disabled($items->isEmpty() || ($type === 'in' && !$order && $suppliers->isEmpty()))>{{ $type === 'in' ? 'Post receipt' : 'Post issue' }}</button>
        <a class="button secondary" href="{{ url($order ? '/orders/'.$order->id : '/transactions') }}">Cancel</a>
    </div>
</form>
@endsection
