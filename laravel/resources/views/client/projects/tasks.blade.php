<x-client-layout :title="$project->name.' tasks'" :heading="$project->name.' tasks'" description="Tasks shared on this project.">
    <a href="{{ route('client.projects.show', $project) }}" class="inline-flex min-h-11 items-center text-sm text-blue-300 hover:text-blue-200">← Project overview</a>
    <section class="overflow-hidden rounded-2xl border border-slate-800 bg-slate-900" aria-label="Project tasks">
        <div class="divide-y divide-slate-800">
            @forelse ($tasks as $task)
                <a href="{{ route('client.projects.tasks.show', [$project, $task->id]) }}" class="flex min-h-20 flex-wrap items-center justify-between gap-4 p-5 hover:bg-slate-800/60 focus-visible:outline focus-visible:outline-2 focus-visible:outline-blue-400">
                    <span><span class="block font-semibold text-white">{{ $task->name }}</span><span class="mt-1 block text-sm text-slate-400">{{ $task->milestone_name ?: 'Uncategorized' }} · Starts {{ $task->startdate ?: '—' }} · Due {{ $task->duedate ?: '—' }}</span></span>
                    <span class="rounded-full border border-slate-600 px-3 py-1 text-sm text-slate-200">{{ match ((int) $task->status) { 1 => 'Not started', 2 => 'Awaiting feedback', 3 => 'Testing', 4 => 'In progress', 5 => 'Complete', default => 'Unknown' } }}</span>
                </a>
            @empty
                <p class="p-8 text-center text-sm text-slate-400">No shared tasks.</p>
            @endforelse
        </div>
        @if ($tasks->hasPages())<div class="border-t border-slate-800 p-5">{{ $tasks->links() }}</div>@endif
    </section>
</x-client-layout>
