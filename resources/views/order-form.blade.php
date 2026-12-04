@extends('layout')
@section('title', 'Create purchase order')
@section('content')
@include('partials.page', ['heading' => 'Create purchase order'])
@if($items->isEmpty() || $suppliers->isEmpty())<div class="notice">An active item and an active supplier are required to create an order.</div>@endif
<form class="panel" method="post" action="{{ url('/orders') }}" data-line-form>
    @csrf
    <div class="fields">
        <label class="field">Supplier<select name="supplier_id" required><option value="">Select supplier</option>@foreach($suppliers as $supplier)<option value="{{ $supplier->id }}" @selected(old('supplier_id') == $supplier->id)>{{ $supplier->name }}</option>@endforeach</select></label>
        <label class="field full">Notes<textarea name="notes" maxlength="2000">{{ old('notes') }}</textarea></label>
    </div>
    <div class="section-title form-actions"><h2>Items to order</h2><button class="secondary" type="button" data-add-line>Add line</button></div>
    <div class="fields">
        <label class="field">Show items
            <select name="item_scope" data-order-mode aria-describedby="order-item-results">
                <option value="low">Low-stock items</option>
                <option value="all" @selected(old('item_scope') === 'all')>All active items</option>
            </select>
        </label>
        <label class="field">Search items
            <input type="search" name="item_search" data-order-search value="{{ is_string(old('item_search')) ? old('item_search') : '' }}" maxlength="120" placeholder="Item name or SKU">
        </label>
        <small class="full" id="order-item-results" role="status" data-order-results></small>
    </div>
    <div class="line-rows" data-lines>
        @foreach(old('lines', [0 => []]) as $index => $line)@include('partials.line', ['index'=>$index,'line'=>$line,'type'=>'order'])@endforeach
    </div>
    <template>@include('partials.line', ['index'=>'INDEX','line'=>[],'type'=>'order'])</template>
    <template data-order-options>
        @foreach($items as $item)
            @include('partials.order-item-option', ['line' => []])
        @endforeach
    </template>
    <div class="actions form-actions"><button class="primary" @disabled($items->isEmpty() || $suppliers->isEmpty())>Save draft</button><a class="button secondary" href="{{ url(auth()->user()->can('admin') ? '/orders' : '/permissions') }}">Cancel</a></div>
</form>
@endsection
