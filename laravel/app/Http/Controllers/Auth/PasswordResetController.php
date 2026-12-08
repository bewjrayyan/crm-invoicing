<?php

namespace App\Http\Controllers\Auth;

use App\Application\Identity\LegacyIdentityGuard;
use App\Application\Identity\PasswordResetBroker;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ForgotPasswordRequest;
use App\Http\Requests\Auth\ResetPasswordRequest;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

final class PasswordResetController extends Controller
{
    public function clientForgot(): View
    {
        return $this->forgotView(LegacyIdentityGuard::Client);
    }

    public function staffForgot(): View
    {
        return $this->forgotView(LegacyIdentityGuard::Staff);
    }

    public function sendClient(ForgotPasswordRequest $request, PasswordResetBroker $broker): RedirectResponse
    {
        return $this->send($request, $broker, LegacyIdentityGuard::Client);
    }

    public function sendStaff(ForgotPasswordRequest $request, PasswordResetBroker $broker): RedirectResponse
    {
        return $this->send($request, $broker, LegacyIdentityGuard::Staff);
    }

    public function clientReset(int $staff, int $userid, string $token, PasswordResetBroker $broker): View|RedirectResponse
    {
        abort_unless($staff === 0, 404);

        return $this->resetView($broker, LegacyIdentityGuard::Client, $userid, $token);
    }

    public function staffReset(int $staff, int $userid, string $token, PasswordResetBroker $broker): View|RedirectResponse
    {
        abort_unless($staff === 1, 404);

        return $this->resetView($broker, LegacyIdentityGuard::Staff, $userid, $token);
    }

    public function setPassword(int $staff, int $userid, string $token, PasswordResetBroker $broker): View|RedirectResponse
    {
        abort_unless(in_array($staff, [0, 1], true), 404);

        return $this->resetView($broker, $staff === 1 ? LegacyIdentityGuard::Staff : LegacyIdentityGuard::Client, $userid, $token, true);
    }

    public function updateSetPassword(ResetPasswordRequest $request, int $staff, int $userid, string $token, PasswordResetBroker $broker): RedirectResponse
    {
        abort_unless(in_array($staff, [0, 1], true), 404);

        return $this->update($request, $broker, $staff === 1 ? LegacyIdentityGuard::Staff : LegacyIdentityGuard::Client, $userid, $token, true);
    }

    public function updateClient(ResetPasswordRequest $request, int $staff, int $userid, string $token, PasswordResetBroker $broker): RedirectResponse
    {
        abort_unless($staff === 0, 404);

        return $this->update($request, $broker, LegacyIdentityGuard::Client, $userid, $token);
    }

    public function updateStaff(ResetPasswordRequest $request, int $staff, int $userid, string $token, PasswordResetBroker $broker): RedirectResponse
    {
        abort_unless($staff === 1, 404);

        return $this->update($request, $broker, LegacyIdentityGuard::Staff, $userid, $token);
    }

    private function forgotView(LegacyIdentityGuard $guard): View
    {
        return view('auth.forgot-password', ['guard' => $guard]);
    }

    private function send(ForgotPasswordRequest $request, PasswordResetBroker $broker, LegacyIdentityGuard $guard): RedirectResponse
    {
        $broker->sendLink($guard, $request->string('email')->toString(), $request->ip());

        return back()->with('status', 'If an active account matches that email, a password reset link has been sent.');
    }

    private function resetView(PasswordResetBroker $broker, LegacyIdentityGuard $guard, int $id, string $token, bool $initialPassword = false): View|RedirectResponse
    {
        if (! $broker->validIdentity($guard, $id, $token, $initialPassword ? 2880 : 60)) {
            return to_route($guard === LegacyIdentityGuard::Staff ? 'staff.login' : 'client.login')
                ->withErrors(['email' => 'This password reset link is invalid or has expired.']);
        }

        return view('auth.reset-password', compact('guard', 'id', 'token', 'initialPassword'));
    }

    private function update(ResetPasswordRequest $request, PasswordResetBroker $broker, LegacyIdentityGuard $guard, int $id, string $token, bool $initialPassword = false): RedirectResponse
    {
        if (! $broker->reset($guard, $id, $token, $request->string('password')->toString(), $request->ip(), $initialPassword)) {
            return to_route($guard === LegacyIdentityGuard::Staff ? 'staff.login' : 'client.login')
                ->withErrors(['email' => 'This password reset link is invalid or has expired.']);
        }

        return to_route($guard === LegacyIdentityGuard::Staff ? 'staff.login' : 'client.login')
            ->with('status', 'Your password has been reset. You can now sign in.');
    }
}
