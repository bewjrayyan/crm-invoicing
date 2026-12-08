<?php

namespace App\Application\ReferenceData;

use App\Infrastructure\Legacy\LegacyActivityLogger;
use App\Models\LegacyOption;
use App\Models\Staff;
use App\Models\Tax;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class ManageTax
{
    public function __construct(private LegacyActivityLogger $activityLogger) {}

    /**
     * @param  array{name: string, taxrate: int|float|string}  $attributes
     */
    public function handle(array $attributes, Staff $staff, ?Tax $tax = null): MutationResult
    {
        if ($tax !== null && $this->isUsedByExpenses($tax)) {
            return MutationResult::ExpenseReferenced;
        }

        return DB::connection('legacy')->transaction(function () use ($attributes, $staff, $tax): MutationResult {
            $isCreating = $tax === null;
            $tax ??= new Tax;
            $originalName = $tax->name;
            $originalRate = $tax->taxrate;

            $tax->forceFill([
                'name' => trim($attributes['name']),
                'taxrate' => trim((string) $attributes['taxrate']),
            ]);

            if (! $tax->isDirty()) {
                return MutationResult::Unchanged;
            }

            $tax->save();

            if (! $isCreating) {
                $this->replaceDefaultTaxReference(
                    (string) $originalName,
                    (string) $originalRate,
                    $tax,
                );
            }

            $this->activityLogger->record(
                $isCreating
                    ? "New Tax Added [ID: {$tax->getKey()}, {$tax->name}]"
                    : "Tax Updated [ID: {$tax->getKey()}, {$tax->name}]",
                $staff,
            );

            return $isCreating ? MutationResult::Created : MutationResult::Updated;
        });
    }

    private function isUsedByExpenses(Tax $tax): bool
    {
        if (! Schema::connection('legacy')->hasTable('expenses')) {
            return false;
        }

        return DB::connection('legacy')->table('expenses')
            ->where('tax', $tax->getKey())
            ->orWhere('tax2', $tax->getKey())
            ->exists();
    }

    private function replaceDefaultTaxReference(string $oldName, string $oldRate, Tax $tax): void
    {
        if (! Schema::connection('legacy')->hasTable('options')) {
            return;
        }

        $option = LegacyOption::query()->where('name', 'default_tax')->lockForUpdate()->first();

        if ($option === null) {
            return;
        }

        $defaultTaxes = @unserialize($option->value, ['allowed_classes' => false]);

        if (! is_array($defaultTaxes)) {
            return;
        }

        $oldValue = $oldName.'|'.$oldRate;
        $newValue = $tax->name.'|'.$tax->taxrate;
        $updatedTaxes = array_map(
            static fn (mixed $value): mixed => is_string($value)
                ? str_ireplace($oldValue, $newValue, $value)
                : $value,
            $defaultTaxes,
        );

        if ($updatedTaxes !== $defaultTaxes) {
            $option->forceFill(['value' => serialize($updatedTaxes)])->save();
        }
    }
}
