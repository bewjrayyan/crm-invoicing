<x-auth-layout eyebrow="Staff administration" title="Authentication code" adminator>
    <p class="mb-6 text-sm leading-6 text-slate-400">
        {{ $type === 'app' ? 'Enter the current code from your authenticator app.' : 'Enter the verification code sent to your work email.' }}
    </p>

    <form method="POST" action="{{ route('staff.two-factor.store', ['type' => $type]) }}" class="grid gap-5">
        @csrf

        <div class="grid gap-2">
            <label for="code" class="text-sm font-medium text-slate-200">Authentication code</label>
            <input id="code" name="code" type="text" required autofocus autocomplete="one-time-code" inputmode="numeric"
                class="min-h-12 rounded-xl border border-white/10 bg-white/5 px-4 text-center font-mono text-lg tracking-widest text-white outline-none transition focus:border-blue-400 focus:ring-4 focus:ring-blue-500/10">
            @error('code')
                <p class="text-sm text-rose-300" role="alert">{{ $message }}</p>
            @enderror
        </div>

        <button type="submit" class="min-h-12 rounded-xl bg-blue-600 px-4 font-semibold text-white shadow-lg shadow-blue-600/20 transition hover:bg-blue-500 focus:outline-none focus:ring-4 focus:ring-blue-500/30">
            Verify and sign in
        </button>

        <a href="{{ route('staff.login') }}" class="text-center text-sm text-slate-400 transition hover:text-white">Cancel sign in</a>
    </form>
</x-auth-layout>
