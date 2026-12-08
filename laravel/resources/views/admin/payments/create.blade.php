<x-admin-layout title="Record payment" :heading="'Record payment — '.$presentation->number($invoice, $padding)" :description="$invoice->customer?->company ?? ''">
    <a class="mc-customer-back" href="{{ route('staff.invoices.show', $invoice) }}">← Invoice</a>
    <section class="mc-widget mc-customer-panel"><h2>Balance due: {{ $presentation->money($invoice, $presentation->balance($invoice)) }}</h2>
        <form method="POST" action="{{ route('staff.payments.store', $invoice) }}" class="mc-customer-form">
            @csrf
            <input type="hidden" name="submission_token" value="{{ $submissionToken }}">
            @include('admin.payments.fields', ['payment' => null])
            <label><input type="checkbox" name="do_not_send_email_template" value="1" checked required> Record payment without sending an email receipt</label>
            <div class="mc-form-actions"><button type="submit" class="mc-primary-action">Save payment</button><a href="{{ route('staff.invoices.show', $invoice) }}">Cancel</a></div>
        </form>
    </section>
</x-admin-layout>
