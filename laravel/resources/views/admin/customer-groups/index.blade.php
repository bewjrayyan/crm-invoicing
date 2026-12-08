<x-admin-layout title="Customer groups" heading="Customer groups" description="Organize customers for filtering, reporting, and bulk operations while retaining current memberships.">
    @unless ($writesEnabled)<div class="rounded-xl border border-amber-400/30 bg-amber-400/10 px-4 py-3 text-sm text-amber-100" role="note">Customer groups are read-only until their Laravel write cutover is enabled.</div>@endunless
    @if ($writesEnabled)
        <section class="rounded-2xl border border-slate-800 bg-slate-900 p-5 sm:p-6">
            <h2 class="text-lg font-semibold text-white">Add customer group</h2>
            <form method="POST" action="{{ route('staff.customer-groups.manage') }}" class="mt-4 flex flex-col gap-3 sm:flex-row sm:items-end">
                @csrf
                <label class="grid grow gap-1 text-sm text-slate-200">Name<input name="name" required maxlength="255" class="min-h-11 rounded-lg border border-slate-700 bg-slate-950 px-3 text-white"></label>
                <button class="min-h-11 rounded-lg bg-blue-600 px-5 font-semibold text-white hover:bg-blue-500">Add group</button>
            </form>
        </section>
    @endif
    <section class="rounded-2xl border border-slate-800 bg-slate-900">
        <form method="GET" class="flex gap-2 border-b border-slate-800 p-5"><label for="customer-group-search" class="sr-only">Search groups</label><input id="customer-group-search" name="q" value="{{ $search }}" placeholder="Search group names" class="min-h-11 min-w-0 grow rounded-lg border border-slate-700 bg-slate-950 px-3"><button class="rounded-lg border border-slate-700 px-4">Search</button></form>
        <div class="divide-y divide-slate-800">
            @forelse ($groups as $group)
                <article class="grid gap-4 p-5 sm:grid-cols-[minmax(0,1fr)_auto]">
                    <div><h2 class="break-words font-semibold text-white">{{ $group->name }}</h2><p class="mt-1 text-sm text-slate-400">{{ $membershipCounts->get($group->getKey(), 0) }} customers</p></div>
                    @if ($writesEnabled)<div class="flex justify-end gap-2">
                        <details><summary class="flex min-h-11 cursor-pointer list-none items-center rounded-lg border border-slate-700 px-3">Edit</summary><form method="POST" action="{{ route('staff.customer-groups.manage') }}" class="mt-3 flex gap-2 rounded-xl border border-slate-700 bg-slate-950 p-3">@csrf<input type="hidden" name="id" value="{{ $group->getKey() }}"><input name="name" value="{{ $group->name }}" required maxlength="255" class="min-h-11 min-w-0 rounded-lg border border-slate-700 bg-slate-900 px-3"><button class="rounded-lg bg-blue-600 px-4">Save</button></form></details>
                        <form method="POST" action="{{ route('staff.customer-groups.destroy', $group) }}" data-confirm="Delete {{ $group->name }}? Customer memberships will be removed.">@csrf @method('DELETE')<button class="min-h-11 rounded-lg border border-red-400/40 px-3 text-red-200">Delete</button></form>
                    </div>@endif
                </article>
            @empty <p class="p-10 text-center text-slate-400">No customer groups found.</p> @endforelse
        </div>
        @if ($groups->hasPages())<div class="border-t border-slate-800 p-5">{{ $groups->links() }}</div>@endif
    </section>
</x-admin-layout>
