<?php

namespace App\Application\Staff;

use App\Models\Staff;
use Illuminate\Support\Facades\DB;

final class SyncStaffPermissions
{
    /** @param array<string, array<int, string>> $permissions */
    public function handle(Staff $staff, array $permissions): void
    {
        DB::connection('legacy')->table('staff_permissions')->where('staff_id', $staff->getKey())->delete();

        $rows = [];
        foreach ($permissions as $feature => $capabilities) {
            if ($feature === 'leads' && $staff->is_not_staff) {
                continue;
            }
            foreach ($capabilities as $capability) {
                $rows[] = ['staff_id' => $staff->getKey(), 'feature' => $feature, 'capability' => $capability];
            }
        }

        if ($rows !== []) {
            DB::connection('legacy')->table('staff_permissions')->insert($rows);
        }
    }
}
