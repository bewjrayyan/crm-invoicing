<x-admin-layout title="Proposal" :heading="$presentation->proposalNumber($proposal, $prefix, $padding)" description="Sales proposal details.">
    <a class="mc-customer-back" href="{{ route('staff.proposals.index') }}">← Proposals</a>
    @if ($proposal->hash)
        <a class="mc-customer-back" href="{{ route('public.sales.proposals.show', ['proposalId' => $proposal, 'hash' => $proposal->hash]) }}" target="_blank" rel="noopener">Open public link</a>
    @endif
    <section class="mc-widget mc-customer-panel"><h2>{{ $proposal->subject ?: 'Proposal details' }}</h2><dl class="mc-customer-fields">
        @foreach ([
            'To' => $proposal->proposal_to ?: '—',
            'Status' => $presentation->proposalStatus($proposal->status),
            'Date' => $proposal->date?->format('d-m-Y'),
            'Open until' => $proposal->open_till?->format('d-m-Y'),
            'Related to' => $proposal->rel_type && $proposal->rel_id ? ucfirst($proposal->rel_type).' #'.$proposal->rel_id : '—',
            'Assigned' => $proposal->assignee ? trim($proposal->assignee->firstname.' '.$proposal->assignee->lastname) : '—',
            'Currency' => $currency?->name ?: 'Currency #'.$proposal->currency,
            'Subtotal' => $presentation->money($currency, (string) $proposal->subtotal, $removeZeroDecimals),
            'Tax' => $presentation->money($currency, (string) $proposal->total_tax, $removeZeroDecimals),
            'Total' => $presentation->money($currency, (string) ($proposal->total ?? '0.00'), $removeZeroDecimals),
        ] as $label => $value)<div class="mc-customer-field"><dt>{{ $label }}</dt><dd>{{ $value ?: '—' }}</dd></div>@endforeach
    </dl></section>
    <section class="mc-widget"><h2>Items</h2><div class="mc-sales-table-wrap"><table class="mc-sales-table"><thead><tr><th scope="col">Description</th><th scope="col">Quantity</th><th scope="col">Rate</th><th scope="col">Taxes</th></tr></thead><tbody>
        @forelse ($proposal->items as $item)<tr><td>{{ $item->description }}@if ($item->long_description)<p class="mc-sales-item-note">{{ $item->long_description }}</p>@endif</td><td>{{ $item->qty }} {{ $item->unit }}</td><td>{{ $presentation->money($currency, (string) $item->rate, $removeZeroDecimals) }}</td><td>@forelse ($item->taxes as $tax){{ $tax->taxname }} ({{ $tax->taxrate }}%)@unless ($loop->last), @endunless @empty — @endforelse</td></tr>@empty<tr><td colspan="4" class="mc-empty">No items.</td></tr>@endforelse
    </tbody></table></div></section>
    @if ($proposal->content)<section class="mc-widget mc-customer-panel"><h2>Content</h2><div class="mc-project-description mc-sales-content">{{ $proposal->content }}</div></section>@endif
</x-admin-layout>
