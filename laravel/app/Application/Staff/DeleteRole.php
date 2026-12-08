<?php

namespace App\Application\Staff;

use App\Application\ReferenceData\MutationResult;
use App\Infrastructure\Legacy\LegacyActivityLogger;
use App\Models\Role;
use App\Models\Staff;
use Illuminate\Support\Facades\DB;

final class DeleteRole
{
    public function __construct(private LegacyActivityLogger $activityLogger) {}

    public function handle(Role $role, Staff $actor): MutationResult
    {
        if ($role->staff()->exists()) {
            return MutationResult::Referenced;
        }

        return DB::connection('legacy')->transaction(function () use ($role, $actor): MutationResult {
            $id = $role->getKey();
            $role->delete();
            $this->activityLogger->record("Role Deleted [ID: {$id}", $actor);

            return MutationResult::Deleted;
        });
    }
}
