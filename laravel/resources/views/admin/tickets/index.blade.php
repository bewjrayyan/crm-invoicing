<x-admin-layout title="Support" heading="Support Tickets" description="Ticket directory from the Laravel database clone.">
    <section class="mc-widget">
        <h2>Tickets</h2>
        @if ($canCreateTicket)<a class="mc-primary-action" href="{{ route('staff.tickets.create') }}">+ New ticket</a>@endif
        <nav class="mc-ticket-filters" aria-label="Ticket status">
            <a href="{{ route('staff.tickets.index') }}" @class(['is-active' => $status === null])>All</a>
            @foreach ($statuses as $ticketStatus)
                <a href="{{ route('staff.tickets.filtered', ['status' => $ticketStatus->ticketstatusid]) }}" @class(['is-active' => $status === $ticketStatus->ticketstatusid])>{{ $ticketStatus->name }}</a>
            @endforeach
        </nav>
        <form method="GET" action="{{ $status === null ? route('staff.tickets.index') : route('staff.tickets.filtered', ['status' => $status]) }}" class="mc-directory-search"><label for="ticket-search">Search subject</label><input id="ticket-search" name="q" value="{{ $search }}" maxlength="100"><button type="submit" class="mc-primary-action">Search</button></form>
        <div class="mc-project-list">
            @forelse ($tickets as $ticket)
                <article class="mc-project-item"><a href="{{ route('staff.tickets.show', $ticket) }}">#{{ $ticket->ticketid }} {{ $ticket->subject }}</a><span>{{ $ticket->customer?->company ?: ($ticket->name ?: $ticket->email) }}</span><span>{{ $ticket->statusRecord?->name ?: 'Status #'.$ticket->status }}</span><span>{{ $ticket->date?->format('d-m-Y') }}</span></article>
            @empty
                <p class="mc-empty mc-directory-empty">No tickets found.</p>
            @endforelse
        </div>
        @if ($tickets->hasPages())<div class="mc-pagination">{{ $tickets->links() }}</div>@endif
    </section>
</x-admin-layout>
