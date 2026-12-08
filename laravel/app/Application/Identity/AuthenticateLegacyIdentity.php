<?php

namespace App\Application\Identity;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Auth\StatefulGuard;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use RuntimeException;

final class AuthenticateLegacyIdentity
{
    public function __construct(private LegacyPasswordVerifier $passwords) {}

    public function handle(
        LegacyIdentityGuard $guard,
        string $email,
        string $password,
    ): AuthenticationResult {
        $auth = Auth::guard($guard->value);

        if (! $auth instanceof StatefulGuard) {
            throw new RuntimeException("The {$guard->value} guard must be stateful.");
        }

        try {
            $user = $auth->getProvider()->retrieveByCredentials(['email' => $email]);
        } catch (QueryException $exception) {
            Log::error('Legacy authentication database is unavailable.', [
                'guard' => $guard->value,
                'exception' => $exception,
            ]);

            return AuthenticationResult::Unavailable;
        }

        if (! $user instanceof Authenticatable
            || ! $user instanceof Model
            || blank($user->getAuthPassword())
            || ! $this->passwords->check($password, $user->getAuthPassword())) {
            return AuthenticationResult::InvalidCredentials;
        }

        if (! (bool) $user->getAttribute('active')) {
            return AuthenticationResult::Inactive;
        }

        if ($guard === LegacyIdentityGuard::Staff
            && (bool) $user->getAttribute('two_factor_auth_enabled')) {
            return AuthenticationResult::RequiresLegacyTwoFactor;
        }

        $auth->login($user, remember: false);

        return AuthenticationResult::Authenticated;
    }
}
