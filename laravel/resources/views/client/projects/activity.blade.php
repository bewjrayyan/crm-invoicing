<x-client-layout :title="$project->name.' activity'" :heading="$project->name.' activity'" description="Activity shared with your company.">
    <a href="{{ route('client.projects.show', $project) }}" class="inline-flex min-h-11 items-center text-sm text-blue-300 hover:text-blue-200">← Project overview</a>
    <section class="overflow-hidden rounded-2xl border border-slate-800 bg-slate-900" aria-label="Project activity"><div class="divide-y divide-slate-800">
        @forelse ($activity as $entry)
            <article class="p-5"><div class="flex flex-wrap justify-between gap-2"><h2 class="text-sm font-semibold text-white">{{ $entry->fullname ?: 'Project activity' }} · {{ \Illuminate\Support\Str::headline((string) $entry->description_key) }}</h2><time class="text-xs text-slate-400">{{ $entry->dateadded }}</time></div>@if ($entry->additional_data)<p class="mt-2 whitespace-pre-line text-sm text-slate-300">{{ $entry->additional_data }}</p>@endif</article>
        @empty<p class="p-8 text-center text-sm text-slate-400">No shared activity.</p>@endforelse
    </div>@if ($activity->hasPages())<div class="border-t border-slate-800 p-5">{{ $activity->links() }}</div>@endif</section>
</x-client-layout>
