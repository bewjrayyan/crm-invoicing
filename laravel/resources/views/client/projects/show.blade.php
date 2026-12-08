<x-client-layout :title="$project->name" :heading="$project->name" description="Project overview.">
    <div class="flex flex-wrap items-center justify-between gap-3"><a href="{{ route('client.projects.index') }}" class="inline-flex min-h-11 items-center text-sm text-blue-300 hover:text-blue-200">← All projects</a>@if ($filesVisible)<a href="{{ route('client.projects.files.index', $project) }}" class="inline-flex min-h-11 items-center rounded-lg bg-blue-600 px-4 text-sm font-medium text-white hover:bg-blue-500">Shared files</a>@endif</div>
    @if ($milestonesVisible || $tasksVisible || $activityVisible || $discussionsVisible || $invoicesVisible || $estimatesVisible || $contractsVisible || $proposalsVisible || $ticketsVisible)
        <nav class="flex flex-wrap gap-2" aria-label="Project sections">
            @if ($milestonesVisible)<a href="{{ route('client.projects.milestones.index', $project) }}" class="inline-flex min-h-11 items-center rounded-lg border border-slate-700 px-4 text-sm text-slate-200 hover:bg-slate-800">Milestones</a>@endif
            @if ($tasksVisible)<a href="{{ route('client.projects.tasks.index', $project) }}" class="inline-flex min-h-11 items-center rounded-lg border border-slate-700 px-4 text-sm text-slate-200 hover:bg-slate-800">Tasks</a>@endif
            @if ($invoicesVisible)<a href="{{ route('client.projects.invoices.index', $project) }}" class="inline-flex min-h-11 items-center rounded-lg border border-slate-700 px-4 text-sm text-slate-200 hover:bg-slate-800">Invoices</a>@endif
            @if ($estimatesVisible)<a href="{{ route('client.projects.estimates.index', $project) }}" class="inline-flex min-h-11 items-center rounded-lg border border-slate-700 px-4 text-sm text-slate-200 hover:bg-slate-800">Estimates</a>@endif
            @if ($contractsVisible)<a href="{{ route('client.projects.contracts.index', $project) }}" class="inline-flex min-h-11 items-center rounded-lg border border-slate-700 px-4 text-sm text-slate-200 hover:bg-slate-800">Contracts</a>@endif
            @if ($proposalsVisible)<a href="{{ route('client.projects.proposals.index', $project) }}" class="inline-flex min-h-11 items-center rounded-lg border border-slate-700 px-4 text-sm text-slate-200 hover:bg-slate-800">Proposals</a>@endif
            @if ($ticketsVisible)<a href="{{ route('client.projects.tickets.index', $project) }}" class="inline-flex min-h-11 items-center rounded-lg border border-slate-700 px-4 text-sm text-slate-200 hover:bg-slate-800">Tickets</a>@endif
            @if ($discussionsVisible)<a href="{{ route('client.projects.discussions.index', $project) }}" class="inline-flex min-h-11 items-center rounded-lg border border-slate-700 px-4 text-sm text-slate-200 hover:bg-slate-800">Discussions</a>@endif
            @if ($activityVisible)<a href="{{ route('client.projects.activity.index', $project) }}" class="inline-flex min-h-11 items-center rounded-lg border border-slate-700 px-4 text-sm text-slate-200 hover:bg-slate-800">Activity</a>@endif
        </nav>
    @endif
    <section class="grid gap-4 rounded-2xl border border-slate-800 bg-slate-900 p-5 sm:grid-cols-2" aria-label="Project details">
        <div><dt class="text-sm text-slate-400">Customer</dt><dd class="mt-1 font-medium">{{ $project->customer?->company ?: 'Customer' }}</dd></div>
        <div><dt class="text-sm text-slate-400">Status</dt><dd class="mt-1 font-medium">{{ match ($project->status) { 1 => 'Not started', 2 => 'In progress', 3 => 'On hold', 4 => 'Finished', 5 => 'Cancelled', default => 'Unknown' } }}</dd></div>
        <div><dt class="text-sm text-slate-400">Start date</dt><dd class="mt-1 font-medium">{{ $project->start_date?->format('d M Y') ?: '—' }}</dd></div>
        <div><dt class="text-sm text-slate-400">Deadline</dt><dd class="mt-1 font-medium">{{ $project->deadline?->format('d M Y') ?: '—' }}</dd></div>
        <div><dt class="text-sm text-slate-400">Progress</dt><dd class="mt-1 font-medium">{{ max(0, min(100, (int) $project->progress)) }}%</dd></div>
    </section>
    @if ($project->description)<section class="rounded-2xl border border-slate-800 bg-slate-900 p-5"><h2 class="text-lg font-semibold">Description</h2><p class="mt-3 whitespace-pre-line text-sm leading-6 text-slate-300">{{ $project->description }}</p></section>@endif
</x-client-layout>
