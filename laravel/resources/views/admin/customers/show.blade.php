<x-admin-layout :title="$customerDisplayName" dashboard>
    @php
        $customerInitial = \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr($customerDisplayName, 0, 1));
        $location = collect([
            $customer->city,
            $customer->state,
            $countryLabels[$customer->country] ?? null,
        ])->filter()->implode(', ');
        $maxPayments = max(1, $overview['months']->max('payments'));
        $maxInvoices = max(1, $overview['months']->max('invoices'));
        $invoicePoints = $overview['months']->values()->map(function (array $month, int $index) use ($maxInvoices): string {
            $x = 20 + ($index * (680 / 11));
            $y = 126 - (($month['invoices'] / $maxInvoices) * 92);

            return number_format($x, 1, '.', '').','.number_format($y, 1, '.', '');
        })->implode(' ');
        $invoiceArea = '20,130 '.$invoicePoints.' 700,130';
    @endphp

    <div class="mc-customer-detail">
        <header class="mc-customer-detail-heading">
            <nav aria-label="Breadcrumb">
                <a href="{{ route('staff.customers.index') }}">Customers</a>
                <span aria-hidden="true">/</span>
                <span>{{ $customerDisplayName }}</span>
            </nav>
            <span class="mc-customer-id-badge">Customer #{{ $customer->getKey() }}</span>
        </header>

        @unless ($customer->active)
            <div class="mc-alert mc-alert-warning">This customer is inactive.</div>
        @endunless

        <div class="mc-customer-workspace">
            <aside class="mc-customer-sidebar" aria-label="Customer details">
                <section class="mc-customer-identity">
                    <div class="mc-customer-identity-main">
                        <div class="mc-customer-avatar" aria-hidden="true">{{ $customerInitial }}</div>
                        <div class="mc-customer-identity-copy">
                            <h1>{{ $customerDisplayName }}</h1>
                            <p>{{ $customer->website ?: 'Customer account' }}</p>
                            <div class="mc-customer-identity-meta">
                                <span class="mc-customer-status {{ $customer->active ? 'is-active' : 'is-inactive' }}">
                                    {{ $customer->active ? 'Active customer' : 'Inactive customer' }}
                                </span>
                                @if ($primaryContact?->email)
                                    <div class="mc-customer-quick-actions">
                                        <a href="mailto:{{ $primaryContact->email }}">Email contact</a>
                                    </div>
                                @endif
                            </div>
                        </div>
                    </div>
                </section>

                <nav class="mc-customer-profile-tabs" aria-label="Customer profile sections" role="tablist" data-customer-profile-tabs>
                    <a id="customer-tab-details" href="#customer-profile-details" class="is-active" role="tab" aria-controls="customer-profile-details" aria-selected="true">Details</a>
                    <a id="customer-tab-contacts" href="#customer-profile-contacts" role="tab" aria-controls="customer-profile-contacts" aria-selected="false" tabindex="-1">Contacts <span>{{ $customer->contacts->count() }}</span></a>
                    <a id="customer-tab-groups" href="#customer-profile-groups" role="tab" aria-controls="customer-profile-groups" aria-selected="false" tabindex="-1">Groups <span>{{ $customer->groups->count() }}</span></a>
                </nav>

                <div class="mc-customer-profile-panels">
                    <section id="customer-profile-details" class="mc-customer-profile-panel mc-customer-summary-details" role="tabpanel" aria-labelledby="customer-tab-details" tabindex="0">
                        <dl>
                            <div>
                                <dt>Company</dt>
                                <dd>{{ $customer->company ?: $customerDisplayName }}</dd>
                            </div>
                            <div>
                                <dt>Email</dt>
                                <dd>{{ $primaryContact?->email ?: '—' }}</dd>
                            </div>
                            <div>
                                <dt>Website</dt>
                                <dd>{{ $customer->website ?: '—' }}</dd>
                            </div>
                            <div>
                                <dt>Location</dt>
                                <dd>{{ $location ?: '—' }}</dd>
                            </div>
                            <div>
                                <dt>Customer since</dt>
                                <dd>{{ $overview['customerSince'] ?: '—' }}</dd>
                            </div>
                            <div>
                                <dt>Contacts</dt>
                                <dd>{{ number_format($overview['contacts']) }}</dd>
                            </div>
                        </dl>
                    </section>

                    <section id="customer-profile-contacts" class="mc-customer-profile-panel" role="tabpanel" aria-labelledby="customer-tab-contacts" tabindex="0" hidden>
                        <div class="mc-customer-panel-heading">
                            <div>
                                <span class="mc-customer-eyebrow">People</span>
                                <h2>Contacts <span class="mc-customer-count">{{ $customer->contacts->count() }}</span></h2>
                            </div>
                            @if ($writesEnabled && config('legacy.customers.contact_writes_enabled') && ($staffCanCreateContact ?? false))
                                <a class="mc-customer-section-action" href="{{ route('staff.customers.contacts.create', $customer) }}">+ Add contact</a>
                            @endif
                        </div>
                        <div class="mc-customer-record-list">
                            @forelse ($customer->contacts as $contact)
                                <article class="mc-customer-contact-card">
                                    <div class="mc-customer-contact-avatar" aria-hidden="true">
                                        {{ \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr(trim($contact->firstname.' '.$contact->lastname) ?: 'C', 0, 1)) }}
                                    </div>
                                    <div class="mc-customer-contact-copy">
                                        <strong>{{ trim($contact->firstname.' '.$contact->lastname) }}</strong>
                                        <span>{{ $contact->email ?: 'No email address' }}</span>
                                        <div class="mc-customer-contact-meta">
                                            <span>{{ $contact->active ? 'Active' : 'Inactive' }}</span>
                                            @if ($contact->is_primary)<span>Primary contact</span>@endif
                                        </div>
                                        @foreach ($contactCustomFields as $field)
                                            @php($saved = $contactCustomFieldValues->get($contact->id)?->firstWhere('fieldid', $field->id))
                                            @if ($saved && $saved->value !== '')
                                                <span>{{ $field->name }}: {{ $customFields->plainText($saved->value) }}</span>
                                            @endif
                                        @endforeach
                                    </div>
                                    @if ($writesEnabled && config('legacy.customers.contact_writes_enabled') && $canEdit)
                                        <a class="mc-customer-contact-edit" href="{{ route('staff.customers.contacts.edit', [$customer, $contact]) }}">Edit</a>
                                    @endif
                                </article>
                            @empty
                                <p class="mc-empty">No contacts found.</p>
                            @endforelse
                        </div>
                    </section>

                    <section id="customer-profile-groups" class="mc-customer-profile-panel" role="tabpanel" aria-labelledby="customer-tab-groups" tabindex="0" hidden>
                        <div class="mc-customer-panel-heading">
                            <div>
                                <span class="mc-customer-eyebrow">Organization</span>
                                <h2>Groups <span class="mc-customer-count">{{ $customer->groups->count() }}</span></h2>
                            </div>
                        </div>
                        <div class="mc-customer-group-list">
                            @forelse ($customer->groups as $group)
                                <span class="mc-customer-group">{{ $group->name }}</span>
                            @empty
                                <p class="mc-empty">No groups assigned.</p>
                            @endforelse
                        </div>
                    </section>
                </div>

                @if ($canEdit && $writesEnabled)
                    <details id="edit-profile" class="mc-customer-edit-details">
                        <summary>Edit customer details</summary>
                        @include('admin.customers.partials.profile-form')
                    </details>
                @endif
            </aside>

            <div class="mc-customer-main">
                <nav class="mc-customer-tabs" aria-label="Customer documents" role="tablist" data-customer-overview-tabs>
                    <a id="customer-tab-overview" href="#customer-overview-panel" class="is-active" role="tab" aria-controls="customer-overview-panel" aria-selected="true">Overview</a>
                    @if ($overview['canViewContracts'])
                        <a id="customer-tab-contracts" href="#customer-contracts-panel" role="tab" aria-controls="customer-contracts-panel" aria-selected="false" tabindex="-1">
                            Contracts <span>{{ number_format($overview['contracts']) }}</span>
                        </a>
                    @endif
                    @if ($overview['canViewEstimates'])
                        <a id="customer-tab-estimates" href="#customer-estimates-panel" role="tab" aria-controls="customer-estimates-panel" aria-selected="false" tabindex="-1">
                            Estimates <span>{{ number_format($overview['estimates']) }}</span>
                        </a>
                    @endif
                    @if ($overview['canViewInvoices'])
                        <a id="customer-tab-billing" href="#customer-billing-panel" role="tab" aria-controls="customer-billing-panel" aria-selected="false" tabindex="-1">
                            Billing <span>{{ number_format($overview['invoices']) }}</span>
                        </a>
                    @endif
                </nav>

                <div class="mc-customer-overview-content">
                    <section id="customer-overview-panel" class="mc-customer-document-tabpanel mc-customer-overview" role="tabpanel" aria-labelledby="customer-tab-overview" tabindex="0">
                        <header class="mc-customer-overview-heading">
                            <div>
                                <span class="mc-customer-eyebrow">Customer account</span>
                                <h2>Overview</h2>
                            </div>
                            <span>Live CRM data</span>
                        </header>

                        <div class="mc-customer-overview-cards">
                            <article aria-label="Contacts: {{ number_format($overview['contacts']) }}">
                                <span>Contacts</span>
                                <strong>{{ number_format($overview['contacts']) }}</strong>
                                <small>People linked to this account</small>
                            </article>
                            @if ($overview['canViewInvoices'])
                                <article aria-label="Invoices issued: {{ number_format($overview['invoices']) }}">
                                    <span>Invoices issued</span>
                                    <strong>{{ number_format($overview['invoices']) }}</strong>
                                    <small>Invoices visible to you</small>
                                </article>
                            @endif
                            @if ($overview['canViewEstimates'])
                                <article aria-label="Estimates: {{ number_format($overview['estimates']) }}">
                                    <span>Estimates</span>
                                    <strong>{{ number_format($overview['estimates']) }}</strong>
                                    <small>Estimates visible to you</small>
                                </article>
                            @endif
                            @if ($overview['canViewContracts'])
                                <article aria-label="Contracts: {{ number_format($overview['contracts']) }}">
                                    <span>Contracts</span>
                                    <strong>{{ number_format($overview['contracts']) }}</strong>
                                    <small>Contracts visible to you</small>
                                </article>
                            @endif
                            <article aria-label="Customer since: {{ $overview['customerSince'] ?: '—' }}">
                                <span>Customer since</span>
                                <strong>{{ $overview['customerSince'] ?: '—' }}</strong>
                                <small>Account creation date</small>
                            </article>
                            <article aria-label="Account status: {{ $customer->active ? 'Active' : 'Inactive' }}">
                                <span>Account status</span>
                                <strong class="mc-customer-status-value">{{ $customer->active ? 'Active' : 'Inactive' }}</strong>
                                <small>Current customer record</small>
                            </article>
                        </div>

                        <div class="mc-customer-chart-grid">
                            @if ($overview['hasPaymentTrend'])
                                <section class="mc-customer-chart-card">
                                    <header>
                                        <div>
                                            <h3>Payments per month</h3>
                                            <p>Number of payment records · last 12 months</p>
                                        </div>
                                        @if ($overview['canViewPayments'])
                                            <a href="{{ route('staff.payments.index', ['client_id' => $customer->getKey()]) }}">Billing →</a>
                                        @endif
                                    </header>
                                    @if ($overview['payments'] > 0)
                                        <div class="mc-customer-bar-chart" role="img" aria-label="Monthly payment record counts">
                                            @foreach ($overview['months'] as $month)
                                                @php($barHeight = $month['payments'] > 0 ? max(4, ($month['payments'] / $maxPayments) * 100) : 0)
                                                <div class="mc-customer-bar-column" title="{{ $month['key'] }}: {{ $month['payments'] }} payments">
                                                    <span>{{ $month['payments'] ?: '' }}</span>
                                                    <div><i style="height: {{ $barHeight }}%"></i></div>
                                                    <small>{{ $month['label'] }}</small>
                                                </div>
                                            @endforeach
                                        </div>
                                    @else
                                        <p class="mc-customer-chart-empty">No payments recorded for this customer.</p>
                                    @endif
                                </section>
                            @endif

                            @if ($overview['hasInvoiceTrend'])
                                <section class="mc-customer-chart-card mc-customer-chart-card--wide">
                                    <header>
                                        <div>
                                            <h3>Invoice activity</h3>
                                            <p>Invoices issued per month · last 12 months</p>
                                        </div>
                                        @if ($overview['canViewInvoices'])
                                            <a href="{{ route('staff.invoices.index', ['client_id' => $customer->getKey()]) }}">Billing →</a>
                                        @endif
                                    </header>
                                    @if ($overview['invoices'] > 0)
                                        <div class="mc-customer-line-chart" role="img" aria-label="Monthly invoice counts">
                                            <svg viewBox="0 0 720 160" preserveAspectRatio="none">
                                                <line x1="20" y1="40" x2="700" y2="40"></line>
                                                <line x1="20" y1="85" x2="700" y2="85"></line>
                                                <line x1="20" y1="130" x2="700" y2="130"></line>
                                                <polygon points="{{ $invoiceArea }}"></polygon>
                                                <polyline points="{{ $invoicePoints }}"></polyline>
                                                @foreach ($overview['months'] as $index => $month)
                                                    <text x="{{ 20 + ($index * (680 / 11)) }}" y="153">{{ $month['label'] }}</text>
                                                @endforeach
                                            </svg>
                                        </div>
                                    @else
                                        <p class="mc-customer-chart-empty">No invoices issued for this customer.</p>
                                    @endif
                                </section>
                            @endif
                        </div>
                    </section>

                    @if ($overview['canViewContracts'])
                        <section id="customer-contracts-panel" class="mc-customer-document-tabpanel" role="tabpanel" aria-labelledby="customer-tab-contracts" tabindex="0" hidden>
                            <header class="mc-customer-document-heading">
                                <div>
                                    <span class="mc-customer-eyebrow">Customer documents</span>
                                    <h2>Contracts <span class="mc-customer-count">{{ number_format($overview['contracts']) }}</span></h2>
                                </div>
                                <a href="{{ route('staff.contracts.index', ['client_id' => $customer->getKey()]) }}">View all</a>
                            </header>
                            <div class="mc-customer-document-list">
                                @forelse ($overview['contractRecords'] as $record)
                                    <article class="mc-customer-document-row">
                                        <div>
                                            <a class="mc-customer-document-name" href="{{ route('staff.contracts.show', $record['id']) }}">{{ $record['subject'] }}</a>
                                            <small>{{ $record['date'] ?: 'No date recorded' }}</small>
                                        </div>
                                        <span class="mc-customer-document-status">{{ $record['status'] }}</span>
                                    </article>
                                @empty
                                    <p class="mc-customer-document-empty">No contracts for this customer.</p>
                                @endforelse
                            </div>
                            @if ($overview['contracts'] > $overview['contractRecords']->count())
                                <p class="mc-customer-document-note">Showing the latest {{ $overview['contractRecords']->count() }} of {{ number_format($overview['contracts']) }} contracts.</p>
                            @endif
                        </section>
                    @endif

                    @if ($overview['canViewEstimates'])
                        <section id="customer-estimates-panel" class="mc-customer-document-tabpanel" role="tabpanel" aria-labelledby="customer-tab-estimates" tabindex="0" hidden>
                            <header class="mc-customer-document-heading">
                                <div>
                                    <span class="mc-customer-eyebrow">Customer documents</span>
                                    <h2>Estimates <span class="mc-customer-count">{{ number_format($overview['estimates']) }}</span></h2>
                                </div>
                                <a href="{{ route('staff.estimates.index', ['client_id' => $customer->getKey()]) }}">View all</a>
                            </header>
                            <div class="mc-customer-document-list">
                                @forelse ($overview['estimateRecords'] as $record)
                                    <article class="mc-customer-document-row">
                                        <div>
                                            <a class="mc-customer-document-name" href="{{ route('staff.estimates.show', $record['id']) }}">{{ $record['number'] }}</a>
                                            <small>{{ $record['date'] ?: 'No date recorded' }}{{ $record['expiryDate'] ? ' · Expires '.$record['expiryDate'] : '' }}</small>
                                        </div>
                                        <span class="mc-customer-document-status">{{ $record['status'] }}</span>
                                    </article>
                                @empty
                                    <p class="mc-customer-document-empty">No estimates for this customer.</p>
                                @endforelse
                            </div>
                            @if ($overview['estimates'] > $overview['estimateRecords']->count())
                                <p class="mc-customer-document-note">Showing the latest {{ $overview['estimateRecords']->count() }} of {{ number_format($overview['estimates']) }} estimates.</p>
                            @endif
                        </section>
                    @endif

                    @if ($overview['canViewInvoices'])
                        <section id="customer-billing-panel" class="mc-customer-document-tabpanel" role="tabpanel" aria-labelledby="customer-tab-billing" tabindex="0" hidden>
                            <header class="mc-customer-document-heading">
                                <div>
                                    <span class="mc-customer-eyebrow">Customer documents</span>
                                    <h2>Billing <span class="mc-customer-count">{{ number_format($overview['invoices']) }}</span></h2>
                                </div>
                                <a href="{{ route('staff.invoices.index', ['client_id' => $customer->getKey()]) }}">View all</a>
                            </header>
                            <div class="mc-customer-document-list">
                                @forelse ($overview['invoiceRecords'] as $record)
                                    <article class="mc-customer-document-row">
                                        <div>
                                            <a class="mc-customer-document-name" href="{{ route('staff.invoices.show', $record['id']) }}">{{ $record['number'] }}</a>
                                            <small>{{ $record['date'] ?: 'No date recorded' }}</small>
                                        </div>
                                        <span class="mc-customer-document-status">{{ $record['status'] }}</span>
                                    </article>
                                @empty
                                    <p class="mc-customer-document-empty">No invoices for this customer.</p>
                                @endforelse
                            </div>
                            @if ($overview['invoices'] > $overview['invoiceRecords']->count())
                                <p class="mc-customer-document-note">Showing the latest {{ $overview['invoiceRecords']->count() }} of {{ number_format($overview['invoices']) }} invoices.</p>
                            @endif
                        </section>
                    @endif

                    <section id="billing-shipping" class="mc-customer-panel">
                        <div class="mc-customer-panel-heading">
                            <div>
                                <span class="mc-customer-eyebrow">Addresses</span>
                                <h2>Billing &amp; shipping</h2>
                            </div>
                            @if ($canEdit && $writesEnabled && config('legacy.customers.address_writes_enabled'))
                                <a class="mc-customer-section-action" href="{{ route('staff.customers.addresses.edit', $customer) }}">Edit addresses</a>
                            @endif
                        </div>
                        <div class="mc-customer-address-grid">
                            @foreach (['billing' => 'Billing address', 'shipping' => 'Shipping address'] as $prefix => $label)
                                <section>
                                    <h3>{{ $label }}</h3>
                                    <dl class="mc-customer-fields">
                                        @foreach (['street' => 'Street', 'city' => 'City', 'state' => 'State', 'zip' => 'Postal code', 'country' => 'Country'] as $field => $fieldLabel)
                                            @php($value = $field === 'country' ? ($countryLabels[$customer->{$prefix.'_country'}] ?? null) : ($field === 'street' ? \App\Application\Customers\SaveCustomerAddresses::editableStreet($customer->{$prefix.'_street'}) : $customer->{$prefix.'_'.$field}))
                                            <div class="mc-customer-field"><dt>{{ $fieldLabel }}</dt><dd style="white-space:pre-line">{{ $value ?: '—' }}</dd></div>
                                        @endforeach
                                    </dl>
                                </section>
                            @endforeach
                        </div>
                    </section>

                    <section id="custom-fields" class="mc-customer-panel">
                        <div class="mc-customer-panel-heading">
                            <div>
                                <span class="mc-customer-eyebrow">Additional information</span>
                                <h2>Custom fields <span class="mc-customer-count">{{ $customerCustomFields->count() }}</span></h2>
                            </div>
                            @if ($canEdit && $writesEnabled && config('legacy.customers.custom_field_writes_enabled') && $customerCustomFields->isNotEmpty())
                                <a class="mc-customer-section-action" href="{{ route('staff.customers.custom-fields.edit', $customer) }}">Edit custom fields</a>
                            @endif
                        </div>
                        <div class="mc-customer-fields">
                            @forelse ($customerCustomFields as $field)
                                <div class="mc-customer-field"><dt>{{ $field->name }}</dt><dd style="white-space:pre-line">{{ $customFields->plainText($customerCustomFieldValues[$field->id] ?? null) ?: '—' }}</dd></div>
                            @empty
                                <p class="mc-empty">No active customer custom fields.</p>
                            @endforelse
                        </div>
                    </section>

                </div>
            </div>
        </div>
    </div>
</x-admin-layout>
