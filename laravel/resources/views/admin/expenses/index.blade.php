<x-admin-layout title="Expenses" heading="Expenses" description="Expense records from the Laravel database clone.">
    <section class="mc-widget">
        <h2>Expenses</h2>
        @if (auth('staff')->user()?->canPerform('create', 'expenses'))<p><a href="{{ route('staff.expenses.create') }}" class="mc-primary-action">Add expense</a></p>@endif
        @if ($summaryCurrency)
            <div class="mc-invoice-head"><p>Expense totals for {{ $summaryYear }} · {{ $summaryCurrency->name }}. Totals include both expense taxes.</p></div>
            <div class="mc-invoice-stats" aria-label="Expense totals">
                @foreach (['all' => 'All', 'billable' => 'Billable', 'non_billable' => 'Not billable', 'billed' => 'Billed', 'unbilled' => 'Unbilled'] as $key => $label)
                    <div class="mc-invoice-stat"><span class="mc-invoice-status is-{{ $key === 'billed' ? 2 : ($key === 'unbilled' ? 1 : 5) }}">{{ $label }}</span><small>{{ $totals[$key]['count'] }} records</small><strong>{{ $money->money($summaryCurrency, $totals[$key]['amount'], $removeZeroDecimals) }}</strong></div>
                @endforeach
            </div>
        @endif
        <form method="GET" action="{{ route('staff.expenses.index') }}" class="mc-directory-search mc-sales-filters mc-expense-filters">
            <label for="expense-search">Name or reference</label><input id="expense-search" name="q" value="{{ $search }}" maxlength="100">
            <label for="expense-category">Category</label><select id="expense-category" name="category"><option value="">All</option>@foreach ($categories as $category)<option value="{{ $category->id }}" @selected($categoryId === (int) $category->id)>{{ $category->name }}</option>@endforeach</select>
            <label for="expense-year">Year</label><input id="expense-year" type="number" name="year" value="{{ $year }}" min="1900" max="2100" placeholder="All">
            <label for="expense-summary-currency">Totals currency</label><select id="expense-summary-currency" name="summary_currency">@foreach ($currencies as $currency)<option value="{{ $currency->id }}" @selected($summaryCurrency?->getKey() === $currency->getKey())>{{ $currency->name }}</option>@endforeach</select>
            <label for="expense-billable">Billable</label><select id="expense-billable" name="billable"><option value="">All</option><option value="1" @selected($billable === 1)>Yes</option><option value="0" @selected($billable === 0)>No</option></select>
            @if ($clientId)<input type="hidden" name="client_id" value="{{ $clientId }}">@endif
            <button type="submit" class="mc-primary-action">Filter</button>
            @if ($search || $categoryId || $clientId || $year || $billable !== null)<a href="{{ route('staff.expenses.index') }}">Clear</a>@endif
        </form>
        <div class="mc-sales-table-wrap"><table class="mc-sales-table"><thead><tr><th scope="col">Expense</th><th scope="col">Category</th><th scope="col">Date</th><th scope="col">Customer / project</th><th scope="col">Total with tax</th><th scope="col">Billing</th></tr></thead><tbody>
            @forelse ($expenses as $expense)
                <tr><td><a href="{{ route('staff.expenses.show', $expense) }}">{{ $expense->expense_name ?: 'Expense #'.$expense->id }}</a>@if ($expense->reference_no)<p class="mc-sales-item-note">{{ $expense->reference_no }}</p>@endif</td><td>{{ $expense->categoryRecord?->name ?: 'Category #'.$expense->category }}</td><td>{{ $expense->date?->format('d-m-Y') }}</td><td>{{ $expense->customer?->company ?: '—' }}@if ($expense->project)<p class="mc-sales-item-note">{{ $expense->project->name }}</p>@endif</td><td>{{ $presentation->money($expense, $presentation->totalWithTax($expense), $removeZeroDecimals) }}</td><td>{{ $presentation->billableStatus($expense) }}@if ($expense->recurring) · Recurring @endif</td></tr>
            @empty<tr><td colspan="6" class="mc-empty">No visible expenses found.</td></tr>@endforelse
        </tbody></table></div>
        @if ($expenses->hasPages())<div class="mc-pagination">{{ $expenses->links() }}</div>@endif
    </section>
</x-admin-layout>
