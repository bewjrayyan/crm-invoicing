<x-admin-layout title="Proposals" heading="Proposals" description="Sales proposals from the Laravel database clone.">
    <section class="mc-widget">
        <h2>Proposals</h2>
        <form method="GET" action="{{ route('staff.proposals.index') }}" class="mc-directory-search mc-sales-filters">
            <label for="proposal-search">Subject, recipient or number</label><input id="proposal-search" name="q" value="{{ $search }}" maxlength="100">
            <label for="proposal-status">Status</label><select id="proposal-status" name="status"><option value="">All statuses</option>@foreach ([1 => 'Open', 2 => 'Declined', 3 => 'Accepted', 4 => 'Sent', 5 => 'Revised', 6 => 'Draft'] as $id => $label)<option value="{{ $id }}" @selected($status === $id)>{{ $label }}</option>@endforeach</select>
            <button type="submit" class="mc-primary-action">Filter</button>
            @if ($search || $status)<a href="{{ route('staff.proposals.index') }}">Clear</a>@endif
        </form>
        <div class="mc-sales-table-wrap"><table class="mc-sales-table"><thead><tr><th scope="col">Proposal</th><th scope="col">Subject</th><th scope="col">To</th><th scope="col">Date</th><th scope="col">Open until</th><th scope="col">Total</th><th scope="col">Status</th></tr></thead><tbody>
            @forelse ($proposals as $proposal)
                <tr><td><a href="{{ route('staff.proposals.show', $proposal) }}">{{ $presentation->proposalNumber($proposal, $prefix, $padding) }}</a></td><td>{{ $proposal->subject }}</td><td>{{ $proposal->proposal_to ?: '—' }}</td><td>{{ $proposal->date?->format('d-m-Y') }}</td><td>{{ $proposal->open_till?->format('d-m-Y') ?: '—' }}</td><td>{{ $presentation->money((int) $proposal->currency === 0 ? $baseCurrency : $proposal->currencyRecord, (string) ($proposal->total ?? '0.00'), $removeZeroDecimals) }}</td><td>{{ $presentation->proposalStatus($proposal->status) }}</td></tr>
            @empty
                <tr><td colspan="7" class="mc-empty">No visible proposals found.</td></tr>
            @endforelse
        </tbody></table></div>
        @if ($proposals->hasPages())<div class="mc-pagination">{{ $proposals->links() }}</div>@endif
    </section>
</x-admin-layout>
