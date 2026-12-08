@props(['eyebrow', 'title', 'adminator' => false])

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" @if ($adminator) data-theme="light" @endif>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title }} · {{ config('app.name') }}</title>
    @fonts
    @vite([$adminator ? 'resources/css/adminator.css' : 'resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="mc-auth-page min-h-screen bg-slate-950 font-sans text-slate-100 antialiased @if ($adminator) mc-adminator-auth @endif">
    <main class="relative isolate flex min-h-screen items-center justify-center overflow-hidden px-4 py-10 sm:px-6">
        <div class="absolute inset-0 -z-20 bg-[radial-gradient(circle_at_top_left,_rgba(37,99,235,0.28),_transparent_38%),radial-gradient(circle_at_bottom_right,_rgba(14,165,233,0.18),_transparent_34%)]"></div>
        <div class="absolute inset-0 -z-10 bg-[linear-gradient(rgba(148,163,184,0.06)_1px,transparent_1px),linear-gradient(90deg,rgba(148,163,184,0.06)_1px,transparent_1px)] bg-[size:40px_40px]"></div>

        <section class="w-full max-w-md rounded-3xl border border-white/10 bg-slate-900/85 p-6 shadow-2xl shadow-black/35 backdrop-blur sm:p-8" aria-labelledby="auth-heading">
            <a href="{{ route('login') }}" class="inline-flex items-center gap-3 text-white">
                <span class="grid size-10 place-items-center rounded-xl bg-blue-600 text-sm font-bold shadow-lg shadow-blue-600/25">@if ($adminator)<x-admin-logo width="40" height="40" />@else MC @endif</span>
                <span class="text-sm font-semibold tracking-wide">MediaCreative</span>
            </a>

            <div class="mt-8">
                <p class="text-xs font-semibold uppercase tracking-[0.2em] text-blue-400">{{ $eyebrow }}</p>
                <h1 id="auth-heading" class="mt-2 text-3xl font-semibold tracking-tight text-white">{{ $title }}</h1>
                <p class="mt-3 text-sm leading-6 text-slate-400">Secure access using your existing MediaCreative account.</p>
            </div>

            @if (session('status'))
                <div class="mt-6 rounded-xl border border-emerald-400/20 bg-emerald-400/10 px-4 py-3 text-sm text-emerald-200" role="status">
                    {{ session('status') }}
                </div>
            @endif

            <div class="mt-7">
                {{ $slot }}
            </div>
        </section>
    </main>
</body>
</html>
