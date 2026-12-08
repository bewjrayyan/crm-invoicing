<x-admin-layout title="Estimates" heading="Estimates" description="Sales estimates from the Laravel database clone.">
    <section class="mc-widget">
        <h2>Estimates</h2>
        <form method="GET" action="{{ route('staff.estimates.index') }}" class="mc-directory-search mc-sales-filters">
            <label for="estimate-search">Number or reference</label><input id="estimate-search" name="q" value="{{ $search }}" maxlength="100">
            <label for="estimate-status">Status</label><select id="estimate-status" name="status"><option value="">All statuses</option>@foreach ([1 => 'Draft', 2 => 'Sent', 3 => 'Declined', 4 => 'Accepted', 5 => 'Expired'] as $id => $label)<option value="{{ $id }}" @selected($status === $id)>{{ $label }}</option>@endforeach</select>
            @if ($clientId)<input type="hidden" name="client_id" value="{{ $clientId }}">@endif
            <button type="submit" class="mc-primary-action">Filter</button>
            @if ($search || $status || $clientId)<a href="{{ route('staff.estimates.index') }}">Clear</a>@endif
        </form>
        <div class="mc-sales-table-wrap"><table class="mc-sales-table"><thead><tr><th scope="col">Estimate</th><th scope="col">Customer</th><th scope="col">Date</th><th scope="col">Expiry</th><th scope="col">Total</th><th scope="col">Status</th></tr></thead><tbody>
            @forelse ($estimates as $estimate)
                <tr><td><a href="{{ route('staff.estimates.show', $estimate) }}">{{ $presentation->estimateNumber($estimate, $padding) }}</a></td><td>{{ $estimate->customer?->company ?: ($estimate->deleted_customer_name ?: 'Customer #'.$estimate->clientid) }}</td><td>{{ $estimate->date?->format('d-m-Y') }}</td><td>{{ $estimate->expirydate?->format('d-m-Y') ?: '—' }}</td><td>{{ $presentation->money($estimate->currencyRecord, (string) $estimate->total, $removeZeroDecimals) }}</td><td>{{ $presentation->estimateStatus($estimate->status) }}</td></tr>
            @empty
                <tr><td colspan="6" class="mc-empty">No visible estimates found.</td></tr>
            @endforelse
        </tbody></table></div>
        @if ($estimates->hasPages())<div class="mc-pagination">{{ $estimates->links() }}</div>@endif
    </section>
</x-admin-layout>
