@extends('layout')
@section('title', $record ? 'Edit user' : 'Add user')
@section('content')
@include('partials.page', ['heading' => $record ? 'Edit user' : 'Add user'])
<form class="panel" method="post" action="{{ url('/users'.($record ? '/'.$record->id : '')) }}" @if($record) data-confirm="Save these changes to the user account?" @endif>
    @csrf
    <div class="fields">
        <h2 class="field-heading full">Profile details</h2>
        @include('partials.profile-fields')
        <h2 class="field-heading full">Account access</h2>
        <label class="field">Username<input name="username" maxlength="80" value="{{ old('username', $record->username ?? '') }}" required></label>
        <label class="field">Email<input name="email" type="email" value="{{ old('email', $record->email ?? '') }}" required></label>
        <label class="field">Role<select name="role"><option value="staff" @selected(old('role', $record->role ?? 'staff') === 'staff')>Inventory Staff</option><option value="admin" @selected(old('role', $record->role ?? '') === 'admin')>Administrator</option></select></label>
        <label class="field">Account status<select name="active"><option value="1" @selected(old('active', $record->active ?? 1) == 1)>Active</option><option value="0" @selected(old('active', $record->active ?? 1) == 0)>Inactive</option></select></label>
        <label class="field">{{ $record ? 'New password (optional)' : 'Initial password' }}<input type="password" name="password" autocomplete="new-password" minlength="10" maxlength="72" @required(!$record)></label>
    </div>
    <div class="actions form-actions"><button class="primary">Save user</button><a href="{{ url('/users') }}" class="button secondary">Cancel</a></div>
</form>
@endsection
