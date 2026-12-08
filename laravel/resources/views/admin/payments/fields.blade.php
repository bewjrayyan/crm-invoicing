<div class="mc-customer-form-grid">
    <div class="mc-form-field"><label for="payment-amount">Amount received</label><input id="payment-amount" type="number" name="amount" min="0.01" step="0.01" value="{{ old('amount', $payment?->amount ?? $presentation->balance($invoice)) }}" required></div>
    <div class="mc-form-field"><label for="payment-date">Payment date</label><input id="payment-date" type="date" name="date" value="{{ old('date', $payment?->date?->toDateString() ?? now()->toDateString()) }}" required></div>
    <div class="mc-form-field"><label for="payment-mode">Payment mode</label><select id="payment-mode" name="paymentmode" required><option value="">Select payment mode</option>@foreach ($paymentModes as $mode)<option value="{{ $mode->id }}" @selected((string) old('paymentmode', $payment?->paymentmode) === (string) $mode->id)>{{ $mode->name }}</option>@endforeach</select></div>
    <div class="mc-form-field"><label for="payment-reference">Transaction ID</label><input id="payment-reference" name="transactionid" maxlength="191" value="{{ old('transactionid', $payment?->transactionid) }}"></div>
    <div class="mc-form-field"><label for="payment-note">Note</label><textarea id="payment-note" name="note" rows="4" maxlength="10000">{{ old('note', $presentation->plainText($payment?->note)) }}</textarea></div>
</div>
