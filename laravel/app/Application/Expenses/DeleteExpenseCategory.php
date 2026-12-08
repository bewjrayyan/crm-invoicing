<?php

namespace App\Application\Expenses;

use App\Application\ReferenceData\MutationResult;
use App\Infrastructure\Legacy\LegacyActivityLogger;
use App\Models\ExpenseCategory;
use App\Models\Staff;
use Illuminate\Support\Facades\DB;

final class DeleteExpenseCategory
{
    public function __construct(private LegacyActivityLogger $activityLogger) {}

    public function handle(ExpenseCategory $category, Staff $staff): MutationResult
    {
        if (DB::connection('legacy')->table('expenses')->where('category', $category->getKey())->exists()) {
            return MutationResult::Referenced;
        }

        $id = $category->getKey();
        DB::connection('legacy')->transaction(function () use ($category, $staff, $id): void {
            $category->delete();
            $this->activityLogger->record("Expense Category Deleted [{$id}]", $staff);
        });

        return MutationResult::Deleted;
    }
}
