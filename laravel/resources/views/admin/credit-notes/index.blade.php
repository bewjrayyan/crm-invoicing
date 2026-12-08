<x-admin-layout title="Credit notes" heading="Credit notes" description="Sales credits from the Laravel database clone.">
    <section class="mc-widget">
        <h2>Credit notes</h2>
        <form method="GET" action="{{ route('staff.credit-notes.index') }}" class="mc-directory-search mc-sales-filters">
            <label for="credit-search">Number or reference</label><input id="credit-search" name="q" value="{{ $search }}" maxlength="100">
            <label for="credit-status">Status</label><select id="credit-status" name="status"><option value="">All statuses</option>@foreach ([1 => 'Open', 2 => 'Closed', 3 => 'Void'] as $id => $label)<option value="{{ $id }}" @selected($status === $id)>{{ $label }}</option>@endforeach</select>
            @if ($clientId)<input type="hidden" name="client_id" value="{{ $clientId }}">@endif
            <button type="submit" class="mc-primary-action">Filter</button>
            @if ($search || $status || $clientId)<a href="{{ route('staff.credit-notes.index') }}">Clear</a>@endif
        </form>
        <div class="mc-sales-table-wrap"><table class="mc-sales-table"><thead><tr><th scope="col">Credit note</th><th scope="col">Date</th><th scope="col">Customer</th><th scope="col">Status</th><th scope="col">Reference</th><th scope="col">Total</th><th scope="col">Remaining</th></tr></thead><tbody>
            @forelse ($notes as $note)
                <tr><td><a href="{{ route('staff.credit-notes.show', $note) }}">{{ $presentation->creditNoteNumber($note, $padding) }}</a></td><td>{{ $note->date?->format('d-m-Y') }}</td><td>{{ $note->customer?->company ?: ($note->deleted_customer_name ?: 'Customer #'.$note->clientid) }}</td><td>{{ $presentation->creditNoteStatus($note->status) }}</td><td>{{ $note->reference_no ?: '—' }}</td><td>{{ $presentation->money($note->currencyRecord, (string) $note->total, $removeZeroDecimals) }}</td><td>{{ $presentation->money($note->currencyRecord, $presentation->remainingCredit($note), $removeZeroDecimals) }}</td></tr>
            @empty
                <tr><td colspan="7" class="mc-empty">No visible credit notes found.</td></tr>
            @endforelse
        </tbody></table></div>
        @if ($notes->hasPages())<div class="mc-pagination">{{ $notes->links() }}</div>@endif
    </section>
</x-admin-layout>
