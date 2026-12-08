<x-client-layout :title="$project->name.' milestones'" :heading="$project->name.' milestones'" description="Milestones shared on this project.">
    <a href="{{ route('client.projects.show', $project) }}" class="inline-flex min-h-11 items-center text-sm text-blue-300 hover:text-blue-200">← Project overview</a>
    <section class="overflow-hidden rounded-2xl border border-slate-800 bg-slate-900" aria-label="Project milestones"><div class="divide-y divide-slate-800">
        @forelse ($milestones as $milestone)
            <article class="grid gap-2 p-5 sm:grid-cols-[minmax(0,1fr)_auto] sm:gap-5"><div><h2 class="font-semibold text-white">{{ $milestone->name }}</h2>@if ((int) $milestone->description_visible_to_customer === 1 && $milestone->description)<p class="mt-2 whitespace-pre-line text-sm leading-6 text-slate-300">{{ $milestone->description }}</p>@endif</div><div class="text-sm text-slate-400">{{ $milestone->start_date ?: '—' }} – {{ $milestone->due_date ?: '—' }}</div></article>
        @empty<p class="p-8 text-center text-sm text-slate-400">No visible milestones.</p>@endforelse
    </div>@if ($milestones->hasPages())<div class="border-t border-slate-800 p-5">{{ $milestones->links() }}</div>@endif</section>
</x-client-layout>
