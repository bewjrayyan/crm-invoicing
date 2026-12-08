<?php

namespace App\Application\Expenses;

use App\Application\Sales\SalesDocumentPresentation;
use App\Models\Expense;

final class ExpensePresentation
{
    public function __construct(private readonly SalesDocumentPresentation $salesPresentation) {}

    public function money(Expense $expense, string $amount, bool $removeZeroDecimals = false): string
    {
        return $this->salesPresentation->money($expense->currencyRecord, $amount, $removeZeroDecimals);
    }

    public function totalWithTax(Expense $expense): string
    {
        $amount = $this->cents((string) $expense->amount);
        $taxBasis = $this->basisPoints((string) ($expense->firstTax?->taxrate ?? '0'))
            + $this->basisPoints((string) ($expense->secondTax?->taxrate ?? '0'));
        $absolute = intdiv(abs($amount) * (10000 + $taxBasis) + 5000, 10000);
        $total = $amount < 0 ? -$absolute : $absolute;

        return ($total < 0 ? '-' : '').intdiv(abs($total), 100).'.'.str_pad((string) (abs($total) % 100), 2, '0', STR_PAD_LEFT);
    }

    public function billableStatus(Expense $expense): string
    {
        if (! $expense->billable) {
            return 'Not billable';
        }
        if ($expense->invoiceid === null) {
            return 'Unbilled';
        }

        return (int) $expense->invoice?->status === 2 ? 'Billed' : 'Invoice created';
    }

    private function cents(string $amount): int
    {
        if (! preg_match('/^-?\d{1,9}(?:\.\d{1,2})?$/', $amount)) {
            throw new \InvalidArgumentException('Invalid stored expense amount.');
        }

        $negative = str_starts_with($amount, '-');
        [$whole, $fraction] = array_pad(explode('.', ltrim($amount, '-'), 2), 2, '');

        $cents = ((int) $whole * 100) + (int) str_pad($fraction, 2, '0');

        return $negative ? -$cents : $cents;
    }

    private function basisPoints(string $rate): int
    {
        if (! preg_match('/^\d{1,3}(?:\.\d{1,2})?$/', $rate)) {
            throw new \InvalidArgumentException('Invalid stored tax rate.');
        }

        [$whole, $fraction] = array_pad(explode('.', $rate, 2), 2, '');

        return ((int) $whole * 100) + (int) str_pad($fraction, 2, '0');
    }
}
