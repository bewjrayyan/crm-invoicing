<x-admin-layout title="Predefined replies" heading="Predefined replies" description="Maintain reusable, sanitized responses for common support questions.">
    @include('admin.ticket-setup.partials.tabs')
    @unless ($writesEnabled)<div class="rounded-xl border border-amber-400/30 bg-amber-400/10 px-4 py-3 text-sm text-amber-100" role="note">Predefined replies are read-only until their Laravel write cutover is enabled.</div>@endunless
    @if ($writesEnabled)<div><a href="{{ route('staff.predefined-replies.edit') }}" class="inline-flex min-h-11 items-center rounded-lg bg-blue-600 px-5 font-semibold text-white hover:bg-blue-500">Add predefined reply</a></div>@endif
    <section class="rounded-2xl border border-slate-800 bg-slate-900">
        <form method="GET" class="flex gap-2 border-b border-slate-800 p-5"><label for="reply-search" class="sr-only">Search replies</label><input id="reply-search" name="q" value="{{ $search }}" placeholder="Search reply names" class="min-h-11 min-w-0 grow rounded-lg border border-slate-700 bg-slate-950 px-3"><button class="rounded-lg border border-slate-700 px-4">Search</button></form>
        <div class="divide-y divide-slate-800">
            @forelse ($replies as $reply)
                <article class="grid gap-4 p-5 sm:grid-cols-[minmax(0,1fr)_auto] sm:items-center">
                    <div><h2 class="break-words font-semibold text-white">{{ $reply->name }}</h2><p class="mt-1 line-clamp-2 text-sm text-slate-400">{{ strip_tags($reply->message) }}</p></div>
                    @if ($writesEnabled)<div class="flex justify-end gap-2"><a href="{{ route('staff.predefined-replies.edit', $reply) }}" class="inline-flex min-h-11 items-center rounded-lg border border-slate-700 px-3">Edit</a><form method="POST" action="{{ route('staff.predefined-replies.destroy', $reply) }}" data-confirm="Delete {{ $reply->name }}?">@csrf @method('DELETE')<button class="min-h-11 rounded-lg border border-red-400/40 px-3 text-red-200">Delete</button></form></div>@endif
                </article>
            @empty <p class="p-10 text-center text-slate-400">No predefined replies found.</p> @endforelse
        </div>
        @if ($replies->hasPages())<div class="border-t border-slate-800 p-5">{{ $replies->links() }}</div>@endif
    </section>
</x-admin-layout>
