<x-admin-layout title="Knowledge base" heading="Knowledge base" description="Manage customer-facing and internal support articles.">
    <div class="flex flex-wrap gap-3">
        @if (auth('staff')->user()->canPerform('create', 'knowledge_base'))
            <a href="{{ route('staff.knowledge-base.articles.create') }}" class="inline-flex min-h-11 items-center rounded-lg bg-blue-600 px-4 font-semibold text-white">New article</a>
        @endif
        <a href="{{ route('staff.knowledge-base.groups.index') }}" class="inline-flex min-h-11 items-center rounded-lg border border-slate-700 px-4 font-semibold text-slate-200">Manage groups</a>
        <a href="{{ route('knowledge-base.index') }}" target="_blank" rel="noopener" class="inline-flex min-h-11 items-center rounded-lg border border-slate-700 px-4 font-semibold text-slate-200">Customer view</a>
    </div>

    @unless ($writesEnabled)
        <div class="rounded-xl border border-amber-400/30 bg-amber-400/10 px-4 py-3 text-sm text-amber-100">Articles are read-only until their write cutover is enabled.</div>
    @endunless

    <form method="GET" class="grid gap-3 rounded-2xl border border-slate-800 bg-slate-900 p-4 sm:grid-cols-[1fr_16rem_auto]">
        <label class="grid gap-1 text-sm">Search<input name="q" value="{{ request('q') }}" class="min-h-11 rounded-lg border border-slate-700 bg-slate-950 px-3" placeholder="Subject or content"></label>
        <label class="grid gap-1 text-sm">Group<select name="groupid" class="min-h-11 rounded-lg border border-slate-700 bg-slate-950 px-3"><option value="">All groups</option>@foreach ($groups as $group)<option value="{{ $group->getKey() }}" @selected((string) request('groupid') === (string) $group->getKey())>{{ $group->name }}</option>@endforeach</select></label>
        <button class="min-h-11 self-end rounded-lg border border-slate-700 px-4 font-semibold">Filter</button>
    </form>

    <section class="overflow-hidden rounded-2xl border border-slate-800 bg-slate-900">
        <div class="overflow-x-auto">
            <table class="w-full min-w-[760px] text-left text-sm">
                <thead class="bg-slate-950 text-xs uppercase tracking-wider text-slate-400"><tr><th class="px-5 py-3">Article</th><th class="px-5 py-3">Group</th><th class="px-5 py-3">Audience</th><th class="px-5 py-3">Activity</th><th class="px-5 py-3 text-right">Actions</th></tr></thead>
                <tbody class="divide-y divide-slate-800">
                @forelse ($articles as $article)
                    <tr>
                        <td class="px-5 py-4"><a class="font-semibold text-white hover:text-blue-300" href="{{ route('staff.knowledge-base.articles.show', $article->slug) }}">{{ $article->subject }}</a><p class="mt-1 text-xs text-slate-500">Order {{ $article->article_order }} · {{ $article->active ? 'Active' : 'Disabled' }}</p></td>
                        <td class="px-5 py-4 text-slate-300">{{ $article->group?->name ?? 'Unassigned' }}</td>
                        <td class="px-5 py-4"><span class="rounded-full bg-slate-800 px-2 py-1 text-xs">{{ $article->staff_article ? 'Internal staff' : 'Customers' }}</span></td>
                        <td class="px-5 py-4 text-slate-400">{{ $article->views_count }} views · {{ $article->feedback_count }} votes</td>
                        <td class="px-5 py-4"><div class="flex justify-end gap-2">
                            @if (auth('staff')->user()->canPerform('edit', 'knowledge_base'))<a href="{{ route('staff.knowledge-base.articles.edit', $article) }}" class="inline-flex min-h-10 items-center rounded-lg border border-slate-700 px-3">Edit</a>@endif
                            @if ($writesEnabled && auth('staff')->user()->canPerform('delete', 'knowledge_base'))<form method="POST" action="{{ route('staff.knowledge-base.articles.destroy', $article) }}" data-confirm="Delete {{ $article->subject }}?">@csrf @method('DELETE')<button class="min-h-10 rounded-lg border border-red-400/40 px-3 text-red-200">Delete</button></form>@endif
                        </div></td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="px-5 py-12 text-center text-slate-400">No knowledge-base articles found.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @if ($articles->hasPages())<div class="border-t border-slate-800 p-5">{{ $articles->links() }}</div>@endif
    </section>
</x-admin-layout>
