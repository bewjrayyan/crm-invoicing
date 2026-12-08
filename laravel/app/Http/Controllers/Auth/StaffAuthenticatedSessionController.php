<?php

namespace App\Http\Controllers\Auth;

use App\Application\Announcements\InitializeAnnouncementDismissals;
use App\Application\Identity\AuthenticateLegacyIdentity;
use App\Application\Identity\AuthenticationResult;
use App\Application\Identity\LegacyIdentityGuard;
use App\Application\Identity\RecordLegacyLogin;
use App\Application\Identity\StaffTwoFactorBroker;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LegacyLoginRequest;
use App\Models\Staff;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

final class StaffAuthenticatedSessionController extends Controller
{
    public function create(): View|RedirectResponse
    {
        if (Auth::guard('staff')->check()) {
            return redirect()->route('staff.dashboard');
        }

        return view('auth.staff-login');
    }

    public function store(
        LegacyLoginRequest $request,
        AuthenticateLegacyIdentity $authenticate,
        RecordLegacyLogin $recordLogin,
        StaffTwoFactorBroker $twoFactor,
        InitializeAnnouncementDismissals $initializeAnnouncementDismissals,
    ): RedirectResponse {
        $result = $authenticate->handle(
            LegacyIdentityGuard::Staff,
            $request->string('email')->toString(),
            $request->string('password')->toString(),
        );

        if ($result === AuthenticationResult::RequiresLegacyTwoFactor) {
            if (! $this->legacyWritesEnabled()) {
                return back()->withErrors(['email' => __('Two-factor authentication is unavailable while legacy writes are disabled.')]);
            }

            $staff = $twoFactor->begin($request->string('email')->toString());
            $type = (int) $staff->two_factor_auth_enabled === 2 ? 'app' : 'email';

            $request->session()->regenerate();
            $request->session()->put([
                '_two_factor_auth_established' => true,
                '_two_factor_auth_staff_email' => $staff->email,
                'tfa_staffid' => $staff->getKey(),
                'tfa_type' => $type,
            ]);

            return to_route('staff.two-factor.create', ['type' => $type])
                ->with('status', $type === 'app'
                    ? 'Enter the code from your authenticator app.'
                    : 'A verification code was sent to your work email.');
        }

        if ($result === AuthenticationResult::Authenticated) {
            $staff = Auth::guard('staff')->user();

            if (! $staff instanceof Staff) {
                Auth::guard('staff')->logout();

                return back()->withErrors(['email' => __('Unable to establish the staff session.')]);
            }

            $request->session()->regenerate();
            $request->session()->put([
                'staff_logged_in' => true,
                'staff_user_id' => $staff->getKey(),
            ]);

            if ($this->legacyWritesEnabled()) {
                $recordLogin->handle($staff, $request->ip());
                $initializeAnnouncementDismissals->handle((int) $staff->getKey(), true);
            }

            return redirect()->intended(route('staff.dashboard'));
        }

        return back()
            ->withInput($request->safe()->only(['email']))
            ->withErrors(['email' => $this->errorMessage($result)]);
    }

    private function legacyWritesEnabled(): bool
    {
        return (bool) config('legacy.database.writes_enabled') && ! config('legacy.database.read_only');
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('staff')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('staff.login');
    }

    private function errorMessage(AuthenticationResult $result): string
    {
        return match ($result) {
            AuthenticationResult::Inactive => __('This staff account is inactive.'),
            AuthenticationResult::Unavailable => __('Authentication is temporarily unavailable.'),
            default => __('Invalid email address or password.'),
        };
    }
}
