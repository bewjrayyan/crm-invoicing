<x-client-layout :title="$project->name.' tickets'" :heading="$project->name.' tickets'" description="Support tickets associated with this project.">
    <a href="{{ route('client.projects.show', $project) }}" class="inline-flex min-h-11 items-center text-sm text-blue-300 hover:text-blue-200">← Project overview</a>
    <section class="overflow-hidden rounded-2xl border border-slate-800 bg-slate-900" aria-label="Project tickets">
        <div class="divide-y divide-slate-800">
            @forelse ($tickets as $ticket)
                <a href="{{ route('client.tickets.show', $ticket) }}" class="flex min-h-20 flex-wrap items-center justify-between gap-4 p-5 hover:bg-slate-800/60 focus-visible:outline focus-visible:outline-2 focus-visible:outline-blue-400">
                    <span><span class="block font-semibold text-white">#{{ $ticket->ticketid }} · {{ $ticket->subject }}</span><span class="mt-1 block text-sm text-slate-400">{{ $ticket->date?->format('d M Y H:i') ?: 'No date' }}</span></span>
                    <span class="rounded-full border border-slate-600 px-3 py-1 text-sm text-slate-200">{{ $ticket->statusRecord?->name ?: 'Status #'.$ticket->status }}</span>
                </a>
            @empty
                <p class="p-8 text-center text-sm text-slate-400">No tickets found.</p>
            @endforelse
        </div>
        @if ($tickets->hasPages())<div class="border-t border-slate-800 p-5">{{ $tickets->links() }}</div>@endif
    </section>
</x-client-layout>
