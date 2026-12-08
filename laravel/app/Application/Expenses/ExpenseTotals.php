<?php

namespace App\Application\Expenses;

use App\Models\Currency;
use App\Models\Expense;
use App\Models\Staff;
use Illuminate\Database\Eloquent\Collection;

final class ExpenseTotals
{
    /** @return array<string, array{count: int, amount: string}> */
    public function calculate(Staff $staff, Currency $currency, int $year, ?int $clientId = null): array
    {
        abort_unless($staff->canPerform('view', 'expenses') || $staff->canPerform('view_own', 'expenses'), 403);

        $buckets = array_fill_keys(['all', 'billable', 'non_billable', 'billed', 'unbilled'], ['count' => 0, 'total' => 0.0]);
        Expense::query()
            ->select(['id', 'currency', 'amount', 'tax', 'tax2', 'billable', 'invoiceid'])
            ->when(! $staff->canPerform('view', 'expenses'), fn ($query) => $query->where('addedfrom', $staff->getKey()))
            ->where('currency', $currency->getKey())
            ->whereBetween('date', [$year.'-01-01', $year.'-12-31'])
            ->when($clientId !== null, fn ($query) => $query->where('clientid', $clientId))
            ->with(['firstTax:id,taxrate', 'secondTax:id,taxrate', 'invoice:id,status'])
            ->chunkById(500, function (Collection $expenses) use (&$buckets): void {
                foreach ($expenses as $expense) {
                    $amount = (float) $expense->amount;
                    $total = $amount;
                    if ((int) $expense->tax !== 0) {
                        $total += ($total / 100 * (float) $expense->firstTax?->taxrate);
                    }
                    if ((int) $expense->tax2 !== 0) {
                        $total += ($amount / 100 * (float) $expense->secondTax?->taxrate);
                    }
                    $names = ['all', $expense->billable ? 'billable' : 'non_billable'];
                    if ($expense->billable && $expense->invoiceid === null) {
                        $names[] = 'unbilled';
                    } elseif ($expense->billable && (int) $expense->invoice?->status === 2) {
                        $names[] = 'billed';
                    }
                    foreach ($names as $name) {
                        $buckets[$name]['count']++;
                        $buckets[$name]['total'] += $total;
                    }
                }
            });

        foreach ($buckets as &$bucket) {
            $bucket['amount'] = number_format($bucket['total'], 2, '.', '');
            unset($bucket['total']);
        }

        return $buckets;
    }
}
