<x-admin-layout title="Ticket priorities" heading="Ticket priorities" description="Configure the urgency levels available to support tickets.">
    @include('admin.ticket-setup.partials.tabs')
    @unless ($writesEnabled)<div class="rounded-xl border border-amber-400/30 bg-amber-400/10 px-4 py-3 text-sm text-amber-100" role="note">Ticket priorities are read-only until their Laravel write cutover is enabled.</div>@endunless
    @if ($writesEnabled)
        <section class="rounded-2xl border border-slate-800 bg-slate-900 p-5 sm:p-6">
            <h2 class="text-lg font-semibold text-white">Add priority</h2>
            <form method="POST" action="{{ route('staff.ticket-priorities.manage') }}" class="mt-4 flex flex-col gap-3 sm:flex-row sm:items-end">
                @csrf
                <label class="grid grow gap-1 text-sm text-slate-200">Name<input name="name" required maxlength="50" class="min-h-11 rounded-lg border border-slate-700 bg-slate-950 px-3 text-white"></label>
                <button class="min-h-11 rounded-lg bg-blue-600 px-5 font-semibold text-white hover:bg-blue-500">Add priority</button>
            </form>
        </section>
    @endif
    <section class="divide-y divide-slate-800 rounded-2xl border border-slate-800 bg-slate-900">
        @forelse ($priorities as $priority)
            <article class="grid gap-4 p-5 sm:grid-cols-[minmax(0,1fr)_auto]">
                <div><h2 class="font-semibold text-white">{{ $priority->name }}</h2><p class="mt-1 text-sm text-slate-400">{{ $counts->get($priority->getKey(), 0) }} linked tickets</p></div>
                @if ($writesEnabled)<div class="flex flex-wrap justify-end gap-2">
                    <details><summary class="flex min-h-11 cursor-pointer list-none items-center rounded-lg border border-slate-700 px-3">Edit</summary><form method="POST" action="{{ route('staff.ticket-priorities.manage') }}" class="mt-3 flex gap-2 rounded-xl border border-slate-700 bg-slate-950 p-3">@csrf<input type="hidden" name="id" value="{{ $priority->getKey() }}"><input name="name" value="{{ $priority->name }}" required maxlength="50" class="min-h-11 min-w-0 rounded-lg border border-slate-700 bg-slate-900 px-3"><button class="rounded-lg bg-blue-600 px-4">Save</button></form></details>
                    <form method="POST" action="{{ route('staff.ticket-priorities.destroy', $priority) }}" data-confirm="Delete {{ $priority->name }}?">@csrf @method('DELETE')<button class="min-h-11 rounded-lg border border-red-400/40 px-3 text-red-200">Delete</button></form>
                </div>@endif
            </article>
        @empty <p class="p-10 text-center text-slate-400">No ticket priorities found.</p> @endforelse
    </section>
</x-admin-layout>
