@extends('layout')
@section('title', 'Account settings')
@section('content')
@include('partials.page', ['heading' => 'Account settings', 'subtitle' => 'Manage your profile and sign-in details.'])
<section class="panel">
    <h2>Profile</h2>
    <p class="muted">Username {{ $record->username }}</p>
    <form method="post" action="{{ url('/account') }}">
        @csrf<div class="fields">@include('partials.profile-fields')</div>
        <button class="primary form-actions">Save profile</button>
    </form>
</section>
<div class="split equal">
    <section class="panel">
        <h2>Email address</h2><p class="muted">{{ $record->email }}</p>
        <form class="stack" method="post" action="{{ url('/account/email') }}">
            @csrf<label class="field">New email address<input type="email" name="new_email" value="{{ old('new_email') }}" required></label>
            <div><button class="primary">Send verification link</button></div>
        </form>
    </section>
    <section class="panel">
        <h2>Change password</h2>
        <form class="stack" method="post" action="{{ url('/account/password') }}">
            @csrf
            <label class="field">Current password<input type="password" name="current_password" autocomplete="current-password" required></label>
            <label class="field">New password<input type="password" name="password" autocomplete="new-password" minlength="10" maxlength="72" required></label>
            <label class="field">Confirm new password<input type="password" name="password_confirmation" autocomplete="new-password" minlength="10" maxlength="72" required></label>
            <div><button class="primary">Change password</button></div>
        </form>
    </section>
</div>
<section class="panel">
    <h2>Deactivate my account</h2>
    <p class="muted">You’ll be signed out. Your transactions and activity history will be retained. An administrator can reactivate your account.</p>
    <form class="stack" method="post" action="{{ url('/account/deactivate') }}" data-confirm="Deactivate your account and sign out?">
        @csrf
        <label class="field">Current password<input type="password" name="current_password" autocomplete="current-password" required></label>
        <div><button class="danger" type="submit">Deactivate my account</button></div>
    </form>
</section>
@endsection
