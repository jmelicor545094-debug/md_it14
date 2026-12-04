<option value="{{ $item->id }}" data-low-stock="{{ (int) ($item->available < $item->reorder_level) }}"
    data-search="{{ $item->name }} {{ $item->code }}" @selected(($line['item_id'] ?? null) == $item->id)>
    {{ $item->name }} ({{ $item->code }}) · Available {{ $item->available }} · Reorder level {{ $item->reorder_level }} · On order {{ $item->on_order }}
</option>
