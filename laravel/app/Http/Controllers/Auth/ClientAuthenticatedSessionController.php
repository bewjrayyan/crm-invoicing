<?php

namespace App\Http\Controllers\Auth;

use App\Application\Announcements\InitializeAnnouncementDismissals;
use App\Application\Identity\AuthenticateLegacyIdentity;
use App\Application\Identity\AuthenticationResult;
use App\Application\Identity\LegacyIdentityGuard;
use App\Application\Identity\RecordLegacyLogin;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LegacyLoginRequest;
use App\Models\Contact;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

final class ClientAuthenticatedSessionController extends Controller
{
    public function create(): View|RedirectResponse
    {
        if (Auth::guard('client')->check()) {
            return redirect()->route('client.dashboard');
        }

        return view('auth.client-login');
    }

    public function store(
        LegacyLoginRequest $request,
        AuthenticateLegacyIdentity $authenticate,
        RecordLegacyLogin $recordLogin,
        InitializeAnnouncementDismissals $initializeAnnouncementDismissals,
    ): RedirectResponse {
        $result = $authenticate->handle(
            LegacyIdentityGuard::Client,
            $request->string('email')->toString(),
            $request->string('password')->toString(),
        );

        if ($result === AuthenticationResult::Authenticated) {
            $contact = Auth::guard('client')->user();

            if (! $contact instanceof Contact) {
                Auth::guard('client')->logout();

                return back()->withErrors(['email' => __('Unable to establish the client session.')]);
            }

            $request->session()->regenerate();
            $request->session()->put([
                'client_logged_in' => true,
                'client_user_id' => $contact->userid,
                'contact_user_id' => $contact->getKey(),
            ]);

            if ($this->legacyWritesEnabled()) {
                $recordLogin->handle($contact, $request->ip());
                $initializeAnnouncementDismissals->handle((int) $contact->getKey(), false);
            }

            return redirect()->intended(route('client.dashboard'));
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
        Auth::guard('client')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('client.login');
    }

    private function errorMessage(AuthenticationResult $result): string
    {
        return match ($result) {
            AuthenticationResult::Inactive => __('This account is inactive.'),
            AuthenticationResult::Unavailable => __('Authentication is temporarily unavailable.'),
            default => __('Invalid email address or password.'),
        };
    }
}
