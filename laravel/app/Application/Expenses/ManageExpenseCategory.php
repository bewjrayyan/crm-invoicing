<?php

namespace App\Application\Expenses;

use App\Application\ReferenceData\MutationResult;
use App\Infrastructure\Legacy\LegacyActivityLogger;
use App\Infrastructure\Legacy\LegacyTextFormatter;
use App\Models\ExpenseCategory;
use App\Models\Staff;
use Illuminate\Support\Facades\DB;

final class ManageExpenseCategory
{
    public function __construct(
        private LegacyActivityLogger $activityLogger,
        private LegacyTextFormatter $textFormatter,
    ) {}

    /**
     * @param  array<string, mixed>  $attributes
     * @return array{MutationResult, ExpenseCategory}
     */
    public function handle(array $attributes, Staff $staff, ?ExpenseCategory $category = null): array
    {
        return DB::connection('legacy')->transaction(function () use ($attributes, $category, $staff): array {
            $isCreating = $category === null;
            $category ??= new ExpenseCategory;
            $description = trim((string) ($attributes['description'] ?? ''));
            $category->forceFill([
                'name' => trim((string) $attributes['name']),
                'description' => $description === '' ? null : $this->textFormatter->lineBreaksPreservingHtml($description),
            ]);

            if (! $category->isDirty()) {
                return [MutationResult::Unchanged, $category];
            }

            $category->save();
            $this->activityLogger->record(
                $isCreating
                    ? "New Expense Category Added [ID: {$category->getKey()}]"
                    : "Expense Category Updated [ID: {$category->getKey()}]",
                $staff,
            );

            return [$isCreating ? MutationResult::Created : MutationResult::Updated, $category];
        });
    }
}
