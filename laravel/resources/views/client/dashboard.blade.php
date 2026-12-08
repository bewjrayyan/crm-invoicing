<x-auth-layout eyebrow="Customer portal" :title="'Welcome, '.$contact->firstname">
    <div class="grid gap-5">
        <p class="text-sm leading-6 text-slate-300">Your customer account is active in Laravel. Sales documents, contracts, projects, support tickets and announcements are available here; other customer modules are still being migrated.</p>
        @if ($announcements->isNotEmpty())
            <div class="grid gap-3 rounded-xl border border-blue-400/20 bg-blue-400/10 p-4">
                <h2 class="font-semibold text-blue-100">Announcements</h2>
                @foreach ($announcements as $announcement)<a href="{{ route('client.announcements.show', $announcement) }}" class="rounded-lg bg-slate-950/40 px-3 py-2 text-sm text-white">{{ $announcement->name }}</a>@endforeach
            </div>
        @endif
        <a href="{{ route('client.announcements.index') }}" class="flex min-h-12 items-center justify-center rounded-xl border border-white/10 bg-white/5 px-4 font-semibold text-slate-200 transition hover:bg-white/10">View announcements</a>
        <a href="{{ route('client.invoices.index') }}" class="flex min-h-12 items-center justify-center rounded-xl border border-white/10 bg-white/5 px-4 font-semibold text-slate-200 transition hover:bg-white/10">View invoices</a>
        <a href="{{ route('client.sales.estimates.index') }}" class="flex min-h-12 items-center justify-center rounded-xl border border-white/10 bg-white/5 px-4 font-semibold text-slate-200 transition hover:bg-white/10">View estimates</a>
        <a href="{{ route('client.sales.proposals.index') }}" class="flex min-h-12 items-center justify-center rounded-xl border border-white/10 bg-white/5 px-4 font-semibold text-slate-200 transition hover:bg-white/10">View proposals</a>
        <a href="{{ route('client.contracts.index') }}" class="flex min-h-12 items-center justify-center rounded-xl border border-white/10 bg-white/5 px-4 font-semibold text-slate-200 transition hover:bg-white/10">View contracts</a>
        <a href="{{ route('client.projects.index') }}" class="flex min-h-12 items-center justify-center rounded-xl border border-white/10 bg-white/5 px-4 font-semibold text-slate-200 transition hover:bg-white/10">View projects</a>
        <a href="{{ route('client.tickets.index') }}" class="flex min-h-12 items-center justify-center rounded-xl bg-blue-600 px-4 font-semibold text-white transition hover:bg-blue-500">View support tickets</a>
        <form method="POST" action="{{ route('client.logout') }}">
            @csrf
            <button type="submit" class="min-h-12 w-full rounded-xl border border-white/10 bg-white/5 px-4 font-semibold text-slate-200 transition hover:bg-white/10">Sign out</button>
        </form>
    </div>
</x-auth-layout>
