@extends('layout')
@section('title', 'Permission requests')
@section('content')
@include('partials.page', ['heading' => 'Permission requests', 'subtitle' => 'Submit and review requests for administrator action.'])
@can('staff')
<section class="panel">
    <h2>New request</h2>
    @if($requestTypes === [])
        <p class="notice">Request types have not been configured.</p>
    @endif
    <form class="stack" method="post" action="{{ url('/permissions') }}">
        @csrf
        <label class="field">Request type
            <select name="request_type" required @disabled($requestTypes === [])>
                <option value="">Choose a request type</option>
                @foreach($requestTypes as $type)
                    <option value="{{ $type }}" @selected(old('request_type') === $type)>{{ $type }}</option>
                @endforeach
            </select>
        </label>
        <label class="field">Details
            <textarea name="details" maxlength="2000" aria-describedby="permission-details-help" required @disabled($requestTypes === [])>{{ is_string(old('details')) ? old('details') : '' }}</textarea>
            <small id="permission-details-help">Explain why you need to create purchase orders. If approved, access stays active until an administrator revokes it.</small>
        </label>
        <div><button class="primary" @disabled($requestTypes === [])>Submit request</button></div>
    </form>
</section>
@endcan
<section class="panel">
    <form class="filter"><label class="field">Search<input name="q" value="{{ $search }}" maxlength="120" placeholder="Requester or request type"></label>
        <label class="field">Status<select name="status">@foreach(['all','pending','approved','rejected'] as $option)<option value="{{ $option }}" @selected($status === $option)>{{ ucfirst($option) }}</option>@endforeach</select></label>
        <div><button class="secondary">Apply filters</button></div>
    </form>
    <div class="table-wrap"><table><thead><tr><th>Request</th><th>Requester</th><th>Submitted</th><th>Status / decision</th></tr></thead><tbody>
    @forelse($rows as $row)
        <tr><td>
            <strong>{{ $row->request_type }}</strong>
            @if($row->permission === \App\PermissionGrant::VIEW_ADJUSTMENTS || $row->grant_expires_at)
                <small>View stock adjustment records · {{ $row->grant_duration_hours ?? $row->duration_hours }} hours</small>
            @endif
            <small>{{ $row->details }}</small>
        </td><td>{{ $row->requester }}</td><td>{{ $row->created_at }}</td><td>
            <span class="tag {{ ['pending'=>'warn','approved'=>'good','rejected'=>'bad'][$row->status] }}">{{ ucfirst($row->status) }}</span>
            @if($row->reviewer)<small>{{ $row->reviewer }} · {{ $row->decided_at }}</small><small>{{ $row->decision_note }}</small>@endif
            @php
                $purchaseOrderRequest = $row->request_type === \App\PermissionGrant::REQUEST_TYPE
                    && $row->permission === \App\PermissionGrant::CREATE_PURCHASE_ORDERS;
                $grantActive = $purchaseOrderRequest && $row->status === 'approved'
                    && $row->grant_permission === \App\PermissionGrant::CREATE_PURCHASE_ORDERS
                    && $row->grant_expires_at === null && $row->grant_revoked_at === null;
            @endphp
            @if($row->grant_revoked_at !== null)
                @php($revoked = \Illuminate\Support\Carbon::parse($row->grant_revoked_at, 'UTC')->setTimezone('Asia/Manila'))
                <small><strong>Revoked</strong> by {{ $row->grant_revoker }} on
                    <time datetime="{{ $revoked->toIso8601String() }}">{{ $revoked->format('M j, Y H:i:s') }} PHT</time>
                </small>
                <small>Revocation reason: {{ $row->grant_revocation_reason }}</small>
            @elseif($grantActive)
                <small><strong>Access active</strong> · Until revoked</small>
                @can('staff')
                    <a href="{{ url('/orders/create') }}">Create purchase order</a>
                @endcan
            @endif
            @if($row->grant_expires_at)
                @php($expiry = \Illuminate\Support\Carbon::parse($row->grant_expires_at, 'UTC')->setTimezone('Asia/Manila'))
                <small>Historical adjustment grant · Original expiry
                    <time datetime="{{ $expiry->toIso8601String() }}">{{ $expiry->format('M j, Y H:i:s') }} PHT</time>
                </small>
                @if($row->permission === null)
                    @php($approved = \Illuminate\Support\Carbon::parse($row->grant_approved_at, 'UTC')->setTimezone('Asia/Manila'))
                    <small>Reapproved by {{ $row->grant_reviewer }} · {{ $approved->format('M j, Y H:i:s') }} PHT</small>
                    <small>{{ $row->grant_note }}</small>
                @endif
            @endif
            @can('admin')
                @if($row->status === 'pending')
                <form class="stack form-actions" method="post" action="{{ url('/permissions/'.$row->id.'/decision') }}">
                    @csrf
                    <label class="field">Decision note<input name="decision_note" maxlength="2000"><small>Required for rejection.</small></label>
                    <div class="actions">
                        @if((int) $row->requester_id !== (int) auth()->id())
                            <button class="primary" name="status" value="approved"
                                    data-confirm="{{ $purchaseOrderRequest ? 'Approve this request and grant access to create purchase orders?' : 'Approve this permission request?' }}">{{ $purchaseOrderRequest ? 'Approve and grant access' : 'Approve' }}</button>
                        @endif
                        <button class="danger" name="status" value="rejected" data-confirm="Reject this permission request?">Reject</button>
                    </div>
                </form>
                @elseif($grantActive)
                    <form class="stack form-actions" method="post" action="{{ url('/permissions/'.$row->id.'/revoke') }}"
                          data-confirm="Revoke this user's access to create purchase orders?">
                        @csrf
                        <label class="field">Revocation reason<input name="reason" maxlength="2000" required></label>
                        <div><button class="danger" type="submit">Revoke access</button></div>
                    </form>
                @endif
            @endcan
        </td></tr>
    @empty
        <tr><td colspan="4" class="empty">
            @if($rows->total() > 0)
                No requests on this page.
            @elseif($hasFilters)
                No matching requests.
            @elseif(auth()->user()->can('staff'))
                You haven’t submitted any requests yet.
            @else
                No permission requests have been submitted yet.
            @endif
        </td></tr>
    @endforelse
    </tbody></table></div>
    @include('partials.pages')
</section>
@endsection
