<x-admin-layout title="Customers" heading="Customers" description="Manage customer accounts, contacts, and account details.">
    <div class="mc-customer-directory">
        <div class="mc-customer-toolbar">
            <span class="mc-customer-view" aria-current="page">Table View</span>

            <form method="GET" action="{{ route('staff.customers.index') }}" class="mc-customer-filters">
                <label for="customer-search" class="sr-only">Search customers</label>
                <input id="customer-search" name="q" value="{{ $search }}" placeholder="Search customers or contacts">

                <label for="customer-status" class="sr-only">Customer status</label>
                <select id="customer-status" name="status">
                    <option value="all" @selected($status === 'all')>All statuses</option>
                    <option value="active" @selected($status === 'active')>Active</option>
                    <option value="inactive" @selected($status === 'inactive')>Inactive</option>
                </select>

                <label for="customer-sort" class="sr-only">Sort customers</label>
                <select id="customer-sort" name="sort">
                    <option value="company" @selected($sort === 'company')>Company name</option>
                    <option value="newest" @selected($sort === 'newest')>Newest first</option>
                    <option value="contacts" @selected($sort === 'contacts')>Most contacts</option>
                </select>

                <button type="submit" class="mc-customer-filter-button">Apply</button>
            </form>

            @if (auth('staff')->user()->canPerform('create', 'customers'))
                <a href="{{ route('staff.customers.create') }}" class="mc-customer-add">+ Add company</a>
            @endif
        </div>

        <section class="mc-customer-metrics" aria-label="Customer overview">
            <article aria-label="Total customers: {{ number_format($metrics['total']) }}">
                <span>Total customers</span>
                <strong>{{ number_format($metrics['total']) }}</strong>
                <small>Accounts visible to you</small>
            </article>
            <article aria-label="Active customers: {{ number_format($metrics['active']) }}">
                <span>Active customers</span>
                <strong>{{ number_format($metrics['active']) }}</strong>
                <small>Currently marked active</small>
            </article>
            <article aria-label="Total contacts: {{ number_format($metrics['contacts']) }}">
                <span>Total contacts</span>
                <strong>{{ number_format($metrics['contacts']) }}</strong>
                <small>Across visible accounts</small>
            </article>
            <article aria-label="New this month: {{ number_format($metrics['newThisMonth']) }}">
                <span>New this month</span>
                <strong>{{ number_format($metrics['newThisMonth']) }}</strong>
                <small>{{ now()->format('F Y') }}</small>
            </article>
        </section>

        <section class="mc-customer-table-card" aria-label="Customer accounts">
            <div class="mc-customer-table-heading">
                <div>
                    <h2>Customer accounts</h2>
                    <p>{{ $customers->total() }} {{ $customers->total() === 1 ? 'account' : 'accounts' }} in this view</p>
                </div>
            </div>

            <div class="mc-customer-table-scroll">
                <table class="mc-customer-table">
                    <thead>
                        <tr>
                            <th scope="col">Company</th>
                            <th scope="col">Location</th>
                            <th scope="col">Primary contact</th>
                            <th scope="col">Created by</th>
                            <th scope="col">Contacts</th>
                            <th scope="col">Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($customers as $customer)
                            @php
                                $primary = $customer->contacts->first();
                                $company = $customer->company ?: trim(($primary?->firstname ?? '').' '.($primary?->lastname ?? '')) ?: 'Customer #'.$customer->getKey();
                                $location = collect([
                                    $customer->city,
                                    $customer->state,
                                    $countryLabels[$customer->country] ?? null,
                                ])->filter()->implode(', ');
                            @endphp
                            <tr>
                                <td>
                                    <a class="mc-customer-company" href="{{ route('staff.customers.show', $customer) }}">{{ $company }}</a>
                                    <span class="mc-customer-id">Customer #{{ $customer->getKey() }}</span>
                                </td>
                                <td>{{ $location ?: '—' }}</td>
                                <td>
                                    @if ($primary)
                                        <span class="mc-customer-contact-name">{{ trim($primary->firstname.' '.$primary->lastname) ?: 'Primary contact' }}</span>
                                        <span class="mc-customer-contact-email">{{ $primary->email ?: 'No email address' }}</span>
                                    @else
                                        <span class="mc-customer-muted">No primary contact</span>
                                    @endif
                                </td>
                                <td>{{ $ownerLabels[$customer->addedfrom] ?? 'Unassigned' }}</td>
                                <td>{{ number_format($customer->contacts_count) }}</td>
                                <td>
                                    <span class="mc-customer-status {{ $customer->active ? 'is-active' : 'is-inactive' }}">
                                        {{ $customer->active ? 'Active' : 'Inactive' }}
                                    </span>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="mc-customer-empty">No customers match these filters.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if ($customers->hasPages())
                <div class="mc-customer-pagination">{{ $customers->links() }}</div>
            @endif
        </section>
    </div>
</x-admin-layout>
