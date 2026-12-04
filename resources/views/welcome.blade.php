@extends('partials.guest-sheet')
@section('title', 'Welcome')
@section('content')
<h2>Davao MedCare stockroom</h2>
@auth
    <a class="button primary" href="{{ url('/') }}">Open dashboard</a>
@else
    <a class="button primary" href="{{ url('/login') }}">Sign in</a>
@endauth
@endsection
