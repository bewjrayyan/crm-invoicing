<x-admin-layout title="Customer profile" :heading="$customer->company ?: 'Customer #'.$customer->getKey()" dashboard>
    <div class="mc-customer-page">
        <a class="mc-customer-back" href="{{ route('staff.customers.index') }}">← Customers</a>
        <h1>#{{ $customer->getKey() }} {{ $customer->company ?: 'Customer' }}</h1>
        @unless ($customer->active)<div class="mc-alert mc-alert-warning">This customer is inactive.</div>@endunless
        <div class="mc-customer-layout">
            <nav class="mc-customer-tabs" aria-label="Customer sections">
                <a href="#profile" class="is-active" aria-current="location">Profile</a>
                <a href="#billing-shipping">Billing &amp; shipping</a>
                <a href="#custom-fields">Custom fields <span>{{ $customerCustomFields->count() }}</span></a>
                <a href="#contacts">Contacts <span>{{ $customer->contacts->count() }}</span></a>
                <a href="#groups">Groups <span>{{ $customer->groups->count() }}</span></a>
            </nav>
            <div class="mc-customer-content">
                <section id="profile" class="mc-widget mc-customer-panel">
                    <h2>Profile</h2>
                    @if ($canEdit && $writesEnabled)
                        @include('admin.customers.partials.profile-form')
                    @else
                        <dl class="mc-customer-fields">
                        @foreach ([
                            'Company' => $customer->company,
                            'VAT number' => $customer->vat,
                            'Phone' => $customer->phonenumber,
                            'Website' => $customer->website,
                            'Address' => $customer->address,
                            'City' => $customer->city,
                            'State' => $customer->state,
                            'Postal code' => $customer->zip,
                        ] as $label => $value)
                            <div class="mc-customer-field"><dt>{{ $label }}</dt><dd>{{ $value ?: '—' }}</dd></div>
                        @endforeach
                        <div class="mc-customer-field"><dt>Status</dt><dd>{{ $customer->active ? 'Active' : 'Inactive' }}</dd></div>
                        </dl>
                    @endif
                </section>
                <section id="billing-shipping" class="mc-widget mc-customer-panel">
                    <h2>Billing &amp; shipping</h2>
                    <div class="mc-customer-records">
                        @if ($canEdit && $writesEnabled && config('legacy.customers.address_writes_enabled'))
                            <a class="mc-primary-action" href="{{ route('staff.customers.addresses.edit', $customer) }}">Edit addresses</a>
                        @endif
                        @foreach (['billing' => 'Billing address', 'shipping' => 'Shipping address'] as $prefix => $label)
                            <h3>{{ $label }}</h3>
                            <dl class="mc-customer-fields">
                                @foreach (['street' => 'Street', 'city' => 'City', 'state' => 'State', 'zip' => 'Postal code', 'country' => 'Country'] as $field => $fieldLabel)
                                    @php($value = $field === 'country' ? ($countryLabels[$customer->{$prefix.'_country'}] ?? null) : ($field === 'street' ? \App\Application\Customers\SaveCustomerAddresses::editableStreet($customer->{$prefix.'_street'}) : $customer->{$prefix.'_'.$field}))
                                    <div class="mc-customer-field"><dt>{{ $fieldLabel }}</dt><dd style="white-space:pre-line">{{ $value ?: '—' }}</dd></div>
                                @endforeach
                            </dl>
                        @endforeach
                    </div>
                </section>
                <section id="custom-fields" class="mc-widget mc-customer-panel">
                    <h2>Custom fields</h2>
                    <div class="mc-customer-records">
                        @if ($canEdit && $writesEnabled && config('legacy.customers.custom_field_writes_enabled') && $customerCustomFields->isNotEmpty())
                            <a class="mc-primary-action" href="{{ route('staff.customers.custom-fields.edit', $customer) }}">Edit custom fields</a>
                        @endif
                        @forelse ($customerCustomFields as $field)
                            <div class="mc-customer-field"><dt>{{ $field->name }}</dt><dd style="white-space:pre-line">{{ $customFields->plainText($customerCustomFieldValues[$field->id] ?? null) ?: '—' }}</dd></div>
                        @empty
                            <p class="mc-empty">No active customer custom fields.</p>
                        @endforelse
                    </div>
                </section>
                <section id="contacts" class="mc-widget mc-customer-panel"><h2>Contacts</h2><div class="mc-customer-records">
                    @if ($writesEnabled && config('legacy.customers.contact_writes_enabled') && ($staffCanCreateContact ?? false))
                        <a class="mc-primary-action" href="{{ route('staff.customers.contacts.create', $customer) }}">Add contact</a>
                    @endif
                    @forelse ($customer->contacts as $contact)
                        <div class="mc-customer-record"><strong>{{ trim($contact->firstname.' '.$contact->lastname) }}</strong><span>{{ $contact->email }}</span><span>{{ $contact->active ? 'Active' : 'Inactive' }}@if ($contact->is_primary) · Primary @endif @if ($writesEnabled && config('legacy.customers.contact_writes_enabled') && $canEdit) · <a href="{{ route('staff.customers.contacts.edit', [$customer, $contact]) }}">Edit</a> @endif</span>
                            @foreach ($contactCustomFields as $field)
                                @php($saved = $contactCustomFieldValues->get($contact->id)?->firstWhere('fieldid', $field->id))
                                @if ($saved && $saved->value !== '')
                                    <span>{{ $field->name }}: {{ $customFields->plainText($saved->value) }}</span>
                                @endif
                            @endforeach
                        </div>
                    @empty
                        <p class="mc-empty">No contacts found.</p>
                    @endforelse
                </div></section>
                <section id="groups" class="mc-widget mc-customer-panel"><h2>Groups</h2><div class="mc-customer-records">
                    @forelse ($customer->groups as $group)<span class="mc-customer-group">{{ $group->name }}</span>@empty<p class="mc-empty">No groups assigned.</p>@endforelse
                </div></section>
            </div>
        </div>
    </div>
</x-admin-layout>
