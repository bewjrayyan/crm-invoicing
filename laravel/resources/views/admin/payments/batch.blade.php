<x-admin-layout title="Batch Payments" heading="Batch Payments">
    <a class="mc-customer-back" href="{{ route('staff.invoices.index') }}">← Invoices</a>
    <section class="mc-widget"><form method="POST" action="{{ route('staff.payments.batch.store') }}" class="mc-customer-form">@csrf
        <input type="hidden" name="submission_token" value="{{ $submissionToken }}">
        <div class="mc-customer-form-grid">
            <div class="mc-form-field"><label for="batch-date">Payment date</label><input id="batch-date" type="date" name="date" value="{{ old('date', now()->toDateString()) }}" required></div>
            <div class="mc-form-field"><label for="batch-mode">Payment mode</label><select id="batch-mode" name="paymentmode" required><option value="">Select payment mode</option>@foreach ($paymentModes as $mode)<option value="{{ $mode->id }}" @selected(old('paymentmode') == $mode->id)>{{ $mode->name }}</option>@endforeach</select></div>
        </div>
        <div class="mc-sales-table-wrap"><table class="mc-sales-table"><thead><tr><th>Select</th><th>Invoice</th><th>Customer</th><th>Balance</th><th>Amount</th></tr></thead><tbody>@forelse ($invoices as $invoice)<tr><td><input type="checkbox" name="selected[]" value="{{ $invoice->id }}" aria-label="Select {{ $presentation->number($invoice, $padding) }}" @checked(in_array($invoice->id, old('selected', [])))></td><td>{{ $presentation->number($invoice, $padding) }}</td><td>{{ $invoice->customer?->company }}</td><td>{{ $presentation->money($invoice, $presentation->balance($invoice)) }}</td><td><input type="number" name="amounts[{{ $invoice->id }}]" step="0.01" min="0.01" value="{{ old('amounts.'.$invoice->id, $presentation->balance($invoice)) }}" aria-label="Payment amount for {{ $presentation->number($invoice, $padding) }}"></td></tr>@empty<tr><td colspan="5">No unpaid invoices available.</td></tr>@endforelse</tbody></table></div>
        <label><input type="checkbox" name="do_not_send_email_template" value="1" checked required> Record payments without sending email receipts</label>
        <div class="mc-form-actions"><button type="submit" class="mc-primary-action">Record selected payments</button></div>
    </form>@if ($invoices->hasPages())<div class="mc-pagination">{{ $invoices->links() }}</div>@endif</section>
</x-admin-layout>
