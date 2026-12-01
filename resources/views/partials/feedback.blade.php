@if(session('status'))<div class="notice" role="status">{{ session('status') }}</div>@endif
@if($errors->any())
<div class="notice error" role="alert">
    <strong>Review the following</strong>
    <ul>@foreach($errors->all() as $message)<li>{{ $message }}</li>@endforeach</ul>
</div>
@endif
