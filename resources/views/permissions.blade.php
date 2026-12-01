@extends('layout')
@section('title', 'Permission requests')
@section('content')
@include('partials.page', ['heading' => 'Permission requests', 'subtitle' => 'Submit and review requests for administrator action.'])
@can('staff')
<section class="panel">
    <h2>New request</h2>
    <form class="stack" method="post" action="{{ url('/permissions') }}">
        @csrf
        <label class="field">Request type<input name="request_type" value="{{ old('request_type') }}" maxlength="100" required></label>
        <label class="field">Details<textarea name="details" maxlength="2000" required>{{ old('details') }}</textarea></label>
        <div><button class="primary">Submit request</button></div>
    </form>
</section>
@endcan
<section class="panel">
    <form class="filter"><label class="field">Search<input name="q" value="{{ request('q') }}" placeholder="Requester or request type"></label>
        <label class="field">Status<select name="status">@foreach(['all','pending','approved','rejected'] as $option)<option value="{{ $option }}" @selected($status === $option)>{{ ucfirst($option) }}</option>@endforeach</select></label>
        <div><button class="secondary">Apply filters</button></div>
    </form>
    <div class="table-wrap"><table><thead><tr><th>Request</th><th>Requester</th><th>Submitted</th><th>Status / decision</th></tr></thead><tbody>
    @forelse($rows as $row)
        <tr><td><strong>{{ $row->request_type }}</strong><small>{{ $row->details }}</small></td><td>{{ $row->requester }}</td><td>{{ $row->created_at }}</td><td>
            <span class="tag {{ ['pending'=>'warn','approved'=>'good','rejected'=>'bad'][$row->status] }}">{{ ucfirst($row->status) }}</span>
            @if($row->reviewer)<small>{{ $row->reviewer }} · {{ $row->decided_at }}</small><small>{{ $row->decision_note }}</small>@endif
            @can('admin')
                @if($row->status === 'pending')
                <form class="stack form-actions" method="post" action="{{ url('/permissions/'.$row->id.'/decision') }}">
                    @csrf<label class="field">Decision note<input name="decision_note" maxlength="2000"></label>
                    <div class="actions"><button class="primary" name="status" value="approved">Approve</button><button class="danger" name="status" value="rejected">Reject</button></div>
                </form>
                @endif
            @endcan
        </td></tr>
    @empty<tr><td colspan="4" class="empty">No matching requests.</td></tr>@endforelse
    </tbody></table></div>
    @include('partials.pages')
</section>
@endsection
