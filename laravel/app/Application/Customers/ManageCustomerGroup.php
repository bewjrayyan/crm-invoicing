<?php

namespace App\Application\Customers;

use App\Application\ReferenceData\MutationResult;
use App\Infrastructure\Legacy\LegacyActivityLogger;
use App\Models\CustomerGroup;
use App\Models\Staff;
use Illuminate\Support\Facades\DB;

final class ManageCustomerGroup
{
    public function __construct(private LegacyActivityLogger $activityLogger) {}

    /** @return array{MutationResult, CustomerGroup} */
    public function handle(string $name, Staff $staff, ?CustomerGroup $group = null): array
    {
        return DB::connection('legacy')->transaction(function () use ($name, $staff, $group): array {
            $isCreating = $group === null;
            $group ??= new CustomerGroup;
            $group->forceFill(['name' => trim($name)]);
            if (! $group->isDirty()) {
                return [MutationResult::Unchanged, $group];
            }
            $group->save();
            $this->activityLogger->record(
                $isCreating
                    ? "New Customer Group Created [ID:{$group->getKey()}, Name:{$group->name}]"
                    : "Customer Group Updated [ID:{$group->getKey()}]",
                $staff,
            );

            return [$isCreating ? MutationResult::Created : MutationResult::Updated, $group];
        });
    }
}
