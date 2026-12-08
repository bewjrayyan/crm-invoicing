<x-admin-layout title="Invoices" heading="Invoices" :dashboard="true">
    <div class="mc-invoice-head">
        <div><h1>Invoices</h1><p>Manage invoices and payment history.</p></div>
        <span class="mc-invoice-year">All years</span>
    </div>

    <div class="mc-invoice-stats" aria-label="Invoice status overview">
        @foreach ([1 => 'Unpaid', 2 => 'Paid', 3 => 'Partially Paid', 4 => 'Overdue', 6 => 'Draft'] as $code => $label)
            @php $count = (int) ($statusCounts[$code] ?? 0); @endphp
            <a href="{{ route('staff.invoices.index', array_filter(['status' => $code, 'client_id' => $clientId])) }}" class="mc-invoice-stat" @if ($status === $code) aria-current="page" @endif><span class="mc-invoice-status is-{{ $code }}">{{ $label }}</span><small>{{ $totalInvoices ? number_format($count * 100 / $totalInvoices, 2) : '0.00' }}%</small><strong>{{ $count }} / {{ $totalInvoices }}</strong></a>
        @endforeach
    </div>

    <div class="mc-invoice-toolbar">
        @if (config('legacy.sales.invoice_drafts_enabled') && config('legacy.database.writes_enabled') && ! config('legacy.database.read_only') && auth('staff')->user()->canPerform('create', 'invoices'))<a class="mc-invoice-readonly" href="{{ route('staff.invoices.create') }}">+ Create New Invoice</a>@else<button type="button" class="mc-invoice-readonly" disabled title="Invoice draft creation is not enabled">+ Create New Invoice</button>@endif
        @if (config('legacy.sales.payments_enabled') && config('legacy.database.writes_enabled') && ! config('legacy.database.read_only') && auth('staff')->user()->canPerform('create', 'payments'))<a class="mc-invoice-secondary" href="{{ route('staff.payments.batch') }}">+ Batch Payments</a>@else<button type="button" class="mc-invoice-secondary" disabled title="Batch payments are not enabled for your account">+ Batch Payments</button>@endif
        @if ($selectedInvoice)<a class="mc-invoice-secondary" href="{{ route('staff.invoices.pdf', $selectedInvoice) }}" target="_blank" rel="noopener" aria-label="View selected invoice PDF"><x-admin-icon name="pdf" /></a>@endif
        @if ($canSeePayments)<a class="mc-invoice-secondary" href="{{ route('staff.payments.index') }}">Payments</a>@endif
    </div>

    <div @class(['mc-invoice-workspace', 'is-detail-view' => request()->routeIs('staff.invoices.show')]) data-invoice-workspace>
        @if ($selectedInvoice)<a class="mc-invoice-back" href="{{ route('staff.invoices.index', request()->only(['q', 'status', 'client_id', 'page'])) }}" data-invoice-back><x-admin-icon name="back" />Back to invoices</a>@endif
        <section id="invoice-list" class="mc-widget mc-invoice-list" aria-label="Invoices list">
            <h2>All invoices <span class="mc-record-count">{{ $invoices->total() }}</span></h2>
            <form method="GET" action="{{ route('staff.invoices.index') }}" class="mc-invoice-filters">
                <div class="mc-invoice-filter-field"><label class="sr-only" for="invoice-search">Search invoices</label><input id="invoice-search" placeholder="Search invoice or customer" type="search" name="q" value="{{ $search }}" placeholder="Invoice number" maxlength="100"></div>
                <div class="mc-invoice-filter-field"><label class="sr-only" for="invoice-status">Status</label><select id="invoice-status" name="status"><option value="">All statuses</option>@foreach ([1 => 'Unpaid', 2 => 'Paid', 3 => 'Partially Paid', 4 => 'Overdue', 5 => 'Cancelled', 6 => 'Draft'] as $code => $label)<option value="{{ $code }}" @selected($status === $code)>{{ $label }}</option>@endforeach</select></div>
                @if ($clientId)<input type="hidden" name="client_id" value="{{ $clientId }}">@endif
                <div class="mc-invoice-filter-actions"><button type="submit" class="mc-invoice-secondary">Filter</button>@if ($search || $status || $clientId)<a href="{{ route('staff.invoices.index') }}">Clear</a>@endif</div>
            </form>
            @if ($selectedIsOutsidePage)<div class="mc-invoice-selected-outside">Selected invoice {{ $presentation->number($selectedInvoice, $padding) }} is outside this list page.</div>@endif
            <div class="mc-sales-table-wrap"><table class="mc-sales-table mc-invoice-list-table"><thead><tr><th scope="col">Invoice #</th><th scope="col">Amount</th><th scope="col">Date</th><th scope="col">Customer</th><th scope="col">Status</th></tr></thead><tbody>
                @forelse ($invoices as $invoice)
                    <tr @class(['is-selected' => $selectedInvoice?->getKey() === $invoice->getKey()])><td><a href="{{ route('staff.invoices.show', array_merge(['invoice' => $invoice], request()->only(['q', 'status', 'client_id', 'page']))) }}" @if ($selectedInvoice?->getKey() === $invoice->getKey()) aria-current="page" @endif>{{ $presentation->number($invoice, $padding) }}</a></td><td>{{ $presentation->money($invoice, (string) $invoice->total, $removeZeroDecimals) }}</td><td>{{ $invoice->date?->format('d M Y') }}</td><td>{{ $invoice->customer?->company ?: ($invoice->deleted_customer_name ?: 'Customer #'.$invoice->clientid) }}</td><td><span class="mc-invoice-status is-{{ $invoice->status }}">{{ $presentation->statusLabel($invoice) }}</span></td></tr>
                @empty
                    <tr><td colspan="5" class="mc-empty">No visible invoices found.</td></tr>
                @endforelse
            </tbody></table></div>
            <div class="mc-invoice-list-footer"><span>Showing {{ $invoices->firstItem() ?? 0 }} to {{ $invoices->lastItem() ?? 0 }} of {{ $invoices->total() }} entries</span>@if ($invoices->hasPages())<div class="mc-pagination">{{ $invoices->links() }}</div>@endif</div>
        </section>

        <div class="mc-invoice-detail">
            @if ($selectedInvoice)
                @if ($mergeableInvoices->isNotEmpty())
                    <section class="mc-widget mc-invoice-merge" aria-label="Invoices available for merging"><h2>Invoices Available for Merging</h2><div class="mc-invoice-merge-list">
                        @foreach ($mergeableInvoices as $mergeable)<div><a href="{{ route('staff.invoices.show', $mergeable) }}">{{ $presentation->number($mergeable, $padding) }}</a><span>{{ $presentation->money($mergeable, (string) $mergeable->total, $removeZeroDecimals) }}</span><span class="mc-invoice-status is-{{ $mergeable->status }}">{{ $presentation->statusLabel($mergeable) }}</span></div>@endforeach
                    </div></section>
                @endif
                @include('admin.invoices.show', ['invoice' => $selectedInvoice])
            @else
                <section class="mc-widget"><div class="mc-widget-body mc-empty">Select an invoice to view its preview.</div></section>
            @endif
        </div>
    </div>
</x-admin-layout>
