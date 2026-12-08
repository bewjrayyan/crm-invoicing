<x-admin-layout title="Expense" :heading="$expense->expense_name ?: 'Expense #'.$expense->id" description="Expense, tax, billing and receipt details.">
    <a class="mc-customer-back" href="{{ route('staff.expenses.index') }}">← Expenses</a>
    @if ($canCopy)<form method="POST" action="{{ route('staff.expenses.copy', $expense) }}" class="mc-customer-form">@csrf<button class="mc-primary-action" type="submit">Copy expense</button></form>@endif
    @if ($canEdit)<p><a class="mc-secondary-action" href="{{ route('staff.expenses.edit', $expense) }}">Edit expense</a></p>@endif
    <section class="mc-widget mc-customer-panel"><h2>Expense details</h2><dl class="mc-customer-fields">
        @foreach ([
            'Category' => $expense->categoryRecord?->name ?: 'Category #'.$expense->category,
            'Date' => $expense->date?->format('d-m-Y'),
            'Reference' => $expense->reference_no,
            'Amount' => $presentation->money($expense, (string) $expense->amount, $removeZeroDecimals),
            'Tax 1' => $expense->firstTax ? $expense->firstTax->name.' ('.$expense->firstTax->taxrate.'%)' : '—',
            'Tax 2' => $expense->secondTax ? $expense->secondTax->name.' ('.$expense->secondTax->taxrate.'%)' : '—',
            'Total with tax' => $presentation->money($expense, $presentation->totalWithTax($expense), $removeZeroDecimals),
            'Currency' => $expense->currencyRecord?->name ?: 'Currency #'.$expense->currency,
            'Paid via' => $expense->paymentModeRecord?->name ?: ($expense->paymentmode ?: '—'),
            'Customer' => $expense->customer?->company ?: '—',
            'Project' => $expense->project?->name ?: '—',
            'Billing' => $presentation->billableStatus($expense),
            'Invoice' => $expense->invoiceid ? '#'.$expense->invoiceid : '—',
            'Recurring' => $expense->recurring ? 'Yes' : 'No',
        ] as $label => $value)<div class="mc-customer-field"><dt>{{ $label }}</dt><dd>{{ $value ?: '—' }}</dd></div>@endforeach
    </dl></section>
    @if ($expense->note)<section class="mc-widget mc-customer-panel"><h2>Note</h2><p class="mc-project-description">{{ html_entity_decode(preg_replace('/<br\s*\/?>/i', "\n", $expense->note), ENT_QUOTES | ENT_HTML5, 'UTF-8') }}</p></section>@endif
    <section class="mc-widget mc-customer-panel"><h2>Receipt</h2><div class="mc-widget-body">
        @if ($receiptAvailable)
            <a href="{{ route('staff.expenses.receipt', $expense->receipt) }}">Download {{ $expense->receipt->file_name }}</a>
            @if ($receiptWritesEnabled && ($staff->isAdministrator() || (int) $expense->receipt->staffid === (int) $staff->getKey()))
                <form method="POST" action="{{ route('staff.expenses.receipt.destroy', $expense) }}" data-confirm="Move this receipt to recovery storage?">
                    @csrf @method('DELETE')
                    <button type="submit" class="mc-secondary-action">Delete receipt</button>
                </form>
            @endif
        @elseif ($expense->receipt)
            <p class="mc-empty">Receipt unavailable in Laravel storage.</p>
        @else
            <p class="mc-empty">No receipt attached.</p>
        @endif
        @if ($receiptWritesEnabled && ! $expense->receipt)
            <form method="POST" action="{{ route('staff.expenses.receipt.store', $expense) }}" enctype="multipart/form-data" class="mc-customer-form">
                @csrf
                <div class="mc-form-field"><label for="expense-receipt">Upload receipt (up to 10 MB)</label><input id="expense-receipt" type="file" name="file" required>
                    @error('file')
                        <p role="alert">{{ $message }}</p>
                    @enderror
                </div>
                <div class="mc-form-actions"><button type="submit" class="mc-primary-action">Upload receipt</button></div>
            </form>
        @endif
    </div></section>
    @if ($expense->recurring_from || $expense->childExpenses->isNotEmpty())
        <section class="mc-widget mc-customer-panel"><h2>Recurring expenses</h2><div class="mc-widget-body">
            @if ($expense->recurring_from)<p>Created from expense <a href="{{ route('staff.expenses.show', $expense->recurring_from) }}">#{{ $expense->recurring_from }}</a>.</p>@endif
            @foreach ($expense->childExpenses as $child)<p><a href="{{ route('staff.expenses.show', $child) }}">{{ $child->categoryRecord?->name ?: 'Expense #'.$child->id }}</a> · {{ $child->date?->format('d-m-Y') }} · {{ $child->expense_name }}</p>@endforeach
        </div></section>
    @endif
</x-admin-layout>
