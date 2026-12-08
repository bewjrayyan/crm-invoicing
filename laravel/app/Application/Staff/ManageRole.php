<?php

namespace App\Application\Staff;

use App\Application\ReferenceData\MutationResult;
use App\Infrastructure\Legacy\LegacyActivityLogger;
use App\Models\Role;
use App\Models\Staff;
use App\Support\StaffCapabilityRegistry;
use Illuminate\Support\Facades\DB;

final class ManageRole
{
    public function __construct(
        private LegacyActivityLogger $activityLogger,
        private StaffCapabilityRegistry $capabilities,
        private SyncStaffPermissions $syncStaffPermissions,
    ) {}

    /**
     * @param  array<string, mixed>  $submittedPermissions
     * @return array{MutationResult, Role}
     */
    public function handle(
        string $name,
        array $submittedPermissions,
        Staff $actor,
        ?Role $role = null,
        bool $updateStaffPermissions = false,
    ): array {
        return DB::connection('legacy')->transaction(function () use ($name, $submittedPermissions, $actor, $role, $updateStaffPermissions): array {
            $creating = $role === null;
            $role ??= new Role;
            $role->forceFill([
                'name' => trim($name),
                'permissions' => $this->capabilities->normalize($submittedPermissions),
            ]);
            $roleChanged = $role->isDirty();
            if ($roleChanged) {
                $role->save();
            }

            $staffUpdated = false;
            if (! $creating && $updateStaffPermissions) {
                $role->staff()->each(function (Staff $member) use ($role, &$staffUpdated): void {
                    $this->syncStaffPermissions->handle($member, $role->permissions);
                    $staffUpdated = true;
                });
            }

            if ($creating) {
                $this->activityLogger->record("New Role Added [ID: {$role->getKey()}.{$role->name}]", $actor);

                return [MutationResult::Created, $role];
            }

            if ($roleChanged || $staffUpdated) {
                $this->activityLogger->record("Role Updated [ID: {$role->getKey()}, Name: {$role->name}]", $actor);

                return [MutationResult::Updated, $role];
            }

            return [MutationResult::Unchanged, $role];
        });
    }
}
