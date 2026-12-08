<?php

namespace App\Application\Customers;

use App\Models\Customer;
use Illuminate\Support\Facades\DB;

final class SyncCustomerGroups
{
    /** @param list<int> $groupIds */
    public function handle(Customer $customer, array $groupIds): bool
    {
        $groupIds = array_values(array_unique(array_filter($groupIds, static fn (int $id): bool => $id > 0)));

        return DB::connection('legacy')->transaction(function () use ($customer, $groupIds): bool {
            $current = DB::connection('legacy')->table('customer_groups')
                ->where('customer_id', $customer->getKey())->pluck('groupid')->map(static fn ($id): int => (int) $id)->all();
            $remove = array_diff($current, $groupIds);
            $add = array_diff($groupIds, $current);

            if ($remove !== []) {
                DB::connection('legacy')->table('customer_groups')
                    ->where('customer_id', $customer->getKey())->whereIn('groupid', $remove)->delete();
            }
            foreach ($add as $groupId) {
                DB::connection('legacy')->table('customer_groups')->insert([
                    'customer_id' => $customer->getKey(),
                    'groupid' => $groupId,
                ]);
            }

            return $remove !== [] || $add !== [];
        });
    }
}
