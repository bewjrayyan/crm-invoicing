<x-client-layout :title="$project->name.' discussions'" :heading="$project->name.' discussions'" description="Discussions shared on this project.">
    <a href="{{ route('client.projects.show', $project) }}" class="inline-flex min-h-11 items-center text-sm text-blue-300 hover:text-blue-200">← Project overview</a>
    <section class="overflow-hidden rounded-2xl border border-slate-800 bg-slate-900" aria-label="Project discussions"><div class="divide-y divide-slate-800">
        @forelse ($discussions as $discussion)
            <a href="{{ route('client.projects.discussions.show', [$project, $discussion->id]) }}" class="flex min-h-16 flex-wrap items-center justify-between gap-3 p-5 hover:bg-slate-800/60 focus-visible:outline focus-visible:outline-2 focus-visible:outline-blue-400"><span class="font-semibold text-white">{{ $discussion->subject }}</span><time class="text-xs text-slate-400">{{ $discussion->last_activity ?: $discussion->datecreated }}</time></a>
        @empty<p class="p-8 text-center text-sm text-slate-400">No shared discussions.</p>@endforelse
    </div>@if ($discussions->hasPages())<div class="border-t border-slate-800 p-5">{{ $discussions->links() }}</div>@endif</section>
</x-client-layout>
