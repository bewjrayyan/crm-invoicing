<x-admin-layout
    title="Currencies"
    heading="Currencies"
    description="Manage ISO codes, symbols, separators, and the base currency used by sales records."
>
    @unless ($writesEnabled)
        <div class="rounded-xl border border-amber-400/30 bg-amber-400/10 px-4 py-3 text-sm leading-6 text-amber-100" role="note">
            Currency data is read-only. Enable the Laravel write cutover only after CodeIgniter stops owning this domain.
        </div>
    @endunless

    @if ($writesEnabled)
        <section class="rounded-2xl border border-slate-800 bg-slate-900 p-5 sm:p-6" aria-labelledby="new-currency-title">
            <h2 id="new-currency-title" class="text-lg font-semibold text-white">Add currency</h2>
            <form method="POST" action="{{ route('staff.currencies.manage') }}" class="mt-5 grid gap-4 md:grid-cols-2 xl:grid-cols-6">
                @csrf
                <div>
                    <label for="currency-name" class="text-sm font-medium text-slate-200">ISO code</label>
                    <input id="currency-name" name="name" value="{{ old('currencyid') ? '' : old('name') }}" maxlength="3" required class="mt-2 min-h-11 w-full rounded-lg border border-slate-700 bg-slate-950 px-3 text-white uppercase outline-none transition focus:border-blue-400 focus:ring-2 focus:ring-blue-400/30">
                    @error('name') <p class="mt-1 text-sm text-red-300">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="currency-symbol" class="text-sm font-medium text-slate-200">Symbol</label>
                    <input id="currency-symbol" name="symbol" value="{{ old('currencyid') ? '' : old('symbol') }}" maxlength="10" required class="mt-2 min-h-11 w-full rounded-lg border border-slate-700 bg-slate-950 px-3 text-white outline-none transition focus:border-blue-400 focus:ring-2 focus:ring-blue-400/30">
                </div>
                <div>
                    <label for="currency-decimal" class="text-sm font-medium text-slate-200">Decimal separator</label>
                    <select id="currency-decimal" name="decimal_separator" required class="mt-2 min-h-11 w-full rounded-lg border border-slate-700 bg-slate-950 px-3 text-white outline-none focus:border-blue-400 focus:ring-2 focus:ring-blue-400/30">
                        <option value="." @selected(old('decimal_separator', '.') === '.')>.</option>
                        <option value="," @selected(old('decimal_separator') === ',')>,</option>
                    </select>
                </div>
                <div>
                    <label for="currency-thousands" class="text-sm font-medium text-slate-200">Thousands separator</label>
                    <select id="currency-thousands" name="thousand_separator" class="mt-2 min-h-11 w-full rounded-lg border border-slate-700 bg-slate-950 px-3 text-white outline-none focus:border-blue-400 focus:ring-2 focus:ring-blue-400/30">
                        @foreach ([',' => 'Comma', '.' => 'Period', "'" => 'Apostrophe', '' => 'None', ' ' => 'Space'] as $value => $label)
                            <option value="{{ $value }}" @selected(old('thousand_separator', ',') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="currency-placement" class="text-sm font-medium text-slate-200">Placement</label>
                    <select id="currency-placement" name="placement" required class="mt-2 min-h-11 w-full rounded-lg border border-slate-700 bg-slate-950 px-3 text-white outline-none focus:border-blue-400 focus:ring-2 focus:ring-blue-400/30">
                        <option value="before" @selected(old('placement', 'before') === 'before')>Before amount</option>
                        <option value="after" @selected(old('placement') === 'after')>After amount</option>
                    </select>
                </div>
                <div class="flex items-end">
                    <button type="submit" class="min-h-11 w-full cursor-pointer rounded-lg bg-blue-600 px-4 font-semibold text-white transition hover:bg-blue-500 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white">Add currency</button>
                </div>
            </form>
        </section>
    @endif

    <section class="rounded-2xl border border-slate-800 bg-slate-900" aria-labelledby="currency-list-title">
        <div class="flex flex-col gap-4 border-b border-slate-800 p-5 sm:flex-row sm:items-end sm:justify-between sm:p-6">
            <div>
                <h2 id="currency-list-title" class="text-lg font-semibold text-white">Currency list</h2>
                <p class="mt-1 text-sm text-slate-400">{{ $currencies->total() }} currencies</p>
            </div>
            <form method="GET" action="{{ route('staff.currencies.index') }}" class="flex gap-2">
                <label for="currency-search" class="sr-only">Search currencies</label>
                <input id="currency-search" name="q" value="{{ $search }}" placeholder="Search code or symbol" class="min-h-11 min-w-0 rounded-lg border border-slate-700 bg-slate-950 px-3 text-white outline-none placeholder:text-slate-500 focus:border-blue-400 focus:ring-2 focus:ring-blue-400/30 sm:w-64">
                <button class="min-h-11 cursor-pointer rounded-lg border border-slate-700 px-4 font-medium text-slate-200 transition hover:bg-slate-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white">Search</button>
            </form>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full min-w-3xl text-left text-sm">
                <thead class="bg-slate-950/60 text-xs uppercase tracking-wider text-slate-400">
                    <tr>
                        <th scope="col" class="px-5 py-3">Code</th>
                        <th scope="col" class="px-5 py-3">Symbol</th>
                        <th scope="col" class="px-5 py-3">Number format</th>
                        <th scope="col" class="px-5 py-3 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-800">
                    @forelse ($currencies as $currency)
                        <tr>
                            <td class="px-5 py-4 font-semibold text-white">
                                {{ $currency->name }}
                                @if ($currency->isdefault)
                                    <span class="ml-2 rounded-full bg-blue-400/15 px-2 py-1 text-xs font-medium text-blue-200">Base</span>
                                @endif
                            </td>
                            <td class="px-5 py-4 text-slate-300">{{ $currency->symbol }}</td>
                            <td class="px-5 py-4 text-slate-300">
                                Decimal {{ $currency->decimal_separator ?: 'none' }} · Thousands {{ $currency->thousand_separator === ' ' ? 'space' : ($currency->thousand_separator ?: 'none') }} · {{ ucfirst($currency->placement ?: 'before') }}
                            </td>
                            <td class="px-5 py-4">
                                <div class="flex justify-end gap-2">
                                    @if ($writesEnabled && ! $currency->isdefault)
                                        <form method="POST" action="{{ route('staff.currencies.make-base', $currency) }}" data-confirm="Make {{ $currency->name }} the base currency?">
                                            @csrf
                                            <button class="min-h-11 cursor-pointer rounded-lg border border-slate-700 px-3 font-medium text-slate-200 transition hover:bg-slate-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white">Make base</button>
                                        </form>
                                    @endif
                                    @if ($writesEnabled)
                                        <details class="relative">
                                            <summary class="flex min-h-11 cursor-pointer list-none items-center rounded-lg border border-slate-700 px-3 font-medium text-slate-200 transition hover:bg-slate-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white">Edit</summary>
                                            <div class="mt-2 w-80 rounded-xl border border-slate-700 bg-slate-900 p-4">
                                                <form method="POST" action="{{ route('staff.currencies.manage') }}" class="grid gap-3">
                                                    @csrf
                                                    <input type="hidden" name="currencyid" value="{{ $currency->getKey() }}">
                                                    <label class="grid gap-1 text-sm">ISO code<input name="name" value="{{ $currency->name }}" maxlength="3" required class="min-h-11 rounded-lg border border-slate-700 bg-slate-950 px-3 text-white"></label>
                                                    <label class="grid gap-1 text-sm">Symbol<input name="symbol" value="{{ $currency->symbol }}" maxlength="10" required class="min-h-11 rounded-lg border border-slate-700 bg-slate-950 px-3 text-white"></label>
                                                    <label class="grid gap-1 text-sm">Decimal separator<select name="decimal_separator" class="min-h-11 rounded-lg border border-slate-700 bg-slate-950 px-3 text-white"><option value="." @selected($currency->decimal_separator === '.')>.</option><option value="," @selected($currency->decimal_separator === ',')>,</option></select></label>
                                                    <label class="grid gap-1 text-sm">Thousands separator<select name="thousand_separator" class="min-h-11 rounded-lg border border-slate-700 bg-slate-950 px-3 text-white">@foreach ([',' => 'Comma', '.' => 'Period', "'" => 'Apostrophe', '' => 'None', ' ' => 'Space'] as $value => $label)<option value="{{ $value }}" @selected($currency->thousand_separator === $value)>{{ $label }}</option>@endforeach</select></label>
                                                    <label class="grid gap-1 text-sm">Placement<select name="placement" class="min-h-11 rounded-lg border border-slate-700 bg-slate-950 px-3 text-white"><option value="before" @selected($currency->placement === 'before')>Before amount</option><option value="after" @selected($currency->placement === 'after')>After amount</option></select></label>
                                                    <button class="min-h-11 cursor-pointer rounded-lg bg-blue-600 px-4 font-semibold text-white hover:bg-blue-500">Save changes</button>
                                                </form>
                                            </div>
                                        </details>
                                        <form method="POST" action="{{ route('staff.currencies.destroy', $currency) }}" data-confirm="Delete {{ $currency->name }}? This cannot be undone.">
                                            @csrf
                                            @method('DELETE')
                                            <button class="min-h-11 cursor-pointer rounded-lg border border-red-400/40 px-3 font-medium text-red-200 transition hover:bg-red-400/10 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white">Delete</button>
                                        </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="px-5 py-10 text-center text-slate-400">No currencies found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($currencies->hasPages())
            <div class="border-t border-slate-800 p-5">{{ $currencies->links() }}</div>
        @endif
    </section>
</x-admin-layout>
