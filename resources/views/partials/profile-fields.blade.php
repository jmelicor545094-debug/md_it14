<label class="field">Full name<input name="name" value="{{ old('name', $record->name ?? '') }}" maxlength="120" required></label>
<label class="field">Birthday<input type="date" name="birthday" max="{{ \App\Inventory::today() }}" value="{{ old('birthday', $record->birthday ?? '') }}">@if($record?->birthday)<small>Age {{ \Illuminate\Support\Carbon::parse($record->birthday)->age }}</small>@endif</label>
@foreach(['sex'=>'Sex','phone'=>'Contact number','street'=>'Street address','city'=>'City','province'=>'Province','postal_code'=>'Postal code'] as $key => $label)
    <label class="field">{{ $label }}<input name="{{ $key }}" type="{{ $key === 'phone' ? 'tel' : 'text' }}" value="{{ old($key, $record->{$key} ?? '') }}" maxlength="160"></label>
@endforeach
