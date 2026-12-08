<?php

namespace App\Application\ReferenceData;

use App\Models\Currency;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class SetBaseCurrency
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

    public function handle(Currency $currency): MutationResult
    {
        return DB::connection('legacy')->transaction(function () use ($currency): MutationResult {
            $currentBase = Currency::query()->where('isdefault', true)->lockForUpdate()->first();
            $target = Currency::query()->lockForUpdate()->findOrFail($currency->getKey());

            if ($target->isdefault) {
                return MutationResult::Unchanged;
            }

            if ($currentBase !== null && $this->isReferenced($currentBase)) {
                return MutationResult::TransactionsExist;
            }

            Currency::query()->whereKeyNot($target->getKey())->update(['isdefault' => false]);
            $target->forceFill(['isdefault' => true])->save();

            return MutationResult::Updated;
        });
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
