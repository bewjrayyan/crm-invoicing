<x-admin-layout title="Payment" :heading="'Payment #'.$payment->id" description="Recorded payment details.">
    <a class="mc-customer-back" href="{{ route('staff.payments.index') }}">← Payments</a>
    <div class="mc-form-actions"><a class="mc-primary-action" href="{{ route('staff.payments.pdf', $payment) }}" target="_blank" rel="noopener">View receipt PDF</a><a class="mc-invoice-secondary" href="{{ route('staff.payments.pdf', ['payment' => $payment, 'download' => 1]) }}">Download receipt</a></div>
    <section class="mc-widget mc-customer-panel"><h2>Payment details</h2><dl class="mc-customer-fields">
        @foreach ([
            'Invoice' => $payment->invoice ? $presentation->number($payment->invoice, $padding) : 'Invoice #'.$payment->invoiceid,
            'Customer' => $payment->invoice?->customer?->company ?: '—',
            'Date' => $payment->date?->format('d-m-Y'),
            'Amount' => $payment->invoice ? $presentation->money($payment->invoice, (string) $payment->amount) : $payment->amount,
            'Mode' => $payment->paymentModeRecord?->name ?: ($payment->paymentmethod ?: $payment->paymentmode),
            'Transaction ID' => $payment->transactionid,
            'Note' => $presentation->plainText($payment->note),
        ] as $label => $value)<div class="mc-customer-field"><dt>{{ $label }}</dt><dd>{{ $value ?: '—' }}</dd></div>@endforeach
        @if ($canViewInvoice)
            <div class="mc-customer-field"><dt>Invoice detail</dt><dd><a href="{{ route('staff.invoices.show', $payment->invoice) }}">Open invoice</a></dd></div>
        @endif
    </dl></section>
    @if ($canEditPayment)
        <section class="mc-widget mc-customer-panel"><h2>Edit payment</h2><form method="POST" action="{{ route('staff.payments.update', $payment) }}" class="mc-customer-form">@csrf @method('PUT')
            @include('admin.payments.fields', ['invoice' => $payment->invoice])
            <div class="mc-form-actions"><button type="submit" class="mc-primary-action">Save payment</button></div>
        </form></section>
    @endif
    @if ($canDeletePayment)
        <form method="POST" action="{{ route('staff.payments.destroy', $payment) }}" class="mc-form-actions" data-confirm="Delete this payment record? The invoice balance will be recalculated. No refund will be sent.">@csrf @method('DELETE')<button class="mc-ticket-delete" type="submit">Delete payment record</button></form>
    @endif
</x-admin-layout>
