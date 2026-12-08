@php
    $customer ??= null;
    $selectedGroups = array_map('intval', old('groups_in', $customer?->groups->pluck('id')->all() ?? []));
@endphp
<form method="POST" action="{{ $customer ? route('staff.customers.update', $customer) : route('staff.customers.store') }}" class="mc-customer-form">
    @csrf
    <div class="mc-customer-form-grid">
        @foreach ([
            'company' => ['Company', true],
            'vat' => ['VAT number', false],
            'phonenumber' => ['Phone', false],
            'website' => ['Website', false],
            'address' => ['Address', false],
            'city' => ['City', false],
            'state' => ['State', false],
            'zip' => ['Postal code', false],
        ] as $field => [$label, $required])
            <div class="mc-form-field"><label for="customer-{{ $field }}">{{ $label }}@if ($required) <span aria-hidden="true">*</span>@endif</label><input id="customer-{{ $field }}" name="{{ $field }}" value="{{ old($field, $customer?->$field) }}" @if ($required) required @endif maxlength="{{ match ($field) { 'company' => 100, 'vat' => 50, 'phonenumber' => 30, 'website' => 150, 'address' => 191, 'city' => 100, 'state' => 50, default => 15 } }}"></div>
        @endforeach
    </div>
    <fieldset class="mc-group-field"><legend>Customer groups</legend><div>
        @forelse ($groups as $group)
            <label><input type="checkbox" name="groups_in[]" value="{{ $group->getKey() }}" @checked(in_array((int) $group->getKey(), $selectedGroups, true))> {{ $group->name }}</label>
        @empty
            <p class="mc-empty">No customer groups configured.</p>
        @endforelse
    </div></fieldset>
    <div class="mc-form-actions"><button type="submit" class="mc-primary-action">{{ $customer ? 'Save customer' : 'Create customer' }}</button></div>
</form>
