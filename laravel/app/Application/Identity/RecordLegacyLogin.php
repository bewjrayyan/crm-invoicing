<?php

namespace App\Application\Identity;

use App\Models\ActivityLog;
use App\Models\Contact;
use App\Models\Staff;
use Illuminate\Support\Facades\DB;

final class RecordLegacyLogin
{
    public function handle(Staff|Contact $identity, string $ip): void
    {
        DB::connection('legacy')->transaction(function () use ($identity, $ip): void {
            $identity->forceFill([
                'last_ip' => $ip,
                'last_login' => now(),
            ])->save();

            $activity = new ActivityLog;
            $activity->forceFill([
                'description' => 'User Successfully Logged In [User Id: '.$identity->getAuthIdentifier().', Is Staff Member: '.($identity instanceof Staff ? 'Yes' : 'No').", IP: {$ip}]",
                'date' => now(),
                'staffid' => '0',
            ])->save();
        });
    }
}
