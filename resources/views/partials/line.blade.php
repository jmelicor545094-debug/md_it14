<div class="line-row" data-line="{{ $index }}">
    <label class="field">Item
        <select name="lines[{{ $index }}][item_id]" required>
            <option value="">Select item</option>
            @foreach($items as $item)
                <option value="{{ $item->id }}" data-expiry="{{ (int) $item->expiry_tracked }}" @selected(($line['item_id'] ?? null) == $item->id)>
                    {{ $item->name }} · {{ $item->code }}@if(isset($item->ordered)) · {{ $item->ordered - $item->received }} outstanding @elseif(isset($item->available)) · {{ $item->available }} available @endif
                </option>
            @endforeach
        </select>
    </label>
    <label class="field">Quantity<input type="number" name="lines[{{ $index }}][quantity]" value="{{ $line['quantity'] ?? '' }}" min="1" max="1000000" step="1" required></label>
    @if($type === 'in')
        <label class="field">Lot number<input name="lines[{{ $index }}][lot]" value="{{ $line['lot'] ?? '' }}" maxlength="100" required></label>
        <label class="field">Expiry date<input type="date" name="lines[{{ $index }}][expiry_date]" value="{{ $line['expiry_date'] ?? '' }}" data-expiry></label>
        <label class="field">Unit cost (PHP)<input type="number" name="lines[{{ $index }}][unit_cost]" value="{{ $line['unit_cost'] ?? '' }}" min="0" max="9999999" step="0.0001" required></label>
    @endif
    <button type="button" class="text-button" data-remove-line>Remove line</button>
</div>
