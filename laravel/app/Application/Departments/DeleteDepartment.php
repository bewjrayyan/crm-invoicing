<?php

namespace App\Application\Departments;

use App\Application\ReferenceData\MutationResult;
use App\Infrastructure\Legacy\LegacyActivityLogger;
use App\Models\Department;
use App\Models\Staff;
use Illuminate\Support\Facades\DB;

final class DeleteDepartment
{
    public function __construct(private LegacyActivityLogger $activityLogger) {}

    public function handle(Department $department, Staff $staff): MutationResult
    {
        if (DB::connection('legacy')->table('tickets')
            ->where('department', $department->getKey())
            ->exists()) {
            return MutationResult::Referenced;
        }

        $departmentId = $department->getKey();
        DB::connection('legacy')->transaction(function () use ($department, $departmentId, $staff): void {
            $department->delete();
            $this->activityLogger->record("Department Deleted [ID: {$departmentId}]", $staff);
        });

        return MutationResult::Deleted;
    }
}
