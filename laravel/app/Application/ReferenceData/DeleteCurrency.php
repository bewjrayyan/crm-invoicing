<?php

namespace App\Application\ReferenceData;

use App\Infrastructure\Legacy\LegacyActivityLogger;
use App\Models\Currency;
use App\Models\Staff;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class DeleteCurrency
{
    private const array REFERENCES = [
        ['table' => 'invoices', 'column' => 'currency'],
        ['table' => 'expenses', 'column' => 'currency'],
        ['table' => 'proposals', 'column' => 'currency'],
        ['table' => 'estimates', 'column' => 'currency'],
        ['table' => 'clients', 'column' => 'default_currency'],
        ['table' => 'creditnotes', 'column' => 'currency'],
        ['table' => 'subscriptions', 'column' => 'currency'],
    ];

    public function __construct(private LegacyActivityLogger $activityLogger) {}

    public function handle(Currency $currency, Staff $staff): MutationResult
    {
        if ($this->isReferenced($currency)) {
            return MutationResult::Referenced;
        }

        if ($currency->isdefault) {
            return MutationResult::DefaultCurrency;
        }

        $currencyId = $currency->getKey();

        DB::connection('legacy')->transaction(function () use ($currency, $currencyId, $staff): void {
            $currency->delete();
            $this->activityLogger->record("Currency Deleted [{$currencyId}]", $staff);
        });

        $rateColumn = 'rate_currency_'.$currencyId;
        $schema = Schema::connection('legacy');

        if ($schema->hasTable('items') && $schema->hasColumn('items', $rateColumn)) {
            $schema->table('items', fn ($table) => $table->dropColumn($rateColumn));
        }

        return MutationResult::Deleted;
    }

    private function isReferenced(Currency $currency): bool
    {
        $connection = DB::connection('legacy');

        foreach (self::REFERENCES as $reference) {
            if (Schema::connection('legacy')->hasTable($reference['table'])
                && $connection->table($reference['table'])
                    ->where($reference['column'], $currency->getKey())
                    ->exists()) {
                return true;
            }
        }

        return false;
    }
}
