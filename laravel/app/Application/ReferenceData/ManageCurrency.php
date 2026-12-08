<?php

namespace App\Application\ReferenceData;

use App\Infrastructure\Legacy\LegacyActivityLogger;
use App\Models\Currency;
use App\Models\Staff;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class ManageCurrency
{
    public function __construct(private LegacyActivityLogger $activityLogger) {}

    /**
     * @param  array{name: string, symbol: string, decimal_separator: string, thousand_separator: string, placement: string}  $attributes
     */
    public function handle(array $attributes, Staff $staff, ?Currency $currency = null): MutationResult
    {
        return DB::connection('legacy')->transaction(function () use ($attributes, $staff, $currency): MutationResult {
            $isCreating = $currency === null;
            $currency ??= new Currency;

            $currency->forceFill([
                'name' => Str::upper(trim($attributes['name'])),
                'symbol' => trim($attributes['symbol']),
                'decimal_separator' => $attributes['decimal_separator'],
                'thousand_separator' => $attributes['thousand_separator'],
                'placement' => $attributes['placement'],
            ]);

            if (! $currency->isDirty()) {
                return MutationResult::Unchanged;
            }

            $currency->save();
            $this->activityLogger->record(
                $isCreating
                    ? "New Currency Added [ID: {$currency->name}]"
                    : "Currency Updated [{$currency->name}]",
                $staff,
            );

            return $isCreating ? MutationResult::Created : MutationResult::Updated;
        });
    }
}
