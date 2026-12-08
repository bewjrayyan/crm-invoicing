@php
    use App\Application\Identity\LegacyIdentityGuard;

    $staff = $guard === LegacyIdentityGuard::Staff;
    $staffFlag = $staff ? 1 : 0;
@endphp

<x-auth-layout :eyebrow="$staff ? 'Staff administration' : 'Customer portal'" :title="$initialPassword ? 'Set your password' : 'Choose a new password'" :adminator="(bool) $staff">
    <form method="POST" action="{{ route($initialPassword ? 'password.set.update' : ($staff ? 'staff.password.update' : 'client.password.update'), [$staffFlag, $id, $token]) }}" class="grid gap-5">
        @csrf

        <div class="grid gap-2">
            <label for="password" class="text-sm font-medium text-slate-200">New password</label>
            <input id="password" name="password" type="password" required autofocus autocomplete="new-password"
                class="min-h-12 rounded-xl border border-white/10 bg-white/5 px-4 text-white outline-none transition focus:border-blue-400 focus:ring-4 focus:ring-blue-500/10">
            @error('password')
                <p class="text-sm text-rose-300" role="alert">{{ $message }}</p>
            @enderror
        </div>

        <div class="grid gap-2">
            <label for="passwordr" class="text-sm font-medium text-slate-200">Confirm new password</label>
            <input id="passwordr" name="passwordr" type="password" required autocomplete="new-password"
                class="min-h-12 rounded-xl border border-white/10 bg-white/5 px-4 text-white outline-none transition focus:border-blue-400 focus:ring-4 focus:ring-blue-500/10">
            @error('passwordr')
                <p class="text-sm text-rose-300" role="alert">{{ $message }}</p>
            @enderror
        </div>

        <p class="text-xs leading-5 text-slate-500">Use at least 8 characters. This link expires after {{ $initialPassword ? '48 hours' : 'one hour' }}.</p>

        <button type="submit" class="min-h-12 rounded-xl bg-blue-600 px-4 font-semibold text-white shadow-lg shadow-blue-600/20 transition hover:bg-blue-500 focus:outline-none focus:ring-4 focus:ring-blue-500/30">
            {{ $initialPassword ? 'Set password' : 'Reset password' }}
        </button>
    </form>
</x-auth-layout>
