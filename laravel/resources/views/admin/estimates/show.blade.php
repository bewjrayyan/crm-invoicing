<x-admin-layout title="Estimate" :heading="$presentation->estimateNumber($estimate, $padding)" description="Sales estimate details.">
    <a class="mc-customer-back" href="{{ route('staff.estimates.index') }}">← Estimates</a>
    @if ($estimate->hash)
        <a class="mc-customer-back" href="{{ route('public.sales.estimates.show', ['estimateId' => $estimate, 'hash' => $estimate->hash]) }}" target="_blank" rel="noopener">Open public link</a>
    @endif
    <section class="mc-widget mc-customer-panel"><h2>Estimate details</h2><dl class="mc-customer-fields">
        @foreach ([
            'Customer' => $estimate->customer?->company ?: ($estimate->deleted_customer_name ?: 'Customer #'.$estimate->clientid),
            'Status' => $presentation->estimateStatus($estimate->status),
            'Date' => $estimate->date?->format('d-m-Y'),
            'Expiry' => $estimate->expirydate?->format('d-m-Y'),
            'Reference' => $estimate->reference_no,
            'Currency' => $estimate->currencyRecord?->name ?: 'Currency #'.$estimate->currency,
            'Sales agent' => $estimate->saleAgent ? trim($estimate->saleAgent->firstname.' '.$estimate->saleAgent->lastname) : '—',
            'Subtotal' => $presentation->money($estimate->currencyRecord, (string) $estimate->subtotal, $removeZeroDecimals),
            'Tax' => $presentation->money($estimate->currencyRecord, (string) $estimate->total_tax, $removeZeroDecimals),
            'Total' => $presentation->money($estimate->currencyRecord, (string) $estimate->total, $removeZeroDecimals),
        ] as $label => $value)<div class="mc-customer-field"><dt>{{ $label }}</dt><dd>{{ $value ?: '—' }}</dd></div>@endforeach
    </dl></section>
    <section class="mc-widget"><h2>Items</h2><div class="mc-sales-table-wrap"><table class="mc-sales-table"><thead><tr><th scope="col">Description</th><th scope="col">Quantity</th><th scope="col">Rate</th><th scope="col">Taxes</th></tr></thead><tbody>
        @forelse ($estimate->items as $item)<tr><td>{{ $item->description }}@if ($item->long_description)<p class="mc-sales-item-note">{{ $item->long_description }}</p>@endif</td><td>{{ $item->qty }} {{ $item->unit }}</td><td>{{ $presentation->money($estimate->currencyRecord, (string) $item->rate, $removeZeroDecimals) }}</td><td>@forelse ($item->taxes as $tax){{ $tax->taxname }} ({{ $tax->taxrate }}%)@unless ($loop->last), @endunless @empty — @endforelse</td></tr>@empty<tr><td colspan="4" class="mc-empty">No items.</td></tr>@endforelse
    </tbody></table></div></section>
    @if ($estimate->clientnote)<section class="mc-widget mc-customer-panel"><h2>Client note</h2><p class="mc-project-description">{{ $estimate->clientnote }}</p></section>@endif
    @if ($estimate->terms)<section class="mc-widget mc-customer-panel"><h2>Terms</h2><p class="mc-project-description">{{ $estimate->terms }}</p></section>@endif
</x-admin-layout>
