<?php

namespace App\Application\Customers;

use App\Infrastructure\Legacy\LegacyActivityLogger;
use App\Models\Customer;
use App\Models\Staff;
use Illuminate\Support\Facades\DB;

final class SaveCustomerAddresses
{
    private const FIELDS = [
        'billing_street', 'billing_city', 'billing_state', 'billing_zip', 'billing_country',
        'shipping_street', 'shipping_city', 'shipping_state', 'shipping_zip', 'shipping_country',
    ];

    public function __construct(private LegacyActivityLogger $activity) {}

    public static function storedStreet(?string $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : nl2br(htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8'), false);
    }

    public static function editableStreet(?string $value): string
    {
        $withBreaks = preg_replace('~<br\s*/?>\r?\n?~i', "\n", (string) $value) ?? (string) $value;

        return html_entity_decode(strip_tags($withBreaks), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    /** @param array<string, mixed> $data */
    public function handle(array $data, Customer $customer, Staff $staff): void
    {
        DB::connection('legacy')->transaction(function () use ($data, $customer, $staff): void {
            $customer = Customer::query()->whereKey($customer->getKey())->lockForUpdate()->firstOrFail();
            $attributes = [];
            foreach (self::FIELDS as $field) {
                $attributes[$field] = match (true) {
                    str_ends_with($field, '_street') => self::storedStreet($data[$field] ?? null),
                    str_ends_with($field, '_country') => (int) ($data[$field] ?? 0),
                    default => ($data[$field] ?? '') === '' ? null : $data[$field],
                };
            }

            $customer->forceFill($attributes);
            $changed = $customer->isDirty();
            if ($changed) {
                $customer->save();
            }

            $propagated = 0;
            if ($data['update_all_other_transactions'] ?? false) {
                $propagated += DB::connection('legacy')->table('invoices')
                    ->where('clientid', $customer->getKey())->where('status', '!=', 2)->update($attributes);
                $propagated += DB::connection('legacy')->table('estimates')
                    ->where('clientid', $customer->getKey())->update($attributes);
            }
            if ($data['update_credit_notes'] ?? false) {
                $propagated += DB::connection('legacy')->table('creditnotes')
                    ->where('clientid', $customer->getKey())->where('status', '!=', 2)->update($attributes);
            }

            if ($changed || $propagated > 0) {
                $this->activity->record('Customer Info Updated [ID: '.$customer->getKey().']', $staff);
            }
        });
    }
}
