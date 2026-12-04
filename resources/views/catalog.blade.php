@extends('layout')
@section('title', ucfirst($type))
@section('content')
@include('partials.page', ['heading' => $type === 'items' ? 'Inventory' : ucfirst($type), 'subtitle' => $type === 'items' ? 'Review item balances, allocation rules, and inventory cost.' : null, 'action' => auth()->user()->can('admin') ? ['/catalog/'.$type.'/edit', ['items'=>'Add item','suppliers'=>'Add supplier','categories'=>'Add category'][$type]] : null])
<div class="tabs no-print">
    @foreach(['items'=>'Items','categories'=>'Categories','suppliers'=>'Suppliers'] as $key => $label)
        <a class="{{ $key === $type ? 'current' : '' }}" href="{{ url('/catalog/'.$key) }}">{{ $label }}</a>
    @endforeach
</div>
<section class="panel">
    <form class="filter" method="get">
        <label class="field">Search<input name="q" value="{{ request('q') }}" placeholder="{{ $type === 'items' ? 'Item name or code' : 'Name' }}"></label>
        <label class="field">Status<select name="status"><option value="">All statuses</option><option value="1" @selected(request('status') === '1')>Active</option><option value="0" @selected(request('status') === '0')>Inactive</option></select></label>
        <div class="actions"><button class="secondary">Apply filters</button><a href="{{ url('/catalog/'.$type) }}">Reset</a></div>
    </form>
    <div class="table-wrap"><table>
        <thead><tr><th>Name</th>
            @if($type === 'items')<th>Category</th><th>Allocation</th><th class="num">Available</th><th class="num">On hand</th><th class="num">On order</th><th class="num">Avg. cost</th>
            @elseif($type === 'suppliers')<th>Contact</th><th>Delivery schedule</th>
            @else<th>Description</th>@endif
            <th>Status</th>@can('admin')<th class="no-print">Action</th>@endcan
        </tr></thead>
        <tbody>
            @forelse($rows as $row)
                <tr><td><strong>{{ $row->name }}</strong>@if($type === 'items')<small>{{ $row->code }} · {{ $row->unit }}</small>@endif</td>
                    @if($type === 'items')
                        <td>{{ $row->category }}</td><td>{{ $row->expiry_tracked ? 'Expiry-tracked / FEFO' : 'Non-expiring / FIFO' }}</td>
                        <td class="num stock-balance">
                            <strong>{{ $row->available }}</strong>
                            @if($row->active)
                                @if($row->available <= 0)<span class="tag bad">Out of stock</span>
                                @elseif($row->available < $row->reorder_level)<span class="tag warn">Low stock</span>
                                @else<span class="tag good">In stock</span>@endif
                            @endif
                        </td>
                        <td class="num">{{ $row->on_hand }}</td><td class="num">{{ $row->on_order }}</td><td class="num">₱{{ number_format($row->average_cost, 2) }}</td>
                    @elseif($type === 'suppliers')
                        <td>{{ $row->contact_person ?: '-' }}<small>{{ $row->phone }} {{ $row->email }}</small></td><td>{{ blank($row->delivery_schedule) ? 'Not specified' : $row->delivery_schedule }}</td>
                    @else<td>{{ $row->description ?: '—' }}</td>@endif
                    <td><span class="tag {{ $row->active ? 'good' : '' }}">{{ $row->active ? 'Active' : 'Inactive' }}</span></td>
                    @can('admin')<td class="no-print"><a href="{{ url('/catalog/'.$type.'/edit/'.$row->id) }}">Edit</a></td>@endcan
                </tr>
            @empty<tr><td colspan="10" class="empty">No matching records.</td></tr>@endforelse
        </tbody>
    </table></div>
    @include('partials.pages')
</section>
@endsection
