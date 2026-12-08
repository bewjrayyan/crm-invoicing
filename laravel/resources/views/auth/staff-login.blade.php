<x-auth-layout eyebrow="Staff administration" title="Sign in to the workspace" adminator>
    <form method="POST" action="{{ route('staff.login.store') }}" class="grid gap-5">
        @csrf

        <div class="grid gap-2">
            <label for="email" class="text-sm font-medium text-slate-200">Work email</label>
            <input id="email" name="email" type="email" value="{{ old('email') }}" required autofocus autocomplete="username"
                class="min-h-12 rounded-xl border border-white/10 bg-white/5 px-4 text-white outline-none transition placeholder:text-slate-600 focus:border-blue-400 focus:ring-4 focus:ring-blue-500/10">
            @error('email')
                <p class="text-sm text-rose-300" role="alert">{{ $message }}</p>
            @enderror
        </div>

        <div class="grid gap-2">
            <label for="password" class="text-sm font-medium text-slate-200">Password</label>
            <input id="password" name="password" type="password" required autocomplete="current-password"
                class="min-h-12 rounded-xl border border-white/10 bg-white/5 px-4 text-white outline-none transition focus:border-blue-400 focus:ring-4 focus:ring-blue-500/10">
            @error('password')
                <p class="text-sm text-rose-300" role="alert">{{ $message }}</p>
            @enderror
        </div>

        <button type="submit" class="min-h-12 rounded-xl bg-blue-600 px-4 font-semibold text-white shadow-lg shadow-blue-600/20 transition hover:bg-blue-500 focus:outline-none focus:ring-4 focus:ring-blue-500/30">
            Continue
        </button>

        <div class="flex items-center justify-between gap-4 text-sm">
            <a href="{{ route('client.login') }}" class="text-slate-400 transition hover:text-white">Customer sign in</a>
            <a href="{{ route('staff.password.request') }}" class="text-blue-400 transition hover:text-blue-300">Forgot password?</a>
        </div>
    </form>
</x-auth-layout>
