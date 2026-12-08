<x-client-layout title="Support tickets" heading="Support tickets" description="Track conversations with our support team.">
    @if ($creationEnabled)
        <a href="{{ route('client.tickets.create') }}" class="inline-flex min-h-11 items-center rounded-lg bg-blue-600 px-5 font-medium text-white hover:bg-blue-500">Open a ticket</a>
    @endif
    <section class="rounded-2xl border border-slate-800 bg-slate-900 p-5">
        <form method="GET" action="{{ $currentStatus === null ? route('client.tickets.index') : route('client.tickets.index', ['status' => $currentStatus]) }}" class="flex flex-wrap items-end gap-3">
            <div class="min-w-0 flex-1"><label for="ticket-search" class="mb-2 block text-sm font-medium">Search subject</label><input id="ticket-search" name="q" type="search" maxlength="100" value="{{ $search }}" class="min-h-11 w-full rounded-lg border border-slate-700 bg-slate-950 px-3 text-white focus:border-blue-400 focus:outline-none"></div>
            <button type="submit" class="min-h-11 rounded-lg bg-blue-600 px-5 font-medium text-white hover:bg-blue-500">Search</button>
        </form>
        <nav aria-label="Ticket status" class="mt-5 flex flex-wrap gap-2 text-sm">
            <a href="{{ route('client.tickets.index') }}" class="rounded-lg px-3 py-2 {{ $currentStatus === null ? 'bg-blue-600 text-white' : 'bg-slate-800 text-slate-200' }}">Active</a>
            @foreach ($statuses as $status)
                <a href="{{ route('client.tickets.index', ['status' => $status->ticketstatusid]) }}" class="rounded-lg px-3 py-2 {{ $currentStatus === (int) $status->ticketstatusid ? 'bg-blue-600 text-white' : 'bg-slate-800 text-slate-200' }}">{{ $status->name }}</a>
            @endforeach
        </nav>
    </section>
    <section class="overflow-hidden rounded-2xl border border-slate-800 bg-slate-900" aria-label="Tickets">
        <div class="divide-y divide-slate-800">
            @forelse ($tickets as $ticket)
                <a href="{{ route('client.tickets.show', $ticket) }}" class="flex min-h-20 flex-wrap items-center justify-between gap-3 p-5 hover:bg-slate-800/60 focus-visible:outline focus-visible:outline-2 focus-visible:outline-blue-400">
                    <span><span class="block font-semibold text-white">#{{ $ticket->ticketid }} · {{ $ticket->subject }}</span><span class="mt-1 block text-sm text-slate-400">{{ $ticket->departmentRecord?->name ?: 'Support' }} · {{ $ticket->date?->format('d M Y H:i') }}</span></span>
                    <span class="rounded-full border border-slate-600 px-3 py-1 text-sm text-slate-200">{{ $ticket->statusRecord?->name ?: 'Status #'.$ticket->status }}</span>
                </a>
            @empty
                <p class="p-8 text-center text-slate-400">No tickets found for this filter.</p>
            @endforelse
        </div>
        @if ($tickets->hasPages())<div class="border-t border-slate-800 p-5">{{ $tickets->links() }}</div>@endif
    </section>
</x-client-layout>
