@extends('layout')
@section('title', 'Create purchase order')
@section('content')
@include('partials.page', ['heading' => 'Create purchase order', 'subtitle' => 'Select items whose available stock is below their reorder level.'])
@if($items->isEmpty() || $suppliers->isEmpty())<div class="notice">A low-stock item and an active supplier are required to create an order.</div>@endif
<form class="panel" method="post" action="{{ url('/orders') }}" data-line-form>
    @csrf
    <div class="fields">
        <label class="field">Supplier<select name="supplier_id" required><option value="">Select supplier</option>@foreach($suppliers as $supplier)<option value="{{ $supplier->id }}" @selected(old('supplier_id') == $supplier->id)>{{ $supplier->name }}</option>@endforeach</select></label>
        <label class="field full">Notes<textarea name="notes" maxlength="2000">{{ old('notes') }}</textarea></label>
    </div>
    <div class="section-title form-actions"><h2>Items to order</h2><button class="secondary" type="button" data-add-line>Add line</button></div>
    <div class="line-rows" data-lines>
        @foreach(old('lines', [0 => []]) as $index => $line)@include('partials.line', ['index'=>$index,'line'=>$line,'type'=>'order'])@endforeach
    </div>
    <template>@include('partials.line', ['index'=>'INDEX','line'=>[],'type'=>'order'])</template>
    <div class="actions form-actions"><button class="primary" @disabled($items->isEmpty() || $suppliers->isEmpty())>Save draft</button><a class="button secondary" href="{{ url('/orders') }}">Cancel</a></div>
</form>
@endsection
