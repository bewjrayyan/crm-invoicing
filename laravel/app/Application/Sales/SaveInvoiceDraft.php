<?php

namespace App\Application\Sales;

use App\Models\Invoice;
use App\Models\Staff;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class SaveInvoiceDraft
{
    /** @param array<string, mixed> $data */
    public function save(array $data, Staff $staff, ?Invoice $invoice = null): int
    {
        return DB::connection('legacy')->transaction(function () use ($data, $staff, $invoice): int {
            $database = DB::connection('legacy');
            $existing = $invoice === null ? null : $database->table('invoices')
                ->where('id', $invoice->getKey())->lockForUpdate()->first();
            if ($invoice !== null) {
                abort_unless($existing !== null, 404);
                abort_unless((int) $existing->status === 6, 409, 'Only draft invoices can be edited.');
                abort_unless((int) $existing->addedfrom === (int) $staff->getKey() || $staff->isAdministrator(), 403);
                $itemIds = $database->table('itemable')->where('rel_type', 'invoice')
                    ->where('rel_id', $invoice->getKey())->pluck('id');
                abort_if($database->table('related_items')->whereIn('item_id', $itemIds)->exists(), 409,
                    'Drafts linked to tasks or expenses must be edited in legacy Perfex.');
                abort_if($database->table('invoicepaymentrecords')->where('invoiceid', $invoice->getKey())->exists()
                    || $database->table('credits')->where('invoice_id', $invoice->getKey())->exists(), 409,
                    'Drafts with financial allocations cannot be edited.');
            }

            $customer = $database->table('clients')->where('userid', $data['clientid'])->first();
            abort_unless($customer !== null && (int) $customer->active === 1, 422);
            abort_unless($database->table('currencies')->where('id', $data['currency'])->exists(), 422);
            $address = $existing !== null && (int) $existing->clientid === (int) $customer->userid ? $existing : $customer;
            $isIssue = $data['intent'] === 'issue';
            $options = $database->table('options')->whereIn('name', [
                'invoice_prefix', 'invoice_number_format', 'number_padding_prefixes',
            ])->pluck('value', 'name');
            $number = $isIssue ? (int) $database->table('options')->where('name', 'next_invoice_number')
                ->lockForUpdate()->value('value') : 1000000000;
            if ($isIssue && $number < 1) {
                throw ValidationException::withMessages(['intent' => 'The next invoice number is not configured.']);
            }

            $items = array_values(array_filter($data['items'], fn (array $item): bool => trim((string) ($item['description'] ?? '')) !== ''));
            if ($items === []) {
                throw ValidationException::withMessages(['items' => 'Add at least one invoice item.']);
            }
            $taxIds = collect($items)->flatMap(fn (array $item): array => $item['tax_ids'] ?? [])->unique()->all();
            $taxes = $database->table('taxes')->whereIn('id', $taxIds)->get(['id', 'name', 'taxrate'])->keyBy('id');
            if ($taxes->count() !== count($taxIds)) {
                throw ValidationException::withMessages(['items' => 'One or more selected taxes no longer exist.']);
            }

            $subtotal = 0.0;
            $taxTotals = [];
            foreach ($items as $item) {
                $amount = round((float) $item['qty'] * (float) $item['rate'], 2);
                $subtotal += $amount;
                foreach (array_unique($item['tax_ids'] ?? []) as $taxId) {
                    $tax = $taxes->get($taxId);
                    $key = $tax->name.'|'.$tax->taxrate;
                    $taxTotals[$key] = ($taxTotals[$key] ?? 0) + $amount * (float) $tax->taxrate / 100;
                }
            }
            $subtotal = round($subtotal, 2);
            if ($subtotal > 999999999.99) {
                throw ValidationException::withMessages(['items' => 'Invoice subtotal exceeds the supported amount.']);
            }
            $discountPercent = (float) ($data['discount_percent'] ?? 0);
            $fixedDiscount = (float) ($data['discount_total'] ?? 0);
            if ($discountPercent > 0 && $fixedDiscount > 0) {
                throw ValidationException::withMessages(['discount_total' => 'Use a percentage or a fixed discount, not both.']);
            }
            $taxBeforeDiscount = array_sum($taxTotals);
            $discountBase = $data['discount_type'] === 'before_tax' ? $subtotal : $subtotal + $taxBeforeDiscount;
            $discount = $discountPercent > 0 ? $discountBase * $discountPercent / 100 : $fixedDiscount;
            if ($discount > $discountBase) {
                throw ValidationException::withMessages(['discount_total' => 'Discount exceeds the invoice amount.']);
            }
            $discount = round($discount, 2);
            $taxScale = $data['discount_type'] === 'before_tax' && $subtotal > 0 ? 1 - $discount / $subtotal : 1;
            $totalTax = round(array_sum(array_map(fn (float $tax): float => $tax * $taxScale, $taxTotals)), 2);
            if ($totalTax > 999999999.99) {
                throw ValidationException::withMessages(['items' => 'Invoice tax exceeds the supported amount.']);
            }
            $total = round($subtotal + $totalTax - $discount + (float) ($data['adjustment'] ?? 0), 2);
            if ($total < 0 || $total > 999999999.99) {
                throw ValidationException::withMessages(['adjustment' => 'Invoice total must be between zero and 999,999,999.99.']);
            }

            $prefix = $existing?->prefix ?? (string) ($options['invoice_prefix'] ?? 'INV-');
            $format = (int) ($existing?->number_format ?? $options['invoice_number_format'] ?? 1);
            $date = $data['date'];
            $formatted = $isIssue
                ? $this->formattedNumber($prefix, $format, $number, $date, (int) ($options['number_padding_prefixes'] ?? 4))
                : $prefix.'DRAFT';
            $values = [
                'clientid' => $customer->userid,
                'currency' => $data['currency'],
                'number' => $number,
                'prefix' => $prefix,
                'number_format' => $format,
                'formatted_number' => $formatted,
                'date' => $date,
                'duedate' => $data['duedate'] ?? null,
                'subtotal' => number_format($subtotal, 2, '.', ''),
                'total_tax' => number_format($totalTax, 2, '.', ''),
                'total' => number_format($total, 2, '.', ''),
                'adjustment' => number_format((float) ($data['adjustment'] ?? 0), 2, '.', ''),
                'discount_percent' => number_format($discountPercent, 2, '.', ''),
                'discount_total' => number_format($fixedDiscount, 2, '.', ''),
                'discount_type' => $data['discount_type'],
                'clientnote' => $data['clientnote'] ?? null,
                'adminnote' => $data['adminnote'] ?? null,
                'terms' => $data['terms'] ?? null,
                'allowed_payment_modes' => serialize(array_map('strval', $data['payment_modes'] ?? [])),
                'sale_agent' => (int) ($data['sale_agent'] ?? 0),
                'billing_street' => $address === $existing ? $address->billing_street : nl2br(trim((string) ($customer->billing_street ?: $customer->address))),
                'billing_city' => $address->billing_city ?: ($address === $customer ? $customer->city : null),
                'billing_state' => $address->billing_state ?: ($address === $customer ? $customer->state : null),
                'billing_zip' => $address->billing_zip ?: ($address === $customer ? $customer->zip : null),
                'billing_country' => $address->billing_country ?: ($address === $customer ? $customer->country : null),
                'shipping_street' => $address === $existing ? $address->shipping_street : nl2br(trim((string) $customer->shipping_street)),
                'shipping_city' => $address->shipping_city,
                'shipping_state' => $address->shipping_state,
                'shipping_zip' => $address->shipping_zip,
                'shipping_country' => $address->shipping_country,
                'include_shipping' => (int) ($data['include_shipping'] ?? 0),
                'show_shipping_on_invoice' => (int) ($data['include_shipping'] ?? 0),
                'show_quantity_as' => 1,
                'status' => $isIssue ? (($data['duedate'] ?? null) && $data['duedate'] < now()->toDateString() ? 4 : 1) : 6,
            ];
            if ($existing === null) {
                $values += [
                    'datecreated' => now()->toDateTimeString(),
                    'addedfrom' => $staff->getKey(),
                    'hash' => bin2hex(random_bytes(16)),
                ];
                $invoiceId = $database->table('invoices')->insertGetId($values);
            } else {
                $invoiceId = (int) $existing->id;
                $database->table('invoices')->where('id', $invoiceId)->update($values);
                $database->table('item_tax')->where('rel_type', 'invoice')->where('rel_id', $invoiceId)
                    ->whereIn('itemid', $itemIds)->delete();
                $database->table('itemable')->where('rel_type', 'invoice')->where('rel_id', $invoiceId)->delete();
            }
            foreach ($items as $position => $item) {
                $itemId = $database->table('itemable')->insertGetId([
                    'rel_id' => $invoiceId,
                    'rel_type' => 'invoice',
                    'description' => trim($item['description']),
                    'long_description' => nl2br(trim((string) ($item['long_description'] ?? ''))),
                    'qty' => $item['qty'],
                    'rate' => $item['rate'],
                    'unit' => $item['unit'] ?? null,
                    'item_order' => $position + 1,
                    'is_optional' => 0,
                    'is_selected' => 1,
                ]);
                foreach (array_unique($item['tax_ids'] ?? []) as $taxId) {
                    $tax = $taxes->get($taxId);
                    $database->table('item_tax')->insert([
                        'itemid' => $itemId, 'rel_id' => $invoiceId, 'rel_type' => 'invoice',
                        'taxname' => $tax->name, 'taxrate' => $tax->taxrate,
                    ]);
                }
            }
            if ($isIssue) {
                $database->table('options')->where('name', 'next_invoice_number')->update(['value' => (string) ($number + 1)]);
            }
            $database->table('sales_activity')->insert([
                'rel_type' => 'invoice', 'rel_id' => $invoiceId,
                'description' => $existing === null ? 'invoice_activity_created' : 'invoice_activity_updated',
                'staffid' => (string) $staff->getKey(),
                'full_name' => trim($staff->firstname.' '.$staff->lastname),
                'date' => now()->toDateTimeString(),
            ]);

            return $invoiceId;
        }, 3);
    }

    private function formattedNumber(string $prefix, int $format, int $number, string $date, int $padding): string
    {
        $padded = str_pad((string) $number, max(1, min($padding, 20)), '0', STR_PAD_LEFT);
        $year = substr($date, 0, 4);

        return match ($format) {
            2 => $prefix.$year.'/'.$padded,
            3 => $prefix.$padded.'-'.substr($year, 2),
            4 => $prefix.$padded.'/'.substr($date, 5, 2).'/'.$year,
            default => $prefix.$padded,
        };
    }
}
