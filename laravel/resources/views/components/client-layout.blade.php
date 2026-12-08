@props(['title', 'heading', 'description' => null])

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title }} · {{ config('app.name') }}</title>
    @fonts
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="mc-client-page min-h-screen bg-slate-950 font-sans text-slate-100 antialiased">
    <header class="border-b border-slate-800 bg-slate-900">
        <div class="mx-auto flex max-w-6xl flex-wrap items-center justify-between gap-4 px-4 py-4 sm:px-6">
            <a href="{{ auth('client')->check() ? route('client.dashboard') : route('knowledge-base.index') }}" class="inline-flex min-h-11 items-center gap-3 rounded-lg"><span class="grid size-9 place-items-center rounded-lg bg-blue-600 text-xs font-bold">MC</span><span class="font-semibold">MediaCreative Portal</span></a>
            <nav class="flex items-center gap-2 text-sm" aria-label="Customer portal">
                <a href="{{ route('knowledge-base.index') }}" class="inline-flex min-h-11 items-center rounded-lg px-3 {{ request()->routeIs('knowledge-base.*') ? 'bg-blue-600 text-white' : 'text-slate-300 hover:bg-slate-800' }}">Knowledge base</a>
                @auth('client')
                    <a href="{{ route('client.dashboard') }}" class="inline-flex min-h-11 items-center rounded-lg px-3 text-slate-300 hover:bg-slate-800">Dashboard</a>
                    <a href="{{ route('client.invoices.index') }}" class="inline-flex min-h-11 items-center rounded-lg px-3 {{ request()->routeIs('client.invoices.*') ? 'bg-blue-600 text-white' : 'text-slate-300 hover:bg-slate-800' }}">Invoices</a>
                    <a href="{{ route('client.sales.estimates.index') }}" class="inline-flex min-h-11 items-center rounded-lg px-3 {{ request()->routeIs('client.sales.estimates.*') ? 'bg-blue-600 text-white' : 'text-slate-300 hover:bg-slate-800' }}">Estimates</a>
                    <a href="{{ route('client.sales.proposals.index') }}" class="inline-flex min-h-11 items-center rounded-lg px-3 {{ request()->routeIs('client.sales.proposals.*') ? 'bg-blue-600 text-white' : 'text-slate-300 hover:bg-slate-800' }}">Proposals</a>
                    <a href="{{ route('client.contracts.index') }}" class="inline-flex min-h-11 items-center rounded-lg px-3 {{ request()->routeIs('client.contracts.*') ? 'bg-blue-600 text-white' : 'text-slate-300 hover:bg-slate-800' }}">Contracts</a>
                    <a href="{{ route('client.projects.index') }}" class="inline-flex min-h-11 items-center rounded-lg px-3 {{ request()->routeIs('client.projects.*') ? 'bg-blue-600 text-white' : 'text-slate-300 hover:bg-slate-800' }}">Projects</a>
                    <a href="{{ route('client.tickets.index') }}" class="inline-flex min-h-11 items-center rounded-lg px-3 {{ request()->routeIs('client.tickets.*') ? 'bg-blue-600 text-white' : 'text-slate-300 hover:bg-slate-800' }}">Support</a>
                    <a href="{{ route('client.announcements.index') }}" class="inline-flex min-h-11 items-center rounded-lg px-3 {{ request()->routeIs('client.announcements.*') ? 'bg-blue-600 text-white' : 'text-slate-300 hover:bg-slate-800' }}">Announcements</a>
                    <form method="POST" action="{{ route('client.logout') }}">@csrf<button class="min-h-11 rounded-lg px-3 text-slate-300 hover:bg-slate-800">Sign out</button></form>
                @else
                    <a href="{{ route('client.login') }}" class="inline-flex min-h-11 items-center rounded-lg px-3 text-slate-300 hover:bg-slate-800">Sign in</a>
                @endauth
            </nav>
        </div>
    </header>
    <main class="mx-auto grid max-w-6xl gap-6 px-4 py-8 sm:px-6">
        <div><p class="text-xs font-semibold uppercase tracking-[0.16em] text-blue-400">Customer portal</p><h1 class="mt-2 text-2xl font-semibold text-white sm:text-3xl">{{ $heading }}</h1>@if ($description)<p class="mt-2 max-w-3xl text-sm leading-6 text-slate-400">{{ $description }}</p>@endif</div>
        @if (session('status'))<div class="rounded-xl border border-emerald-400/30 bg-emerald-400/10 px-4 py-3 text-sm text-emerald-100" role="status">{{ session('status') }}</div>@endif
        {{ $slot }}
    </main>
</body>
</html>
