<?php

namespace App\Application\ReferenceData;

use App\Infrastructure\Legacy\LegacyActivityLogger;
use App\Models\Staff;
use App\Models\Tax;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class DeleteTax
{
    private const array REFERENCES = [
        ['table' => 'items', 'column' => 'tax'],
        ['table' => 'items', 'column' => 'tax2'],
        ['table' => 'expenses', 'column' => 'tax'],
        ['table' => 'expenses', 'column' => 'tax2'],
        ['table' => 'subscriptions', 'column' => 'tax_id'],
        ['table' => 'subscriptions', 'column' => 'tax_id_2'],
    ];

    public function __construct(private LegacyActivityLogger $activityLogger) {}

    public function handle(Tax $tax, Staff $staff): MutationResult
    {
        if ($this->isReferenced($tax)) {
            return MutationResult::Referenced;
        }

        $taxId = $tax->getKey();

        DB::connection('legacy')->transaction(function () use ($staff, $tax, $taxId): void {
            $tax->delete();
            $this->activityLogger->record("Tax Deleted [ID: {$taxId}]", $staff);
        });

        return MutationResult::Deleted;
    }

    private function isReferenced(Tax $tax): bool
    {
        $connection = DB::connection('legacy');

        foreach (self::REFERENCES as $reference) {
            if (Schema::connection('legacy')->hasTable($reference['table'])
                && $connection->table($reference['table'])
                    ->where($reference['column'], $tax->getKey())
                    ->exists()) {
                return true;
            }
        }

        return false;
    }
}
