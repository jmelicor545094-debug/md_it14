@if(session('status'))<div class="notice" role="status"><span class="feedback-sign" aria-hidden="true">&#10003;</span> {{ session('status') }}</div>@endif
@if($errors->any())
<div class="notice error" role="alert">
    <strong><span class="feedback-sign" aria-hidden="true">!</span> Review the following</strong>
    <ul>@foreach($errors->all() as $message)<li>{{ $message }}</li>@endforeach</ul>
</div>
@endif
