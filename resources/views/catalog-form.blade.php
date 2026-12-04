@extends('layout')
@php($label = ['items'=>'item','categories'=>'category','suppliers'=>'supplier'][$type])
@php($addingItem = $type === 'items' && !$record)
@php($customSku = old('sku_mode') === 'custom')
@section('title', ($record ? 'Edit ' : 'Add ').$label)
@section('content')
@include('partials.page', ['heading' => ($record ? 'Edit ' : 'Add ').$label])
<form class="panel" method="post" action="{{ url('/catalog/'.$type.($record ? '/'.$record->id : '')) }}" @if($addingItem) data-item-expiry-default data-sku-preview-url="{{ url('/catalog/items/sku-preview') }}" @endif>
    @csrf
    <div class="fields">
        <label class="field">Name<input name="name" value="{{ old('name', $record->name ?? '') }}" maxlength="160" required></label>
        <label class="field">Status<select name="active"><option value="1" @selected(old('active', $record->active ?? 1) == 1)>Active</option><option value="0" @selected(old('active', $record->active ?? 1) == 0)>Inactive</option></select></label>
        @if($type === 'items')
            <div class="field">
                @if($record)
                    <label for="item-code">Item code / SKU</label>
                    <input id="item-code" value="{{ $record->code }}" readonly>
                @else
                    <label for="sku-mode">SKU source</label>
                    <select id="sku-mode" name="sku_mode">
                        <option value="auto" @selected(!$customSku)>Auto-generated</option>
                        <option value="custom" @selected($customSku)>Custom SKU</option>
                    </select>
                    <label for="item-code">Item code / SKU</label>
                    <input id="item-code" name="code" value="{{ $customSku ? old('code') : ($preview->code ?? '') }}" maxlength="60" aria-describedby="item-code-help" @readonly(!$customSku) @required($customSku)>
                    <input type="hidden" name="sku_reservation" value="{{ $customSku ? '' : ($preview->id ?? '') }}">
                    <small id="item-code-help" role="status">{{ $customSku ? 'Enter your custom SKU.' : ($preview ? 'Auto-generated. This SKU will be saved with the item.' : 'Select a category to preview the SKU.') }}</small>
                    <div data-sku-retry hidden><button type="button" class="secondary">Retry SKU preview</button></div>
                @endif
            </div>
            <label class="field">Category<select name="category_id" required><option value="">Select category</option>@foreach($categories as $category)<option value="{{ $category->id }}" @if($addingItem && $category->id === $clinicalEquipmentId) data-expiry-default="0" @endif @selected(old('category_id', $record->category_id ?? null) == $category->id)>{{ $category->name }} ({{ $category->category_code }})</option>@endforeach</select></label>
            <h2 class="field-heading full">Stock and allocation</h2>
            <label class="field">Unit of measure<input name="unit" value="{{ old('unit', $record->unit ?? '') }}" maxlength="50" placeholder="e.g. box" required></label>
            <label class="field">Reorder level<input type="number" min="0" max="1000000" name="reorder_level" value="{{ old('reorder_level', $record->reorder_level ?? 0) }}" required></label>
            @php($expiryTracking = (string) old('expiry_tracked', $record->expiry_tracked ?? ''))
            <label class="field">Expiry tracking
                <select name="expiry_tracked" required>
                    <option value="">Select an allocation rule</option>
                    <option value="1" @selected($expiryTracking === '1')>Expiry-tracked / FEFO</option>
                    <option value="0" @selected($expiryTracking === '0')>Non-expiring / FIFO</option>
                </select>
                <small>Use expiry tracking when the manufacturer specifies an expiry date.</small>
            </label>
        @endif
        @if($type === 'items')
            <label class="field">Batch tracking for non-expiring items
                <select name="batch_tracked">
                    <option value="1" @selected(old('batch_tracked', $record->batch_tracked ?? 1) == 1)>Require a lot / batch number</option>
                    <option value="0" @selected(old('batch_tracked', $record->batch_tracked ?? 1) == 0)>Allow a blank lot / batch number</option>
                </select>
                <small>Expiry-tracked items always require a lot / batch number.</small>
            </label>
        @endif
        @if($type === 'categories')
            <div class="field">
                <label for="category-code">Category code</label>
                @if($record)
                    <input id="category-code" value="{{ $record->category_code }}" readonly>
                @else
                    <input id="category-code" name="category_code" value="{{ old('category_code') }}" maxlength="24" pattern="[A-Z0-9]+" placeholder="PPE" aria-describedby="category-code-help" required>
                    <small id="category-code-help">Use uppercase letters and digits. This code is fixed after creation and appears in generated SKUs.</small>
                @endif
            </div>
        @endif
        @if($type === 'suppliers')
            @foreach(['contact_person'=>'Contact person','phone'=>'Phone','email'=>'Email','address'=>'Address'] as $key => $caption)
                <label class="field">{{ $caption }}<input name="{{ $key }}" type="{{ $key === 'email' ? 'email' : ($key === 'phone' ? 'tel' : 'text') }}" value="{{ old($key, $record->{$key} ?? '') }}" maxlength="255"></label>
            @endforeach
            @php($schedule = old('delivery_schedule', $record->delivery_schedule ?? ''))
            <div class="field">
                <label for="delivery-schedule">Delivery Schedule</label>
                <input id="delivery-schedule" name="delivery_schedule" value="{{ blank($schedule) ? '' : $schedule }}" maxlength="255" aria-describedby="delivery-schedule-help" @if($record && blank($schedule)) placeholder="Not specified" @endif>
                <small id="delivery-schedule-help">Optional — leave blank if there’s no fixed schedule or you don’t know it.</small>
            </div>
        @else
            <label class="field full">Description<textarea name="description" maxlength="1500">{{ old('description', $record->description ?? '') }}</textarea></label>
        @endif
    </div>
    <div class="actions form-actions"><button class="primary" @disabled($addingItem && !$customSku && !$preview)>Save {{ $label }}</button><a class="button secondary" href="{{ url('/catalog/'.$type) }}">Cancel</a></div>
</form>
@endsection
