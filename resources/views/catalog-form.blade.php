@extends('layout')
@php($label = ['items'=>'item','categories'=>'category','suppliers'=>'supplier'][$type])
@section('title', ($record ? 'Edit ' : 'Add ').$label)
@section('content')
@include('partials.page', ['heading' => ($record ? 'Edit ' : 'Add ').$label])
<form class="panel" method="post" action="{{ url('/catalog/'.$type.($record ? '/'.$record->id : '')) }}">
    @csrf
    <div class="fields">
        <label class="field">Name<input name="name" value="{{ old('name', $record->name ?? '') }}" maxlength="160" required></label>
        <label class="field">Status<select name="active"><option value="1" @selected(old('active', $record->active ?? 1) == 1)>Active</option><option value="0" @selected(old('active', $record->active ?? 1) == 0)>Inactive</option></select></label>
        @if($type === 'items')
            <label class="field">Item code / SKU<input name="code" value="{{ old('code', $record->code ?? '') }}" maxlength="60" required></label>
            <label class="field">Category<select name="category_id" required><option value="">Select category</option>@foreach($categories as $category)<option value="{{ $category->id }}" @selected(old('category_id', $record->category_id ?? null) == $category->id)>{{ $category->name }}</option>@endforeach</select></label>
            <label class="field">Unit of measure<input name="unit" value="{{ old('unit', $record->unit ?? '') }}" maxlength="50" placeholder="e.g. box" required></label>
            <label class="field">Reorder level<input type="number" min="0" max="1000000" name="reorder_level" value="{{ old('reorder_level', $record->reorder_level ?? 0) }}" required></label>
            <label class="field">Expiry tracking<select name="expiry_tracked" required><option value="">Select a rule</option><option value="1" @selected((string) old('expiry_tracked', $record->expiry_tracked ?? '') === '1')>Expiry-tracked · FEFO</option><option value="0" @selected((string) old('expiry_tracked', $record->expiry_tracked ?? '') === '0')>Non-expiring · FIFO</option></select><small>Receipts for tracked items require an expiry date.</small></label>
        @endif
        @if($type === 'suppliers')
            @foreach(['contact_person'=>'Contact person','phone'=>'Phone','email'=>'Email','address'=>'Address','delivery_schedule'=>'Delivery schedule'] as $key => $caption)
                <label class="field">{{ $caption }}<input name="{{ $key }}" type="{{ $key === 'email' ? 'email' : ($key === 'phone' ? 'tel' : 'text') }}" value="{{ old($key, $record->{$key} ?? '') }}" maxlength="255"></label>
            @endforeach
        @else
            <label class="field full">Description<textarea name="description" maxlength="1500">{{ old('description', $record->description ?? '') }}</textarea></label>
        @endif
    </div>
    <div class="actions form-actions"><button class="primary">Save {{ $label }}</button><a class="button secondary" href="{{ url('/catalog/'.$type) }}">Cancel</a></div>
</form>
@endsection
