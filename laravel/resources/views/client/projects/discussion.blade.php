<x-client-layout :title="$discussion->subject" :heading="$discussion->subject" description="Project discussion.">
    <a href="{{ route('client.projects.discussions.index', $project) }}" class="inline-flex min-h-11 items-center text-sm text-blue-300 hover:text-blue-200">← All discussions</a>
    <section class="rounded-2xl border border-slate-800 bg-slate-900 p-5"><time class="text-xs text-slate-400">{{ $discussion->datecreated }}</time><div class="prose prose-invert mt-4 max-w-none break-words text-sm leading-6">{!! $safeDescription !!}</div></section>
    <section class="overflow-hidden rounded-2xl border border-slate-800 bg-slate-900" aria-label="Discussion comments"><h2 class="border-b border-slate-800 px-5 py-4 text-lg font-semibold">Comments</h2><div class="divide-y divide-slate-800">
        @forelse ($comments as $comment)
            <article class="p-5"><div class="flex flex-wrap justify-between gap-2"><span class="text-sm font-semibold text-white">{{ $comment->fullname ?: 'Participant' }}</span><time class="text-xs text-slate-400">{{ $comment->created }}</time></div><div class="prose prose-invert mt-3 max-w-none break-words text-sm leading-6">{!! $safeComments[$comment->id] !!}</div></article>
        @empty<p class="p-8 text-center text-sm text-slate-400">No comments.</p>@endforelse
    </div>@if ($comments->hasPages())<div class="border-t border-slate-800 p-5">{{ $comments->links() }}</div>@endif</section>
</x-client-layout>
