<x-admin-layout title="Announcements" heading="Announcements" description="Publish and review notices shown to staff or customer contacts.">
    @unless ($writesEnabled)<div class="rounded-xl border border-amber-400/30 bg-amber-400/10 px-4 py-3 text-sm text-amber-100" role="note">Announcements are read-only until their Laravel write cutover is enabled.</div>@endunless
    <section class="rounded-2xl border border-slate-800 bg-slate-900">
        <div class="flex flex-col gap-3 border-b border-slate-800 p-5 sm:flex-row sm:items-end sm:justify-between">
            <form method="GET" class="flex grow gap-2"><label for="announcement-search" class="sr-only">Search announcements</label><input id="announcement-search" name="q" value="{{ $search }}" placeholder="Search announcements" class="min-h-11 min-w-0 grow rounded-lg border border-slate-700 bg-slate-950 px-3"><button class="rounded-lg border border-slate-700 px-4">Search</button></form>
            @if ($staff->isAdministrator() && $writesEnabled)<a href="{{ route('staff.announcements.create') }}" class="inline-flex min-h-11 items-center justify-center rounded-lg bg-blue-600 px-5 font-semibold">New announcement</a>@endif
        </div>
        <div class="divide-y divide-slate-800">
            @forelse ($announcements as $announcement)
                <article class="grid gap-4 p-5 sm:grid-cols-[minmax(0,1fr)_auto] sm:items-center">
                    <div><h2 class="font-semibold text-white"><a href="{{ route('staff.announcements.show', $announcement) }}" class="hover:text-blue-300">{{ $announcement->name }}</a></h2><p class="mt-1 text-sm text-slate-400">{{ $announcement->dateadded->format('d M Y H:i') }} · {{ $announcement->showtostaff ? 'Staff' : 'Not shown to staff' }} · {{ $announcement->showtousers ? 'Clients' : 'Not shown to clients' }}</p></div>
                    <div class="flex flex-wrap justify-end gap-2">
                        @if ($writesEnabled && $announcement->showtostaff && ! in_array($announcement->getKey(), $dismissedIds, true))<form method="POST" action="{{ route('staff.announcements.dismiss', $announcement) }}">@csrf<button class="min-h-11 rounded-lg border border-slate-700 px-3">Dismiss</button></form>@endif
                        @if ($staff->isAdministrator())<a href="{{ route('staff.announcements.edit', $announcement) }}" class="inline-flex min-h-11 items-center rounded-lg border border-slate-700 px-3">Edit</a>@endif
                        @if ($staff->isAdministrator() && $writesEnabled)<form method="POST" action="{{ route('staff.announcements.destroy', $announcement) }}" data-confirm="Delete {{ $announcement->name }}?">@csrf @method('DELETE')<button class="min-h-11 rounded-lg border border-red-400/40 px-3 text-red-200">Delete</button></form>@endif
                    </div>
                </article>
            @empty <p class="p-10 text-center text-slate-400">No announcements found.</p> @endforelse
        </div>
        @if ($announcements->hasPages())<div class="border-t border-slate-800 p-5">{{ $announcements->links() }}</div>@endif
    </section>
</x-admin-layout>
