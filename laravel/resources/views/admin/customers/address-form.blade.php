<x-admin-layout title="Billing and shipping" heading="Billing and shipping" dashboard>
    <div class="mc-customer-page">
        <a class="mc-customer-back" href="{{ route('staff.customers.show', $customer) }}#billing-shipping">← {{ $customer->company ?: 'Customer #'.$customer->getKey() }}</a>
        <section class="mc-widget mc-customer-panel">
            <h2>Billing and shipping addresses</h2>
            @unless ($writesEnabled)<div class="mc-alert mc-alert-warning">Address changes are disabled for this database clone.</div>@endunless
            @if ($errors->any())<div class="mc-alert mc-alert-warning" id="validation-errors" tabindex="-1">{{ $errors->first() }}</div>@endif
            <form class="mc-customer-form" method="post" action="{{ route('staff.customers.addresses.update', $customer) }}" data-customer-address-form>
                @csrf @method('PUT')
                @foreach (['street' => $customer->address, 'city' => $customer->city, 'state' => $customer->state, 'zip' => $customer->zip, 'country' => $customer->country] as $field => $value)
                    <input type="hidden" data-profile-address="{{ $field }}" value="{{ $value }}">
                @endforeach
                @foreach (['billing' => 'Billing address', 'shipping' => 'Shipping address'] as $prefix => $heading)
                    <fieldset class="mc-group-field">
                        <legend>{{ $heading }}</legend>
                        <button type="button" class="mc-customer-back" data-customer-address-copy="{{ $prefix === 'billing' ? 'profile' : 'billing' }}" data-address-target="{{ $prefix }}">{{ $prefix === 'billing' ? 'Same as customer profile' : 'Copy billing address' }}</button>
                        <div class="mc-customer-form-grid">
                            <div class="mc-form-field"><label for="{{ $prefix }}_street">Street</label><textarea id="{{ $prefix }}_street" name="{{ $prefix }}_street" rows="3" maxlength="200">{{ old($prefix.'_street', \App\Application\Customers\SaveCustomerAddresses::editableStreet($customer->{$prefix.'_street'})) }}</textarea>@error($prefix.'_street')<small class="text-danger">{{ $message }}</small>@enderror</div>
                            @foreach (['city' => 100, 'state' => 100, 'zip' => 100] as $field => $limit)
                                <div class="mc-form-field"><label for="{{ $prefix }}_{{ $field }}">{{ ucfirst($field) }}</label><input id="{{ $prefix }}_{{ $field }}" name="{{ $prefix }}_{{ $field }}" maxlength="{{ $limit }}" value="{{ old($prefix.'_'.$field, $customer->{$prefix.'_'.$field}) }}">@error($prefix.'_'.$field)<small class="text-danger">{{ $message }}</small>@enderror</div>
                            @endforeach
                            <div class="mc-form-field"><label for="{{ $prefix }}_country">Country</label><select id="{{ $prefix }}_country" name="{{ $prefix }}_country"><option value="0">Not selected</option>@foreach ($countries as $country)<option value="{{ $country->country_id }}" @selected((int) old($prefix.'_country', $customer->{$prefix.'_country'}) === (int) $country->country_id)>{{ $country->short_name }}</option>@endforeach</select>@error($prefix.'_country')<small class="text-danger">{{ $message }}</small>@enderror</div>
                        </div>
                    </fieldset>
                @endforeach
                @if ($propagationEnabled)
                    <fieldset class="mc-group-field"><legend>Update existing sales documents</legend><div>
                        <label><input type="checkbox" name="update_all_other_transactions" value="1"> Copy to unpaid invoices and all estimates</label>
                        <label><input type="checkbox" name="update_credit_notes" value="1"> Copy to non-refunded credit notes</label>
                    </div></fieldset>
                @else
                    <p class="mc-empty">Existing invoices, estimates, and credit notes will not be changed.</p>
                @endif
                <div class="mc-form-actions"><button type="submit" class="mc-primary-action" @disabled(! $writesEnabled)>Save addresses</button></div>
            </form>
        </section>
    </div>
</x-admin-layout>
