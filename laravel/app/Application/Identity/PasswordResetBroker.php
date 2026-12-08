<?php

namespace App\Application\Identity;

use App\Models\ActivityLog;
use App\Models\Contact;
use App\Models\Staff;
use App\Notifications\LegacyPasswordResetNotification;
use App\Notifications\PasswordChangedNotification;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

final class PasswordResetBroker
{
    public function sendLink(LegacyIdentityGuard $guard, string $email, string $ip): void
    {
        $identity = $this->query($guard)->where('email', $email)->where('active', true)->first();
        if (! $identity instanceof Model || ! $identity instanceof Authenticatable) {
            $this->logActivity('Non Existing User Tried Password Reset', $guard, $email, $ip);

            return;
        }

        $token = Str::random(32);
        $identity->forceFill([
            'new_pass_key' => $token,
            'new_pass_key_requested' => now(),
        ])->save();

        $identity->notify(new LegacyPasswordResetNotification($guard, (int) $identity->getAuthIdentifier(), $token));
        $this->logActivity('Password Reset Email sent', $guard, $email, $ip);
    }

    public function validIdentity(LegacyIdentityGuard $guard, int $id, string $token, int $lifetimeMinutes = 60): Staff|Contact|null
    {
        $identity = $this->query($guard)->whereKey($id)->where('new_pass_key', $token)->first();
        if (! $identity instanceof Staff && ! $identity instanceof Contact) {
            return null;
        }

        $requested = $identity->new_pass_key_requested;

        return $requested !== null && $requested->gte(now()->subMinutes($lifetimeMinutes)) ? $identity : null;
    }

    public function reset(LegacyIdentityGuard $guard, int $id, string $token, string $password, string $ip, bool $initialPassword = false): bool
    {
        $changed = DB::connection('legacy')->transaction(function () use ($guard, $id, $token, $password, $ip, $initialPassword): bool {
            $identity = $this->query($guard)->whereKey($id)->where('new_pass_key', $token)->lockForUpdate()->first();
            if ((! $identity instanceof Staff && ! $identity instanceof Contact)
                || $identity->new_pass_key_requested === null
                || $identity->new_pass_key_requested->lt(now()->subHours($initialPassword ? 48 : 1))) {
                return false;
            }

            $identity->forceFill([
                'password' => Hash::make($password),
                'new_pass_key' => null,
                'new_pass_key_requested' => null,
                'last_password_change' => now(),
            ])->save();

            $activity = new ActivityLog;
            $activity->forceFill([
                'description' => 'User '.($initialPassword ? 'Set' : 'Reseted').' Password [User ID: '.$identity->getAuthIdentifier().', Is Staff Member: '.($guard === LegacyIdentityGuard::Staff ? 'Yes' : 'No').", IP: {$ip}]",
                'date' => now(),
                'staffid' => '0',
            ])->save();

            return true;
        });

        if ($changed && ! $initialPassword) {
            $this->query($guard)->findOrFail($id)->notify(new PasswordChangedNotification);
        }

        return $changed;
    }

    private function logActivity(string $event, LegacyIdentityGuard $guard, string $email, string $ip): void
    {
        $activity = new ActivityLog;
        $activity->forceFill([
            'description' => $event.' [Email: '.$email.', Is Staff Member: '.($guard === LegacyIdentityGuard::Staff ? 'Yes' : 'No').", IP: {$ip}]",
            'date' => now(),
            'staffid' => '0',
        ])->save();
    }

    private function query(LegacyIdentityGuard $guard): mixed
    {
        return $guard === LegacyIdentityGuard::Staff ? Staff::query() : Contact::query();
    }
}
