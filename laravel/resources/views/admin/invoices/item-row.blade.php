<div class="mc-invoice-form-item" data-invoice-item-row>
    <div class="mc-form-field"><label for="item-description-{{ $index }}">Item</label><input id="item-description-{{ $index }}" name="items[{{ $index }}][description]" value="{{ $item['description'] ?? '' }}" maxlength="10000" placeholder="Description"></div>
    <div class="mc-form-field"><label for="item-long-{{ $index }}">Details</label><textarea id="item-long-{{ $index }}" name="items[{{ $index }}][long_description]" rows="2">{{ $item['long_description'] ?? '' }}</textarea></div>
    <div class="mc-form-field"><label for="item-qty-{{ $index }}">Qty</label><input id="item-qty-{{ $index }}" name="items[{{ $index }}][qty]" type="number" min="0.01" max="999999" step="0.01" value="{{ $item['qty'] ?? '' }}"></div>
    <div class="mc-form-field"><label for="item-rate-{{ $index }}">Rate</label><input id="item-rate-{{ $index }}" name="items[{{ $index }}][rate]" type="number" min="0" max="999999" step="0.01" value="{{ $item['rate'] ?? '' }}"></div>
    <div class="mc-form-field"><label for="item-unit-{{ $index }}">Unit</label><input id="item-unit-{{ $index }}" name="items[{{ $index }}][unit]" value="{{ $item['unit'] ?? '' }}" maxlength="40"></div>
    <div class="mc-form-field"><label for="item-tax-{{ $index }}">Tax</label><select id="item-tax-{{ $index }}" name="items[{{ $index }}][tax_ids][]" multiple size="2"><option value="" disabled>None</option>@foreach ($taxes as $tax)<option value="{{ $tax->id }}" @selected(in_array((string) $tax->id, array_map('strval', $item['tax_ids'] ?? []), true))>{{ $tax->name }} ({{ $tax->taxrate }}%)</option>@endforeach</select></div>
    <button type="button" class="mc-invoice-secondary" data-remove-invoice-item aria-label="Remove item">Remove</button>
</div>
