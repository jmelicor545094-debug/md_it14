<header class="page-header">
    <div><h1>{{ $heading }}</h1>@isset($subtitle)<p>{{ $subtitle }}</p>@endisset</div>
    @isset($action)<a class="button primary no-print" href="{{ url($action[0]) }}">{{ $action[1] }}</a>@endisset
</header>
