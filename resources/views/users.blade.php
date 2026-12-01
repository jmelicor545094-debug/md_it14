@extends('layout')
@section('title', 'User management')
@section('content')
@include('partials.page', ['heading' => 'User management', 'subtitle' => 'Manage accounts, roles, and sign-in access.', 'action' => ['/users/edit', 'Add user']])
<section class="panel">
    <form class="filter"><label class="field">Search users<input name="q" value="{{ request('q') }}" placeholder="Name, username, or email"></label><div class="actions"><button class="secondary">Search</button><a href="{{ url('/users') }}">Reset</a></div></form>
    <div class="table-wrap"><table><thead><tr><th>ID</th><th>User</th><th>Email</th><th>Role</th><th>Status</th><th>Created</th><th>Action</th></tr></thead><tbody>
    @forelse($rows as $user)
        <tr><td>{{ $user->id }}</td><td><strong>{{ $user->name }}</strong><small>{{ $user->username }}</small></td><td>{{ $user->email }}</td><td>{{ $user->role === 'admin' ? 'Administrator' : 'Inventory Staff' }}</td><td><span class="tag {{ $user->active ? 'good' : 'bad' }}">{{ $user->active ? 'Active' : 'Inactive' }}</span></td><td>{{ substr($user->created_at ?? '', 0, 10) }}</td><td><a href="{{ url('/users/edit/'.$user->id) }}">View / edit</a></td></tr>
    @empty<tr><td colspan="7" class="empty">No users match your search.</td></tr>@endforelse
    </tbody></table></div>
    @include('partials.pages')
</section>
@endsection
