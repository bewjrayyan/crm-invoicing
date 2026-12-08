<x-client-layout :title="$task->name" :heading="$task->name" description="Project task details.">
    <a href="{{ route('client.projects.tasks.index', $project) }}" class="inline-flex min-h-11 items-center text-sm text-blue-300 hover:text-blue-200">← All tasks</a>
    <section class="rounded-2xl border border-slate-800 bg-slate-900 p-5" aria-label="Task details">
        <dl class="grid gap-4 text-sm sm:grid-cols-2">
            <div><dt class="text-slate-400">Status</dt><dd class="mt-1 font-medium">{{ match ((int) $task->status) { 1 => 'Not started', 2 => 'Awaiting feedback', 3 => 'Testing', 4 => 'In progress', 5 => 'Complete', default => 'Unknown' } }}</dd></div>
            <div><dt class="text-slate-400">Priority</dt><dd class="mt-1 font-medium">{{ match ((int) $task->priority) { 1 => 'Low', 2 => 'Medium', 3 => 'High', 4 => 'Urgent', default => 'Unknown' } }}</dd></div>
            <div><dt class="text-slate-400">Start date</dt><dd class="mt-1 font-medium">{{ $task->startdate ?: '—' }}</dd></div>
            <div><dt class="text-slate-400">Due date</dt><dd class="mt-1 font-medium">{{ $task->duedate ?: '—' }}</dd></div>
            @if ($task->milestone_name)<div><dt class="text-slate-400">Milestone</dt><dd class="mt-1 font-medium">{{ $task->milestone_name }}</dd></div>@endif
            @if ((int) $task->status === 5 && $task->datefinished)<div><dt class="text-slate-400">Finished</dt><dd class="mt-1 font-medium">{{ $task->datefinished }}</dd></div>@endif
        </dl>
        @if ($task->description)<div class="prose prose-invert mt-5 max-w-none break-words border-t border-slate-800 pt-5 text-sm leading-6">{!! $safeDescription !!}</div>@endif
    </section>
    @if ($checklist->isNotEmpty())
        <section class="overflow-hidden rounded-2xl border border-slate-800 bg-slate-900" aria-label="Task checklist"><h2 class="border-b border-slate-800 px-5 py-4 text-lg font-semibold">Checklist</h2><ul class="divide-y divide-slate-800">@foreach ($checklist as $item)<li class="flex gap-3 p-5 text-sm"><span aria-hidden="true">{{ (int) $item->finished === 1 ? '✓' : '○' }}</span><span class="{{ (int) $item->finished === 1 ? 'text-slate-400 line-through' : 'text-slate-200' }}">{{ $item->description }}</span></li>@endforeach</ul></section>
    @endif
    @if ($comments !== null)
        <section class="overflow-hidden rounded-2xl border border-slate-800 bg-slate-900" aria-label="Task comments"><h2 class="border-b border-slate-800 px-5 py-4 text-lg font-semibold">Comments</h2><div class="divide-y divide-slate-800">@forelse ($comments as $comment)<article class="p-5"><time class="text-xs text-slate-400">{{ $comment->dateadded }}</time><p class="mt-2 whitespace-pre-line break-words text-sm leading-6 text-slate-300">{{ $comment->content }}</p></article>@empty<p class="p-8 text-center text-sm text-slate-400">No comments.</p>@endforelse</div>@if ($comments->hasPages())<div class="border-t border-slate-800 p-5">{{ $comments->links() }}</div>@endif</section>
    @endif
</x-client-layout>
