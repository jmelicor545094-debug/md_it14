<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Dashboard') · Davao MedCare</title>
    <link rel="stylesheet" href="{{ asset('medcare.css') }}">
    <script src="{{ asset('medcare.js') }}" defer></script>
</head>
<body>
<div class="app">
    <aside class="sidebar">
        <a class="brand" href="{{ url('/') }}"><span class="mark" aria-hidden="true">+</span><span>Davao MedCare<small>Inventory System</small></span></a>
        @php
            $groups = [
                'Workspace' => ['/' => 'Dashboard', '/catalog/items' => 'Inventory', '/catalog/categories' => 'Categories', '/catalog/suppliers' => 'Suppliers'],
                'Operations' => ['/stock/in' => 'Stock-in', '/stock/out' => 'Stock-out', '/transactions' => 'Transactions'],
                'Monitoring' => ['/reports/stock' => 'Reports', '/reports/expiry' => 'Expiry watch', '/reports/activity' => 'Activity log', '/permissions' => 'Permission requests'],
            ];
            if(auth()->user()->can('admin')) {
                $groups['Operations']['/orders'] = 'Purchase orders';
                $groups['Operations']['/adjustments'] = 'Stock adjustments';
                $groups['Administration'] = ['/users' => 'User management'];
            }
        @endphp
        @foreach($groups as $group => $links)
            <nav class="nav" aria-label="{{ $group }}">
                <span class="nav-title">{{ $group }}</span>
                @foreach($links as $path => $label)
                    @php
                        $segment = trim($path, '/');
                        $active = request()->is($segment ?: '/') || ($segment && request()->is($segment.'/*'));
                        $active = $active || ($path === '/reports/stock' && request()->is('reports','reports/suppliers','reports/deliveries'));
                    @endphp
                    <a href="{{ url($path) }}" @if($active) class="current" aria-current="page" @endif>{{ $label }}</a>
                @endforeach
            </nav>
        @endforeach
    </aside>
    <div class="workspace">
        <header class="topbar no-print">
            <span class="role">{{ now('Asia/Manila')->format('D, M j, Y') }}</span>
            <div class="identity">
                <a href="{{ url('/account') }}"><strong>{{ auth()->user()->name }}</strong> <span class="role">· {{ auth()->user()->role === 'admin' ? 'Administrator' : 'Inventory Staff' }}</span></a>
                <form method="post" action="{{ url('/logout') }}">@csrf<button class="secondary" type="submit">Sign out</button></form>
            </div>
        </header>
        <main class="content" id="main">
            @include('partials.feedback')
            @yield('content')
        </main>
    </div>
</div>
</body>
</html>
