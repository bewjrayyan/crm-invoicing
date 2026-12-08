<x-admin-layout :title="$article ? 'Edit article' : 'New article'" :heading="$article ? 'Edit knowledge-base article' : 'New knowledge-base article'" description="Article URLs and database fields remain compatible with the legacy application.">
    <div class="flex flex-wrap gap-3">
        <a href="{{ route('staff.knowledge-base.articles.index') }}" class="inline-flex min-h-11 items-center rounded-lg border border-slate-700 px-4">Back to articles</a>
        @if ($article)
            <a href="{{ $article->staff_article ? route('staff.knowledge-base.articles.show', $article->slug) : route('knowledge-base.article', $article->slug) }}" target="_blank" rel="noopener" class="inline-flex min-h-11 items-center rounded-lg border border-slate-700 px-4">Preview · {{ $viewCount }} views</a>
        @endif
    </div>
    @unless ($writesEnabled)<div class="rounded-xl border border-amber-400/30 bg-amber-400/10 px-4 py-3 text-sm text-amber-100">Editing is disabled until the write cutover is enabled.</div>@endunless
    <form method="POST" action="{{ $article ? route('staff.knowledge-base.articles.update', $article) : route('staff.knowledge-base.articles.store') }}" class="grid gap-5 rounded-2xl border border-slate-800 bg-slate-900 p-5">
        @csrf
        <label class="grid gap-1 text-sm">Subject<input name="subject" required value="{{ old('subject', $article?->subject) }}" class="min-h-11 rounded-lg border border-slate-700 bg-slate-950 px-3"></label>
        @if ($article)<label class="grid gap-1 text-sm">Slug<input name="slug" required value="{{ old('slug', $article->slug) }}" class="min-h-11 rounded-lg border border-slate-700 bg-slate-950 px-3"></label>@endif
        <label class="grid gap-1 text-sm">Group<select name="articlegroup" required class="min-h-11 rounded-lg border border-slate-700 bg-slate-950 px-3"><option value="">Select a group</option>@foreach ($groups as $group)<option value="{{ $group->getKey() }}" @selected((string) old('articlegroup', $article?->articlegroup) === (string) $group->getKey())>{{ $group->name }}</option>@endforeach</select></label>
        <div class="flex flex-wrap gap-6"><label class="flex min-h-11 items-center gap-3"><input type="checkbox" name="staff_article" value="1" @checked(old('staff_article', $article?->staff_article)) class="size-5">Internal staff article</label><label class="flex min-h-11 items-center gap-3"><input type="checkbox" name="disabled" value="1" @checked(old('disabled', $article ? ! $article->active : false)) class="size-5">Disabled</label></div>
        <label class="grid gap-1 text-sm">Description<textarea name="description" rows="16" class="rounded-lg border border-slate-700 bg-slate-950 p-3 font-mono text-sm">{{ old('description', $article?->description) }}</textarea><span class="text-xs text-slate-500">Safe HTML is supported and purified before storage.</span></label>
        @if ($writesEnabled)<div><button class="min-h-11 rounded-lg bg-blue-600 px-5 font-semibold">Save article</button></div>@endif
    </form>
</x-admin-layout>
