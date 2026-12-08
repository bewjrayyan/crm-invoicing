<?php

namespace App\Application\Customers;

use App\Application\ReferenceData\MutationResult;
use App\Events\CustomerGroupDeleted;
use App\Infrastructure\Legacy\LegacyActivityLogger;
use App\Models\CustomerGroup;
use App\Models\Staff;
use Illuminate\Support\Facades\DB;

final class DeleteCustomerGroup
{
    public function __construct(private LegacyActivityLogger $activityLogger) {}

    public function handle(CustomerGroup $group, Staff $staff): MutationResult
    {
        $id = (int) $group->getKey();
        DB::connection('legacy')->transaction(function () use ($group, $staff, $id): void {
            $group->delete();
            DB::connection('legacy')->table('customer_groups')->where('groupid', $id)->delete();
            $this->activityLogger->record("Customer Group Deleted [ID:{$id}]", $staff);
        });
        CustomerGroupDeleted::dispatch($id);

        return MutationResult::Deleted;
    }
}
