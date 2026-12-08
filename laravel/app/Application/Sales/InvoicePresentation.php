<?php

namespace App\Application\Sales;

use App\Models\Invoice;
use App\Models\InvoiceItem;

final class InvoicePresentation
{
    public function number(Invoice $invoice, int $padding): string
    {
        $prefix = (string) $invoice->prefix;
        if ($invoice->status === 6) {
            return $prefix.'DRAFT';
        }

        $number = str_pad((string) $invoice->number, max(0, min($padding, 20)), '0', STR_PAD_LEFT);
        $date = $invoice->date;

        return match ($invoice->number_format) {
            1 => $prefix.$number,
            2 => $prefix.$date?->format('Y').'/'.$number,
            3 => $prefix.$number.'-'.$date?->format('y'),
            4 => $prefix.$number.'/'.$date?->format('m').'/'.$date?->format('Y'),
            default => (string) $invoice->number,
        };
    }

    public function balance(Invoice $invoice): string
    {
        $cents = $this->cents((string) $invoice->total);
        foreach ($invoice->payments as $payment) {
            $cents -= $this->cents((string) $payment->amount);
        }
        foreach ($invoice->appliedCredits as $credit) {
            $cents -= $this->cents((string) $credit->amount);
        }

        return $this->decimal($cents);
    }

    public function statusLabel(Invoice $invoice): string
    {
        return match ($invoice->status) {
            1 => 'Unpaid', 2 => 'Paid', 3 => 'Partially Paid', 4 => 'Overdue',
            5 => 'Cancelled', 6 => 'Draft', default => 'Unknown',
        };
    }

    public function paidTotal(Invoice $invoice): string
    {
        return $this->decimal($invoice->payments->sum(fn ($payment) => $this->cents((string) $payment->amount)));
    }

    public function creditTotal(Invoice $invoice): string
    {
        return $this->decimal($invoice->appliedCredits->sum(fn ($credit) => $this->cents((string) $credit->amount)));
    }

    public function lineTotal(InvoiceItem $item): string
    {
        $rate = $this->cents((string) $item->rate);
        $quantity = $this->cents((string) $item->qty);
        $product = $rate * $quantity;

        return $this->decimal(($product < 0 ? -1 : 1) * intdiv(abs($product) + 50, 100));
    }

    public function plainText(?string $html): string
    {
        $lineBreaks = preg_replace('~<(?:br\s*/?|/p|/div|/li)>~i', "\n", $html ?? '') ?? '';

        return trim(html_entity_decode(strip_tags($lineBreaks), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    public function activityLabel(string $description): string
    {
        return match ($description) {
            'invoice_activity_created' => 'Created the invoice',
            'invoice_activity_sent_to_client' => 'Sent invoice to customer',
            'invoice_activity_sent_to_client_cron' => 'Invoice sent to customer by CRON',
            'invoice_activity_marked_as_sent' => 'Marked invoice as sent',
            'invoice_activity_marked_as_cancelled' => 'Marked invoice as cancelled',
            'invoice_activity_unmarked_as_cancelled' => 'Unmarked invoice as cancelled',
            default => ucfirst(str_replace('_', ' ', preg_replace('/^(?:invoice_|activity_)/', '', $description) ?? $description)),
        };
    }

    public function money(Invoice $invoice, string $amount, bool $removeZeroDecimals = false): string
    {
        $cents = $this->cents($amount);
        $negative = $cents < 0 ? '-' : '';
        $absolute = abs($cents);
        $whole = intdiv($absolute, 100);
        $fraction = $absolute % 100;
        $currency = $invoice->currencyRecord;
        $thousands = $currency?->thousand_separator ?? ',';
        $decimal = $currency?->decimal_separator ?? '.';
        $symbol = $currency?->symbol ?? '';
        $formatted = $negative.number_format($whole, 0, '', $thousands);
        if (! $removeZeroDecimals || $fraction !== 0) {
            $formatted .= $decimal.str_pad((string) $fraction, 2, '0', STR_PAD_LEFT);
        }

        return $currency?->placement === 'after' ? $formatted.$symbol : $symbol.$formatted;
    }

    private function cents(string $amount): int
    {
        if (! preg_match('/^(-?)(\d+)(?:\.(\d{1,2}))?$/', $amount, $matches)) {
            throw new \InvalidArgumentException('Invalid stored monetary amount.');
        }

        $cents = ((int) $matches[2] * 100) + (int) str_pad($matches[3] ?? '', 2, '0');

        return $matches[1] === '-' ? -$cents : $cents;
    }

    private function decimal(int $cents): string
    {
        $absolute = abs($cents);

        return ($cents < 0 ? '-' : '').intdiv($absolute, 100).'.'.str_pad((string) ($absolute % 100), 2, '0', STR_PAD_LEFT);
    }
}
