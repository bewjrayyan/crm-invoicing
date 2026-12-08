<x-admin-layout
    title="Taxes"
    heading="Taxes"
    description="Maintain the tax names and rates available to sales and expense records."
>
    @unless ($writesEnabled)
        <div class="rounded-xl border border-amber-400/30 bg-amber-400/10 px-4 py-3 text-sm leading-6 text-amber-100" role="note">
            Tax data is read-only. Enable the Laravel write cutover only after CodeIgniter stops owning this domain.
        </div>
    @endunless

    @if ($writesEnabled)
        <section class="rounded-2xl border border-slate-800 bg-slate-900 p-5 sm:p-6" aria-labelledby="new-tax-title">
            <h2 id="new-tax-title" class="text-lg font-semibold text-white">Add tax</h2>
            <form method="POST" action="{{ route('staff.taxes.manage') }}" class="mt-5 grid gap-4 md:grid-cols-[minmax(0,1fr)_minmax(0,220px)_auto]">
                @csrf
                <div>
                    <label for="tax-name" class="text-sm font-medium text-slate-200">Tax name</label>
                    <input id="tax-name" name="name" value="{{ old('taxid') ? '' : old('name') }}" maxlength="100" required class="mt-2 min-h-11 w-full rounded-lg border border-slate-700 bg-slate-950 px-3 text-white outline-none transition focus:border-blue-400 focus:ring-2 focus:ring-blue-400/30">
                    @error('name') <p class="mt-1 text-sm text-red-300">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="tax-rate" class="text-sm font-medium text-slate-200">Rate (%)</label>
                    <input id="tax-rate" name="taxrate" value="{{ old('taxid') ? '' : old('taxrate') }}" inputmode="decimal" required class="mt-2 min-h-11 w-full rounded-lg border border-slate-700 bg-slate-950 px-3 text-white outline-none transition focus:border-blue-400 focus:ring-2 focus:ring-blue-400/30">
                    @error('taxrate') <p class="mt-1 text-sm text-red-300">{{ $message }}</p> @enderror
                </div>
                <div class="flex items-end">
                    <button type="submit" class="min-h-11 w-full cursor-pointer rounded-lg bg-blue-600 px-5 font-semibold text-white transition hover:bg-blue-500 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white">Add tax</button>
                </div>
            </form>
        </section>
    @endif

    <section class="rounded-2xl border border-slate-800 bg-slate-900" aria-labelledby="tax-list-title">
        <div class="flex flex-col gap-4 border-b border-slate-800 p-5 sm:flex-row sm:items-end sm:justify-between sm:p-6">
            <div>
                <h2 id="tax-list-title" class="text-lg font-semibold text-white">Tax list</h2>
                <p class="mt-1 text-sm text-slate-400">{{ $taxes->total() }} taxes</p>
            </div>
            <form method="GET" action="{{ route('staff.taxes.index') }}" class="flex gap-2">
                <label for="tax-search" class="sr-only">Search taxes</label>
                <input id="tax-search" name="q" value="{{ $search }}" placeholder="Search tax name" class="min-h-11 min-w-0 rounded-lg border border-slate-700 bg-slate-950 px-3 text-white outline-none placeholder:text-slate-500 focus:border-blue-400 focus:ring-2 focus:ring-blue-400/30 sm:w-64">
                <button class="min-h-11 cursor-pointer rounded-lg border border-slate-700 px-4 font-medium text-slate-200 transition hover:bg-slate-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white">Search</button>
            </form>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full min-w-2xl text-left text-sm">
                <thead class="bg-slate-950/60 text-xs uppercase tracking-wider text-slate-400">
                    <tr>
                        <th scope="col" class="px-5 py-3">ID</th>
                        <th scope="col" class="px-5 py-3">Name</th>
                        <th scope="col" class="px-5 py-3">Rate</th>
                        <th scope="col" class="px-5 py-3 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-800">
                    @forelse ($taxes as $tax)
                        <tr>
                            <td class="px-5 py-4 text-slate-400">{{ $tax->getKey() }}</td>
                            <td class="px-5 py-4 font-semibold text-white">{{ $tax->name }}</td>
                            <td class="px-5 py-4 text-slate-300">{{ $tax->taxrate }}%</td>
                            <td class="px-5 py-4">
                                @if ($writesEnabled)
                                    <div class="flex justify-end gap-2">
                                        <details class="relative">
                                            <summary class="flex min-h-11 cursor-pointer list-none items-center rounded-lg border border-slate-700 px-3 font-medium text-slate-200 transition hover:bg-slate-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white">Edit</summary>
                                            <div class="mt-2 w-80 rounded-xl border border-slate-700 bg-slate-900 p-4">
                                                <form method="POST" action="{{ route('staff.taxes.manage') }}" class="grid gap-3">
                                                    @csrf
                                                    <input type="hidden" name="taxid" value="{{ $tax->getKey() }}">
                                                    <label class="grid gap-1 text-sm">Tax name<input name="name" value="{{ $tax->name }}" maxlength="100" required class="min-h-11 rounded-lg border border-slate-700 bg-slate-950 px-3 text-white"></label>
                                                    <label class="grid gap-1 text-sm">Rate (%)<input name="taxrate" value="{{ $tax->taxrate }}" inputmode="decimal" required class="min-h-11 rounded-lg border border-slate-700 bg-slate-950 px-3 text-white"></label>
                                                    <button class="min-h-11 cursor-pointer rounded-lg bg-blue-600 px-4 font-semibold text-white transition hover:bg-blue-500">Save changes</button>
                                                </form>
                                            </div>
                                        </details>
                                        <form method="POST" action="{{ route('staff.taxes.destroy', $tax) }}" data-confirm="Delete {{ $tax->name }}? This cannot be undone.">
                                            @csrf
                                            @method('DELETE')
                                            <button class="min-h-11 cursor-pointer rounded-lg border border-red-400/40 px-3 font-medium text-red-200 transition hover:bg-red-400/10 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white">Delete</button>
                                        </form>
                                    </div>
                                @else
                                    <span class="block text-right text-slate-500">Read-only</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="px-5 py-10 text-center text-slate-400">No taxes found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($taxes->hasPages())
            <div class="border-t border-slate-800 p-5">{{ $taxes->links() }}</div>
        @endif
    </section>
</x-admin-layout>
