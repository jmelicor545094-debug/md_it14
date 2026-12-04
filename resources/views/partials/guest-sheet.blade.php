<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title') &middot; Davao MedCare</title>
    @include('partials.appearance-head')
    <link rel="stylesheet" href="{{ asset('medcare.css') }}">
</head>
<body class="auth-shell">
    <a class="skip-link" href="#main">Skip to content</a>
    <header class="guest-head"><div class="frame-brand"><img class="brand-emblem" src="{{ asset('images/davao-medcare-mark.svg') }}" alt="" width="38" height="38">Davao MedCare Inventory System</div><span class="document-name">@yield('title')</span>@include('partials.theme-buttons')</header>
    <main class="auth-main" id="main" tabindex="-1">
        <div class="auth-sheet">
            <div class="brand-lockup"><img src="{{ asset('images/davao-medcare-logo.svg') }}" width="1120" height="500" alt="Davao MedCare Pharma OPC"></div>
            <section class="auth-form">
                @include('partials.feedback')
                @yield('content')
            </section>
        </div>
    </main>
    <footer class="office-status"><span>Davao City, Philippines</span></footer>
</body>
</html>
