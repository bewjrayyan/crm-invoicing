<?php

namespace App\Application\Sales;

use App\Models\CreditNote;
use App\Models\Currency;
use App\Models\Estimate;
use App\Models\Proposal;
use App\Models\SalesItem;

final class SalesDocumentPresentation
{
    public function estimateNumber(Estimate $estimate, int $padding): string
    {
        return $this->documentNumber($estimate, $padding);
    }

    public function creditNoteNumber(CreditNote $creditNote, int $padding): string
    {
        return $this->documentNumber($creditNote, $padding);
    }

    public function proposalNumber(Proposal $proposal, string $prefix, int $padding): string
    {
        return $prefix.str_pad((string) $proposal->getKey(), max(0, min($padding, 20)), '0', STR_PAD_LEFT);
    }

    public function money(?Currency $currency, string $amount, bool $removeZeroDecimals = false): string
    {
        $cents = $this->cents($amount);
        $absolute = abs($cents);
        $whole = intdiv($absolute, 100);
        $fraction = $absolute % 100;
        $formatted = ($cents < 0 ? '-' : '').number_format($whole, 0, '', $currency?->thousand_separator ?? ',');
        if (! $removeZeroDecimals || $fraction !== 0) {
            $formatted .= ($currency?->decimal_separator ?? '.').str_pad((string) $fraction, 2, '0', STR_PAD_LEFT);
        }

        $symbol = $currency?->symbol ?? '';

        return $currency?->placement === 'after' ? $formatted.$symbol : $symbol.$formatted;
    }

    public function estimateStatus(int $status): string
    {
        return [1 => 'Draft', 2 => 'Sent', 3 => 'Declined', 4 => 'Accepted', 5 => 'Expired'][$status] ?? 'Unknown';
    }

    public function lineTotal(SalesItem $item): string
    {
        $product = $this->cents((string) $item->rate) * $this->cents((string) $item->qty);
        $cents = ($product < 0 ? -1 : 1) * intdiv(abs($product) + 50, 100);
        $absolute = abs($cents);

        return ($cents < 0 ? '-' : '').intdiv($absolute, 100).'.'.str_pad((string) ($absolute % 100), 2, '0', STR_PAD_LEFT);
    }

    public function proposalStatus(int $status): string
    {
        return [1 => 'Open', 2 => 'Declined', 3 => 'Accepted', 4 => 'Sent', 5 => 'Revised', 6 => 'Draft'][$status] ?? 'Unknown';
    }

    public function plainText(?string $html): string
    {
        $lineBreaks = preg_replace('~<(?:br\s*/?|/p|/div|/li)>~i', "\n", $html ?? '') ?? '';

        return trim(html_entity_decode(strip_tags($lineBreaks), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    /**
     * @return list<string>
     */
    public function addressLines(?string $street, ?string $city, ?string $state, ?string $zip, ?string $country): array
    {
        $street = $this->plainText($street);
        $known = strtolower($street);
        $location = [];
        foreach ([$city, $state, $zip] as $part) {
            $part = $this->plainText($part);
            if ($part === '' || ($known !== '' && str_contains($known, strtolower($part)))) {
                continue;
            }
            $location[] = $part;
            $known .= ' '.strtolower($part);
        }

        $country = $this->plainText($country);
        if ($country !== '' && $known !== '' && str_contains($known, strtolower($country))) {
            $country = '';
        }

        return array_values(array_filter([$street, implode(' ', $location), $country], fn (string $line): bool => $line !== ''));
    }

    public function estimateActivityLabel(string $description): string
    {
        if (in_array($description, ['estimate_activity_created', 'invoice_activity_estimate_activity_created'], true)) {
            return 'Created the estimate';
        }
        if (in_array($description, ['estimate_activity_sent_to_client', 'invoice_activity_estimate_activity_sent_to_client'], true)) {
            return 'Sent estimate to customer';
        }

        $label = preg_replace('/^(?:invoice_activity_estimate_activity_|estimate_activity_)/', '', $description) ?? $description;

        return ucfirst(str_replace('_', ' ', $label));
    }

    public function creditNoteStatus(?int $status): string
    {
        return [1 => 'Open', 2 => 'Closed', 3 => 'Void'][$status] ?? 'Unknown';
    }

    public function remainingCredit(CreditNote $creditNote): string
    {
        $cents = $this->cents((string) $creditNote->total);
        $cents -= $this->cents((string) ($creditNote->applied_total ?? '0.00'));
        $cents -= $this->cents((string) ($creditNote->refunded_total ?? '0.00'));
        $absolute = abs($cents);

        return ($cents < 0 ? '-' : '').intdiv($absolute, 100).'.'.str_pad((string) ($absolute % 100), 2, '0', STR_PAD_LEFT);
    }

    private function documentNumber(Estimate|CreditNote $document, int $padding): string
    {
        $number = str_pad((string) $document->number, max(0, min($padding, 20)), '0', STR_PAD_LEFT);
        $prefix = (string) $document->prefix;

        return match ($document->number_format) {
            1 => $prefix.$number,
            2 => $prefix.$document->date?->format('Y').'/'.$number,
            3 => $prefix.$number.'-'.$document->date?->format('y'),
            4 => $prefix.$number.'/'.$document->date?->format('m').'/'.$document->date?->format('Y'),
            default => (string) $document->number,
        };
    }

    private function cents(string $amount): int
    {
        if (! preg_match('/^(-?)(\d+)(?:\.(\d{1,2}))?$/', $amount, $matches)) {
            throw new \InvalidArgumentException('Invalid stored monetary amount.');
        }

        $cents = ((int) $matches[2] * 100) + (int) str_pad($matches[3] ?? '', 2, '0');

        return $matches[1] === '-' ? -$cents : $cents;
    }
}
