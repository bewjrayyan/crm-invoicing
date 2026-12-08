<x-admin-layout title="Credit note" :heading="$presentation->creditNoteNumber($creditNote, $padding)" description="Credit note and allocation history.">
    <a class="mc-customer-back" href="{{ route('staff.credit-notes.index') }}">← Credit notes</a>
    <section class="mc-widget mc-customer-panel"><h2>Credit note details</h2><dl class="mc-customer-fields">
        @foreach ([
            'Customer' => $creditNote->customer?->company ?: ($creditNote->deleted_customer_name ?: 'Customer #'.$creditNote->clientid),
            'Status' => $presentation->creditNoteStatus($creditNote->status),
            'Date' => $creditNote->date?->format('d-m-Y'),
            'Reference' => $creditNote->reference_no,
            'Currency' => $creditNote->currencyRecord?->name ?: 'Currency #'.$creditNote->currency,
            'Subtotal' => $presentation->money($creditNote->currencyRecord, (string) $creditNote->subtotal, $removeZeroDecimals),
            'Tax' => $presentation->money($creditNote->currencyRecord, (string) $creditNote->total_tax, $removeZeroDecimals),
            'Total' => $presentation->money($creditNote->currencyRecord, (string) $creditNote->total, $removeZeroDecimals),
            'Applied to invoices' => $presentation->money($creditNote->currencyRecord, (string) ($creditNote->applied_total ?? '0.00'), $removeZeroDecimals),
            'Refunded' => $presentation->money($creditNote->currencyRecord, (string) ($creditNote->refunded_total ?? '0.00'), $removeZeroDecimals),
            'Remaining' => $presentation->money($creditNote->currencyRecord, $presentation->remainingCredit($creditNote), $removeZeroDecimals),
        ] as $label => $value)<div class="mc-customer-field"><dt>{{ $label }}</dt><dd>{{ $value ?: '—' }}</dd></div>@endforeach
    </dl></section>
    <section class="mc-widget"><h2>Items</h2><div class="mc-sales-table-wrap"><table class="mc-sales-table"><thead><tr><th scope="col">Description</th><th scope="col">Quantity</th><th scope="col">Rate</th><th scope="col">Taxes</th></tr></thead><tbody>
        @forelse ($creditNote->items as $item)<tr><td>{{ $item->description }}@if ($item->long_description)<p class="mc-sales-item-note">{{ $item->long_description }}</p>@endif</td><td>{{ $item->qty }} {{ $item->unit }}</td><td>{{ $presentation->money($creditNote->currencyRecord, (string) $item->rate, $removeZeroDecimals) }}</td><td>@forelse ($item->taxes as $tax){{ $tax->taxname }} ({{ $tax->taxrate }}%)@unless ($loop->last), @endunless @empty — @endforelse</td></tr>@empty<tr><td colspan="4" class="mc-empty">No items.</td></tr>@endforelse
    </tbody></table></div></section>
    @if ($canApplyCredit)
        <section class="mc-widget"><h2>Apply credit to invoice</h2><form method="POST" action="{{ route('staff.credit-notes.apply', $creditNote) }}" class="mc-customer-form">@csrf
            <input type="hidden" name="submission_token" value="{{ $creditSubmissionToken }}">
            <div class="mc-customer-form-grid"><div class="mc-form-field"><label for="credit-invoice">Invoice</label><select id="credit-invoice" name="invoice_id" required><option value="">Select invoice</option>@foreach ($eligibleInvoices as $eligible)<option value="{{ $eligible->id }}" @selected(old('invoice_id') == $eligible->id)>{{ $invoicePresentation->number($eligible, $padding) }} — {{ $invoicePresentation->money($eligible, $invoicePresentation->balance($eligible)) }}</option>@endforeach</select></div>
            <div class="mc-form-field"><label for="credit-amount">Amount</label><input id="credit-amount" type="number" name="amount" min="0.01" step="0.01" required value="{{ old('amount') }}"></div></div>
            <div class="mc-form-actions"><button type="submit" class="mc-primary-action">Apply credit</button></div>
        </form></section>
    @endif
    <section class="mc-widget"><h2>Applied to invoices</h2><div class="mc-sales-table-wrap"><table class="mc-sales-table"><thead><tr><th scope="col">Date</th><th scope="col">Invoice</th><th scope="col">Amount</th></tr></thead><tbody>
        @forelse ($creditNote->appliedCredits as $credit)<tr><td>{{ $credit->date?->format('d-m-Y') }}</td><td>#{{ $credit->invoice_id }}</td><td>{{ $presentation->money($creditNote->currencyRecord, (string) $credit->amount, $removeZeroDecimals) }}</td></tr>@empty<tr><td colspan="3" class="mc-empty">No credits applied.</td></tr>@endforelse
    </tbody></table></div></section>
    <section class="mc-widget"><h2>Refunds</h2>
        @if ($canEditRefunds && (int) $creditNote->status !== 3 && (float) $presentation->remainingCredit($creditNote) > 0)
            <form method="POST" action="{{ route('staff.credit-notes.refunds.store', $creditNote) }}" class="mc-customer-form">
                @csrf
                <h3>Record refund</h3>
                <div class="mc-customer-form-grid">
                    <div class="mc-form-field"><label for="refund-amount">Amount</label><input id="refund-amount" type="number" name="amount" value="{{ old('amount', $presentation->remainingCredit($creditNote)) }}" min="0.01" max="{{ $presentation->remainingCredit($creditNote) }}" step="0.01" required></div>
                    <div class="mc-form-field"><label for="refund-date">Refunded on</label><input id="refund-date" type="date" name="refunded_on" value="{{ old('refunded_on', now()->toDateString()) }}" required></div>
                    <div class="mc-form-field"><label for="refund-mode">Payment mode</label><select id="refund-mode" name="payment_mode" required><option value="">Select payment mode</option>@foreach ($paymentModes->where('active', true) as $mode)<option value="{{ $mode->id }}" @selected(old('payment_mode') == $mode->id)>{{ $mode->name }}</option>@endforeach</select></div>
                    <div class="mc-form-field"><label for="refund-note">Note</label><textarea id="refund-note" name="note" rows="3" maxlength="10000">{{ old('note') }}</textarea></div>
                </div>
                <div class="mc-form-actions"><button type="submit" class="mc-primary-action">Record refund</button></div>
            </form>
        @endif
        <div class="mc-sales-table-wrap"><table class="mc-sales-table"><thead><tr><th scope="col">Date</th><th scope="col">Payment mode</th><th scope="col">Amount</th><th scope="col">Note</th>@if ($canEditRefunds || $canDeleteRefunds)<th scope="col">Actions</th>@endif</tr></thead><tbody>
        @forelse ($creditNote->refunds as $refund)<tr><td>{{ $refund->refunded_on?->format('d-m-Y') }}</td><td>{{ $paymentModes->firstWhere('id', (int) $refund->payment_mode)?->name ?: ($refund->payment_mode ?: '—') }}</td><td>{{ $presentation->money($creditNote->currencyRecord, (string) $refund->amount, $removeZeroDecimals) }}</td><td>{{ preg_replace('/<br\s*\/?>/i', "\n", $refund->note ?? '') ?: '—' }}</td>
            @if ($canEditRefunds || $canDeleteRefunds)<td>
                @if ($canEditRefunds && (int) $creditNote->status !== 3)<details><summary>Edit</summary><form method="POST" action="{{ route('staff.credit-notes.refunds.update', [$creditNote, $refund]) }}" class="mc-ticket-note-form">@csrf @method('PUT')
                    <label for="refund-amount-{{ $refund->id }}">Amount</label><input id="refund-amount-{{ $refund->id }}" type="number" name="amount" value="{{ $refund->amount }}" min="0.01" step="0.01" required>
                    <label for="refund-date-{{ $refund->id }}">Refunded on</label><input id="refund-date-{{ $refund->id }}" type="date" name="refunded_on" value="{{ $refund->refunded_on?->toDateString() }}" required>
                    <label for="refund-mode-{{ $refund->id }}">Payment mode</label><select id="refund-mode-{{ $refund->id }}" name="payment_mode" required>@foreach ($paymentModes as $mode)<option value="{{ $mode->id }}" @selected((string) $refund->payment_mode === (string) $mode->id)>{{ $mode->name }}</option>@endforeach</select>
                    <label for="refund-note-{{ $refund->id }}">Note</label><textarea id="refund-note-{{ $refund->id }}" name="note" maxlength="10000" rows="3">{{ preg_replace('/<br\s*\/?>/i', "\n", $refund->note ?? '') }}</textarea>
                    <button class="mc-primary-action" type="submit">Save refund</button></form></details>@endif
                @if ($canDeleteRefunds && (int) $creditNote->status !== 3)<form method="POST" action="{{ route('staff.credit-notes.refunds.destroy', [$creditNote, $refund]) }}" data-confirm="Delete this refund?">@csrf @method('DELETE')<button class="mc-ticket-delete" type="submit">Delete</button></form>@endif
            </td>@endif
        </tr>@empty<tr><td colspan="{{ $canEditRefunds || $canDeleteRefunds ? 5 : 4 }}" class="mc-empty">No refunds recorded.</td></tr>@endforelse
    </tbody></table></div></section>
    @if ($creditNote->clientnote)<section class="mc-widget mc-customer-panel"><h2>Client note</h2><p class="mc-project-description">{{ $creditNote->clientnote }}</p></section>@endif
    @if ($creditNote->terms)<section class="mc-widget mc-customer-panel"><h2>Terms</h2><p class="mc-project-description">{{ $creditNote->terms }}</p></section>@endif
</x-admin-layout>
