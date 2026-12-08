<?php

namespace App\Http\Controllers\Auth;

use App\Application\Announcements\InitializeAnnouncementDismissals;
use App\Application\Identity\RecordLegacyLogin;
use App\Application\Identity\StaffTwoFactorBroker;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\TwoFactorChallengeRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

final class StaffTwoFactorController extends Controller
{
    public function create(Request $request, string $type = 'email'): View
    {
        $this->ensurePendingChallenge($request, $type);

        return view('auth.two-factor-challenge', compact('type'));
    }

    public function store(
        TwoFactorChallengeRequest $request,
        StaffTwoFactorBroker $broker,
        RecordLegacyLogin $recordLogin,
        InitializeAnnouncementDismissals $initializeAnnouncementDismissals,
        string $type = 'email',
    ): RedirectResponse {
        $this->ensurePendingChallenge($request, $type);

        $staff = $broker->verify(
            (int) $request->session()->get('tfa_staffid'),
            $type,
            $request->string('code')->toString(),
            $request->ip(),
        );

        if ($staff === null) {
            return back()->withErrors(['code' => 'Authentication code is invalid or expired.']);
        }

        Auth::guard('staff')->login($staff, remember: false);
        $request->session()->regenerate();
        $request->session()->forget(['_two_factor_auth_established', '_two_factor_auth_staff_email', 'tfa_staffid', 'tfa_type']);
        $request->session()->put([
            'staff_logged_in' => true,
            'staff_user_id' => $staff->getKey(),
        ]);

        if (config('legacy.database.writes_enabled') && ! config('legacy.database.read_only')) {
            $recordLogin->handle($staff, $request->ip());
            $initializeAnnouncementDismissals->handle((int) $staff->getKey(), true);
        }

        return redirect()->intended(route('staff.dashboard'));
    }

    private function ensurePendingChallenge(Request $request, string $type): void
    {
        abort_unless(
            in_array($type, ['email', 'app'], true)
                && $request->session()->get('_two_factor_auth_established') === true
                && $request->session()->has('tfa_staffid')
                && $request->session()->get('tfa_type') === $type,
            404,
        );
    }
}
