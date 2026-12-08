<x-admin-layout title="Ticket statuses" heading="Ticket statuses" description="Manage ticket workflow labels, colors, and display order.">
    @include('admin.ticket-setup.partials.tabs')
    @unless ($writesEnabled)<div class="rounded-xl border border-amber-400/30 bg-amber-400/10 px-4 py-3 text-sm text-amber-100" role="note">Ticket statuses are read-only until their Laravel write cutover is enabled.</div>@endunless
    @if ($writesEnabled)
        <section class="rounded-2xl border border-slate-800 bg-slate-900 p-5 sm:p-6">
            <h2 class="text-lg font-semibold text-white">Add status</h2>
            <form method="POST" action="{{ route('staff.ticket-statuses.manage') }}" class="mt-4 grid gap-3 sm:grid-cols-[1fr_auto_auto_auto] sm:items-end">
                @csrf
                <label class="grid gap-1 text-sm">Name<input name="name" required maxlength="50" class="min-h-11 rounded-lg border border-slate-700 bg-slate-950 px-3"></label>
                <label class="grid gap-1 text-sm">Color<input type="color" name="statuscolor" value="#3b82f6" class="h-11 w-20 rounded-lg border border-slate-700 bg-slate-950 p-1"></label>
                <label class="grid gap-1 text-sm">Order<input type="number" name="statusorder" min="0" class="min-h-11 w-24 rounded-lg border border-slate-700 bg-slate-950 px-3"></label>
                <button class="min-h-11 rounded-lg bg-blue-600 px-5 font-semibold">Add status</button>
            </form>
        </section>
    @endif
    <section class="divide-y divide-slate-800 rounded-2xl border border-slate-800 bg-slate-900">
        @forelse ($statuses as $status)
            <article class="grid gap-4 p-5 sm:grid-cols-[minmax(0,1fr)_auto]">
                <div class="flex gap-3"><span class="mt-1 size-4 shrink-0 rounded-full border border-white/20" style="background-color: {{ $status->statuscolor ?: '#64748b' }}"></span><div><h2 class="font-semibold text-white">{{ $status->name }} @if ($status->isdefault)<span class="ml-2 rounded-full bg-blue-400/10 px-2 py-1 text-xs text-blue-200">Default</span>@endif</h2><p class="mt-1 text-sm text-slate-400">Order {{ $status->statusorder ?? '—' }} · {{ $counts->get($status->getKey(), 0) }} linked tickets</p></div></div>
                @if ($writesEnabled)<div class="flex flex-wrap justify-end gap-2">
                    <details><summary class="flex min-h-11 cursor-pointer list-none items-center rounded-lg border border-slate-700 px-3">Edit</summary><form method="POST" action="{{ route('staff.ticket-statuses.manage') }}" class="mt-3 grid gap-2 rounded-xl border border-slate-700 bg-slate-950 p-3 sm:w-80">@csrf<input type="hidden" name="id" value="{{ $status->getKey() }}"><input name="name" value="{{ $status->name }}" required maxlength="50" class="min-h-11 rounded-lg border border-slate-700 bg-slate-900 px-3"><input type="color" name="statuscolor" value="{{ $status->statuscolor ?: '#64748b' }}" class="h-11 rounded-lg border border-slate-700 bg-slate-900 p-1"><input type="number" name="statusorder" value="{{ $status->statusorder }}" min="0" class="min-h-11 rounded-lg border border-slate-700 bg-slate-900 px-3"><button class="min-h-11 rounded-lg bg-blue-600 px-4">Save</button></form></details>
                    @unless ($status->isdefault)<form method="POST" action="{{ route('staff.ticket-statuses.destroy', $status) }}" data-confirm="Delete {{ $status->name }}?">@csrf @method('DELETE')<button class="min-h-11 rounded-lg border border-red-400/40 px-3 text-red-200">Delete</button></form>@endunless
                </div>@endif
            </article>
        @empty <p class="p-10 text-center text-slate-400">No ticket statuses found.</p> @endforelse
    </section>
</x-admin-layout>
