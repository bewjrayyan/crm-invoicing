<?php

namespace App\Application\Customers;

use App\Infrastructure\Legacy\LegacyActivityLogger;
use App\Models\Customer;
use App\Models\Staff;
use Illuminate\Support\Facades\DB;

final class SaveCustomerProfile
{
    public function __construct(
        private SyncCustomerGroups $groups,
        private LegacyActivityLogger $activity,
    ) {}

    /** @param array<string, mixed> $data */
    public function handle(array $data, Staff $staff, ?Customer $customer = null): Customer
    {
        return DB::connection('legacy')->transaction(function () use ($data, $staff, $customer): Customer {
            $creating = $customer === null;
            $customer ??= new Customer;
            $attributes = collect($data)->only([
                'company', 'vat', 'phonenumber', 'website', 'address', 'city', 'state', 'zip',
            ])->all();
            foreach (['vat', 'phonenumber', 'website', 'address', 'city', 'state', 'zip'] as $field) {
                if (array_key_exists($field, $attributes) && $attributes[$field] === '') {
                    $attributes[$field] = null;
                }
            }

            if ($creating) {
                $attributes['datecreated'] = now();
                $attributes['addedfrom'] = $staff->getKey();
            }

            $customer->forceFill($attributes);
            $changed = $customer->isDirty();
            if ($changed) {
                $customer->save();
            }

            if ($creating && ! $staff->canPerform('view', 'customers')) {
                DB::connection('legacy')->table('customer_admins')->insert([
                    'customer_id' => $customer->getKey(),
                    'staff_id' => $staff->getKey(),
                ]);
            }

            $groupsChanged = $this->groups->handle($customer, array_map('intval', $data['groups_in'] ?? []));
            if ($creating) {
                $this->activity->record('New Client Created [ID: '.$customer->getKey().', From Staff: '.$staff->getKey().']', $staff);
            } elseif ($changed || $groupsChanged) {
                $this->activity->record('Customer Info Updated [ID: '.$customer->getKey().']', $staff);
            }

            return $customer;
        });
    }
}
