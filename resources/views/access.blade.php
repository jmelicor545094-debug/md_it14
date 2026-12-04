@extends('partials.guest-sheet')
@section('title', $mode === 'login' ? 'Sign in' : 'Reset password')
@section('content')
@if($mode === 'login')
    <h2>Sign in</h2><p class="muted">Use the account assigned by your administrator.</p>
    <form action="{{ url('/login') }}" method="post" class="stack">
        @csrf
        <label class="field">Username<input name="username" value="{{ old('username') }}" autocomplete="username" required autofocus></label>
        <label class="field">Password<input name="password" type="password" autocomplete="current-password" required></label>
        <button class="primary" type="submit">Sign in</button>
        <a href="{{ url('/forgot-password') }}">Forgot password?</a>
    </form>
@elseif($mode === 'forgot')
    <h2>Reset your password</h2><p class="muted">Enter the email address for your account.</p>
    <form action="{{ url('/forgot-password') }}" method="post" class="stack">
        @csrf
        <label class="field">Email<input name="email" type="email" value="{{ old('email') }}" required autofocus></label>
        <button class="primary" type="submit">Send reset link</button>
        <a href="{{ url('/login') }}">Back to sign in</a>
    </form>
@else
    <h2>Choose a new password</h2>
    <form action="{{ url('/reset-password') }}" method="post" class="stack">
        @csrf
        <input name="token" type="hidden" value="{{ $token }}">
        <label class="field">Email<input name="email" type="email" value="{{ old('email', $email) }}" required></label>
        <label class="field">New password<input name="password" type="password" minlength="10" autocomplete="new-password" required></label>
        <label class="field">Confirm password<input name="password_confirmation" type="password" autocomplete="new-password" required></label>
        <button class="primary" type="submit">Reset password</button>
    </form>
@endif
@endsection
