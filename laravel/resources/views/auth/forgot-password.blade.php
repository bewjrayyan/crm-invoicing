@php
    use App\Application\Identity\LegacyIdentityGuard;

    $staff = $guard === LegacyIdentityGuard::Staff;
@endphp

<x-auth-layout :eyebrow="$staff ? 'Staff administration' : 'Customer portal'" title="Reset your password" :adminator="(bool) $staff">
    <p class="mb-6 text-sm leading-6 text-slate-400">
        Enter your account email and we will send a secure reset link if the account is active.
    </p>

    <form method="POST" action="{{ route($staff ? 'staff.password.email' : 'client.password.email') }}" class="grid gap-5">
        @csrf

        <div class="grid gap-2">
            <label for="email" class="text-sm font-medium text-slate-200">Email address</label>
            <input id="email" name="email" type="email" value="{{ old('email') }}" required autofocus autocomplete="email"
                class="min-h-12 rounded-xl border border-white/10 bg-white/5 px-4 text-white outline-none transition placeholder:text-slate-600 focus:border-blue-400 focus:ring-4 focus:ring-blue-500/10">
            @error('email')
                <p class="text-sm text-rose-300" role="alert">{{ $message }}</p>
            @enderror
        </div>

        <button type="submit" class="min-h-12 rounded-xl bg-blue-600 px-4 font-semibold text-white shadow-lg shadow-blue-600/20 transition hover:bg-blue-500 focus:outline-none focus:ring-4 focus:ring-blue-500/30">
            Send reset link
        </button>

        <a href="{{ route($staff ? 'staff.login' : 'client.login') }}" class="text-center text-sm text-slate-400 transition hover:text-white">
            Back to sign in
        </a>
    </form>
</x-auth-layout>
