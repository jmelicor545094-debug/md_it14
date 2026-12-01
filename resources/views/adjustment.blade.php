@extends('layout')
@section('title', 'Stock adjustment')
@section('content')
@include('partials.page', ['heading' => 'Stock adjustment', 'subtitle' => 'Record damage, disposal, or a verified difference in a batch count.'])
<form class="panel" method="post" action="{{ url('/adjustments') }}" data-confirm="Post this stock adjustment?">
    @csrf
    <div class="fields">
        <label class="field">Stock batch<select name="batch_id" required><option value="">Select batch</option>@foreach($batches as $batch)<option value="{{ $batch->id }}" @selected(old('batch_id') == $batch->id)>{{ $batch->name }} · {{ $batch->lot }} · {{ $batch->remaining }} on hand{{ $batch->quarantined ? ' · Quarantined' : '' }}</option>@endforeach</select></label>
        <label class="field">Direction<select name="direction"><option value="decrease" @selected(old('direction') === 'decrease')>Decrease</option><option value="increase" @selected(old('direction') === 'increase')>Increase</option></select></label>
        <label class="field">Quantity<input type="number" name="quantity" value="{{ old('quantity') }}" min="1" max="1000000" required></label>
        <label class="field full">Reason<textarea name="notes" maxlength="2000" required>{{ old('notes') }}</textarea></label>
    </div>
    <div class="actions form-actions"><button class="primary" @disabled($batches->isEmpty())>Post adjustment</button><a class="button secondary" href="{{ url('/transactions') }}">Cancel</a></div>
</form>
@endsection
