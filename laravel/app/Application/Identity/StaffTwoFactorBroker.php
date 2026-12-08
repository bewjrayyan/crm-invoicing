<?php

namespace App\Application\Identity;

use App\Infrastructure\Legacy\CodeIgniterEncrypter;
use App\Models\ActivityLog;
use App\Models\Staff;
use App\Notifications\StaffTwoFactorCodeNotification;
use Illuminate\Support\Facades\DB;
use PragmaRX\Google2FA\Google2FA;
use RuntimeException;

final class StaffTwoFactorBroker
{
    public function __construct(private CodeIgniterEncrypter $encryption) {}

    public function begin(string $email): Staff
    {
        $staff = Staff::query()->where('email', $email)->where('active', true)->firstOrFail();

        if ((int) $staff->two_factor_auth_enabled === 1) {
            $code = bin2hex(random_bytes(4)).$staff->getKey();
            $staff->forceFill([
                'two_factor_auth_code' => $code,
                'two_factor_auth_code_requested' => now(),
            ])->save();
            $staff->notify(new StaffTwoFactorCodeNotification($code));
        }

        return $staff;
    }

    public function verify(int $staffId, string $type, string $code, string $ip): ?Staff
    {
        return DB::connection('legacy')->transaction(function () use ($staffId, $type, $code, $ip): ?Staff {
            $staff = Staff::query()->whereKey($staffId)->where('active', true)->lockForUpdate()->first();
            if (! $staff instanceof Staff || ! $this->validCode($staff, $type, $code)) {
                $this->logFailure($staff, $ip);

                return null;
            }

            if ($type === 'email') {
                $staff->forceFill([
                    'two_factor_auth_code' => null,
                    'two_factor_auth_code_requested' => null,
                ])->save();
            }

            return $staff;
        });
    }

    private function validCode(Staff $staff, string $type, string $code): bool
    {
        if ($type === 'email') {
            return (int) $staff->two_factor_auth_enabled === 1
                && filled($staff->two_factor_auth_code)
                && hash_equals((string) $staff->two_factor_auth_code, $code)
                && $staff->two_factor_auth_code_requested?->gte(now()->subHour());
        }

        try {
            $secret = $this->encryption->decrypt((string) $staff->google_auth_secret);
        } catch (RuntimeException) {
            return false;
        }

        return (int) $staff->two_factor_auth_enabled === 2
            && filled($secret)
            && (new Google2FA)->verifyKey($secret, $code, 0);
    }

    private function logFailure(?Staff $staff, string $ip): void
    {
        $name = $staff instanceof Staff ? trim($staff->firstname.' '.$staff->lastname) : 'Unknown';
        $activity = new ActivityLog;
        $activity->forceFill([
            'description' => "Failed Two factor authentication attempt [Staff Name: {$name}, IP: {$ip}]",
            'date' => now(),
            'staffid' => '0',
        ])->save();
    }
}
