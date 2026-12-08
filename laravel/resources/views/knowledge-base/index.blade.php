<x-client-layout title="Knowledge base" :heading="$category?->name ?? ($search ? 'Knowledge-base search' : 'Knowledge base')" description="Browse answers and product guidance.">
    <form method="GET" action="{{ route('knowledge-base.search') }}" class="flex gap-3 rounded-2xl border border-slate-800 bg-slate-900 p-4"><label class="sr-only" for="kb-search">Search knowledge base</label><input id="kb-search" name="q" value="{{ $search }}" class="min-h-11 min-w-0 flex-1 rounded-lg border border-slate-700 bg-slate-950 px-3" placeholder="Search articles"><button class="min-h-11 rounded-lg bg-blue-600 px-5 font-semibold">Search</button></form>
    @if ($category || $search)<a href="{{ route('knowledge-base.index') }}" class="text-sm font-medium text-blue-300">← All categories</a>@endif
    <div class="grid gap-5 md:grid-cols-2">
        @forelse ($groups as $group)
            <section class="rounded-2xl border border-slate-800 bg-slate-900 p-5"><div class="flex items-center gap-3"><span class="size-3 rounded-full" style="background-color: {{ $group->color }}"></span><h2 class="text-lg font-semibold text-white"><a href="{{ route('knowledge-base.category', $group->group_slug) }}">{{ $group->name }}</a></h2></div>@if ($group->description)<p class="mt-2 text-sm text-slate-400">{{ $group->description }}</p>@endif<div class="mt-4 grid gap-2">@foreach ($group->articles as $article)<a href="{{ route('knowledge-base.article', $article->slug) }}" class="rounded-xl border border-slate-800 px-4 py-3 text-sm font-medium text-slate-200 transition hover:border-blue-500 hover:text-white">{{ $article->subject }}</a>@endforeach</div></section>
        @empty
            <p class="md:col-span-2 rounded-2xl border border-slate-800 bg-slate-900 p-10 text-center text-slate-400">No knowledge-base articles found.</p>
        @endforelse
    </div>
</x-client-layout>
