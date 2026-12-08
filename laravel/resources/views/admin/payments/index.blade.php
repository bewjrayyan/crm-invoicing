<x-admin-layout title="Payments" heading="Payments" description="Recorded invoice payments from the Laravel database clone.">
    @if ($canSeeInvoices)<a class="mc-customer-back" href="{{ route('staff.invoices.index') }}">← Invoices</a>@endif
    <section class="mc-widget"><h2>Payments</h2><div class="mc-sales-table-wrap"><table class="mc-sales-table"><thead><tr><th scope="col">Payment</th><th scope="col">Invoice</th><th scope="col">Customer</th><th scope="col">Date</th><th scope="col">Amount</th><th scope="col">Method</th></tr></thead><tbody>
        @forelse ($payments as $payment)
            <tr><td><a href="{{ route('staff.payments.show', $payment) }}">#{{ $payment->id }}</a></td><td>{{ $payment->invoice ? $presentation->number($payment->invoice, $padding) : 'Invoice #'.$payment->invoiceid }}</td><td>{{ $payment->invoice?->customer?->company ?: '—' }}</td><td>{{ $payment->date?->format('d-m-Y') }}</td><td>{{ $payment->invoice ? $presentation->money($payment->invoice, (string) $payment->amount) : $payment->amount }}</td><td>{{ $payment->paymentModeRecord?->name ?: ($payment->paymentmethod ?: $payment->paymentmode) }}</td></tr>
        @empty<tr><td colspan="6" class="mc-empty">No visible payments found.</td></tr>@endforelse
    </tbody></table></div>@if ($payments->hasPages())<div class="mc-pagination">{{ $payments->links() }}</div>@endif</section>
</x-admin-layout>
