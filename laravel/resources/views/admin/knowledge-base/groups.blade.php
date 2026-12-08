<x-admin-layout title="Knowledge-base groups" heading="Knowledge-base groups" description="Organize articles into ordered, color-coded categories.">
    <div><a href="{{ route('staff.knowledge-base.articles.index') }}" class="inline-flex min-h-11 items-center rounded-lg border border-slate-700 px-4 font-semibold text-slate-200">← Back to articles</a></div>
    @unless ($writesEnabled)<div class="rounded-xl border border-amber-400/30 bg-amber-400/10 px-4 py-3 text-sm text-amber-100">Groups are read-only until their write cutover is enabled.</div>@endunless
    @if ($writesEnabled && auth('staff')->user()->canPerform('create', 'knowledge_base'))
        <section class="rounded-2xl border border-slate-800 bg-slate-900 p-5"><h2 class="font-semibold">New group</h2><form method="POST" action="{{ route('staff.knowledge-base.groups.store') }}" class="mt-4 grid gap-3 sm:grid-cols-2">@csrf
            <label class="grid gap-1 text-sm">Name<input name="name" required class="min-h-11 rounded-lg border border-slate-700 bg-slate-950 px-3"></label>
            <label class="grid gap-1 text-sm">Color<input name="color" value="#28B8DA" pattern="#[0-9A-Fa-f]{6}" class="min-h-11 rounded-lg border border-slate-700 bg-slate-950 px-3"></label>
            <label class="grid gap-1 text-sm sm:col-span-2">Description<textarea name="description" rows="3" class="rounded-lg border border-slate-700 bg-slate-950 p-3"></textarea></label>
            <label class="grid gap-1 text-sm">Order<input type="number" min="0" name="group_order" value="{{ $nextOrder }}" required class="min-h-11 rounded-lg border border-slate-700 bg-slate-950 px-3"></label>
            <label class="flex min-h-11 items-center gap-3 self-end"><input type="checkbox" name="disabled" value="1" class="size-5">Disabled</label>
            <div class="sm:col-span-2"><button class="min-h-11 rounded-lg bg-blue-600 px-5 font-semibold">Add group</button></div>
        </form></section>
    @endif
    <section class="divide-y divide-slate-800 rounded-2xl border border-slate-800 bg-slate-900">
        @forelse ($groups as $group)
            <article class="p-5"><div class="flex flex-wrap items-start justify-between gap-3"><div><h2 class="font-semibold text-white"><span class="mr-2 inline-block size-3 rounded-full" style="background-color: {{ $group->color }}"></span>{{ $group->name }}</h2><p class="mt-1 text-sm text-slate-400">{{ $group->articles_count }} articles · Order {{ $group->group_order }} · {{ $group->active ? 'Active' : 'Disabled' }}</p></div>
                @if ($writesEnabled && auth('staff')->user()->canPerform('delete', 'knowledge_base'))<form method="POST" action="{{ route('staff.knowledge-base.groups.destroy', $group) }}" data-confirm="Delete {{ $group->name }}?">@csrf @method('DELETE')<button class="min-h-11 rounded-lg border border-red-400/40 px-3 text-red-200">Delete</button></form>@endif
            </div>
            @if ($writesEnabled && auth('staff')->user()->canPerform('edit', 'knowledge_base'))<details class="mt-3"><summary class="cursor-pointer text-sm text-blue-300">Edit group</summary><form method="POST" action="{{ route('staff.knowledge-base.groups.update', $group) }}" class="mt-3 grid gap-3 rounded-xl border border-slate-800 bg-slate-950 p-4 sm:grid-cols-2">@csrf
                <label class="grid gap-1 text-sm">Name<input name="name" value="{{ $group->name }}" required class="min-h-11 rounded-lg border border-slate-700 bg-slate-900 px-3"></label><label class="grid gap-1 text-sm">Slug<input name="group_slug" value="{{ $group->group_slug }}" required maxlength="300" class="min-h-11 rounded-lg border border-slate-700 bg-slate-900 px-3"></label><label class="grid gap-1 text-sm sm:col-span-2">Description<textarea name="description" rows="3" class="rounded-lg border border-slate-700 bg-slate-900 p-3">{{ $group->description }}</textarea></label><label class="grid gap-1 text-sm">Color<input name="color" value="{{ $group->color }}" pattern="#[0-9A-Fa-f]{6}" class="min-h-11 rounded-lg border border-slate-700 bg-slate-900 px-3"></label><label class="grid gap-1 text-sm">Order<input type="number" min="0" name="group_order" value="{{ $group->group_order }}" required class="min-h-11 rounded-lg border border-slate-700 bg-slate-900 px-3"></label><label class="flex min-h-11 items-center gap-3"><input type="checkbox" name="disabled" value="1" @checked(! $group->active) class="size-5">Disabled</label><div class="flex justify-end"><button class="min-h-11 rounded-lg bg-blue-600 px-5">Save</button></div>
            </form></details>@endif
            @if ($group->description)<p class="mt-3 whitespace-pre-line text-sm text-slate-400">{{ $group->description }}</p>@endif
            </article>
        @empty <p class="p-10 text-center text-slate-400">No groups found.</p> @endforelse
        @if ($groups->hasPages())<div class="p-5">{{ $groups->links() }}</div>@endif
    </section>
</x-admin-layout>
