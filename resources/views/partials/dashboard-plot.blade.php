@if($data)
    <div class="board-plot" data-plot="{{ $id }}" role="img" aria-label="{{ $label }}"></div>
    @php
        [$columns,$records] = match ($id) {
            'monthly','compare' => [['Month','In','Out','Net'], collect($months)->map(fn ($r) => [$r['label'],$r['in'],$r['out'],$r['net']])],
            'history' => [['Date','Value (PHP)'], collect($history)->map(fn ($r) => [$r['label'],$money($r['value'])])],
            'health' => [['Category','Coverage'], $coverage->map(fn ($r) => [$r->label, $r->percent === null ? 'No target' : $r->percent.'%'])],
            'category' => [['Category','Value (PHP)'], $parts->map(fn ($r) => [$r['label'],$r['formatted']])],
            'expiry' => [['Risk','Units'], collect($riskUnits)->map(fn ($r) => [$r['label'],$r['count']])],
            'purchases' => [['Year','Ordered','Received'], collect($annualOrders)->map(fn ($r) => [$r['label'],$r['ordered'],$r['received']])],
        };
    @endphp
    <div class="table-wrap plot-table"><table aria-label="{{ $label }}">
        <thead><tr>@foreach($columns as $column)<th scope="col" @class(['num'=>!$loop->first])>{{ $column }}</th>@endforeach</tr></thead>
        <tbody>@foreach($records as $record)<tr>@foreach($record as $cell)<td @class(['num'=>!$loop->first])>{{ $cell }}</td>@endforeach</tr>@endforeach</tbody>
    </table></div>
@else
    <p class="empty">No data yet.</p>
@endif
