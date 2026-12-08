<x-admin-layout
    title="Contract types"
    heading="Contract types"
    description="Organize contracts into reusable types while preserving existing contract references."
>
    @unless ($writesEnabled)
        <div class="rounded-xl border border-amber-400/30 bg-amber-400/10 px-4 py-3 text-sm leading-6 text-amber-100" role="note">
            Contract types are read-only until their Laravel write cutover is enabled.
        </div>
    @endunless

    @if ($writesEnabled)
        <section class="rounded-2xl border border-slate-800 bg-slate-900 p-5 sm:p-6" aria-labelledby="new-contract-type-title">
            <h2 id="new-contract-type-title" class="text-lg font-semibold text-white">Add contract type</h2>
            <form method="POST" action="{{ route('staff.contract-types.manage') }}" class="mt-5 flex flex-col gap-4 sm:flex-row sm:items-end">
                @csrf
                <div class="grow">
                    <label for="contract-type-name" class="text-sm font-medium text-slate-200">Name</label>
                    <input id="contract-type-name" name="name" value="{{ old('id') ? '' : old('name') }}" required class="mt-2 min-h-11 w-full rounded-lg border border-slate-700 bg-slate-950 px-3 text-white outline-none transition focus:border-blue-400 focus:ring-2 focus:ring-blue-400/30">
                    @error('name') <p class="mt-1 text-sm text-red-300">{{ $message }}</p> @enderror
                </div>
                <button type="submit" class="min-h-11 cursor-pointer rounded-lg bg-blue-600 px-5 font-semibold text-white transition hover:bg-blue-500 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white">Add contract type</button>
            </form>
        </section>
    @endif

    <section class="rounded-2xl border border-slate-800 bg-slate-900" aria-labelledby="contract-type-list-title">
        <div class="flex flex-col gap-4 border-b border-slate-800 p-5 sm:flex-row sm:items-end sm:justify-between sm:p-6">
            <div>
                <h2 id="contract-type-list-title" class="text-lg font-semibold text-white">Contract type list</h2>
                <p class="mt-1 text-sm text-slate-400">{{ $contractTypes->total() }} types</p>
            </div>
            <form method="GET" action="{{ route('staff.contract-types.index') }}" class="flex gap-2">
                <label for="contract-type-search" class="sr-only">Search contract types</label>
                <input id="contract-type-search" name="q" value="{{ $search }}" placeholder="Search name" class="min-h-11 min-w-0 rounded-lg border border-slate-700 bg-slate-950 px-3 text-white outline-none placeholder:text-slate-500 focus:border-blue-400 focus:ring-2 focus:ring-blue-400/30 sm:w-64">
                <button class="min-h-11 cursor-pointer rounded-lg border border-slate-700 px-4 font-medium text-slate-200 transition hover:bg-slate-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white">Search</button>
            </form>
        </div>

        <div class="divide-y divide-slate-800">
            @forelse ($contractTypes as $contractType)
                <article class="grid gap-4 p-5 sm:grid-cols-[minmax(0,1fr)_auto] sm:items-start">
                    <div class="min-w-0">
                        <h3 class="wrap-anywhere font-semibold text-white">{{ $contractType->name }}</h3>
                        <p class="mt-1 text-sm text-slate-400">{{ $contractCounts->get($contractType->getKey(), 0) }} linked contracts</p>
                    </div>
                    @if ($writesEnabled)
                        <div class="flex flex-wrap justify-end gap-2">
                            <details>
                                <summary class="flex min-h-11 cursor-pointer list-none items-center rounded-lg border border-slate-700 px-3 font-medium text-slate-200 transition hover:bg-slate-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white">Edit</summary>
                                <form method="POST" action="{{ route('staff.contract-types.manage') }}" class="mt-3 grid w-full gap-3 rounded-xl border border-slate-700 bg-slate-950 p-4 sm:w-80">
                                    @csrf
                                    <input type="hidden" name="id" value="{{ $contractType->getKey() }}">
                                    <label class="grid gap-1 text-sm">Name<input name="name" value="{{ $contractType->name }}" required class="min-h-11 rounded-lg border border-slate-700 bg-slate-900 px-3 text-white"></label>
                                    <button class="min-h-11 cursor-pointer rounded-lg bg-blue-600 px-4 font-semibold text-white transition hover:bg-blue-500">Save changes</button>
                                </form>
                            </details>
                            <form method="POST" action="{{ route('staff.contract-types.destroy', $contractType) }}" data-confirm="Delete {{ $contractType->name }}? This cannot be undone.">
                                @csrf
                                @method('DELETE')
                                <button class="min-h-11 cursor-pointer rounded-lg border border-red-400/40 px-3 font-medium text-red-200 transition hover:bg-red-400/10 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white">Delete</button>
                            </form>
                        </div>
                    @endif
                </article>
            @empty
                <p class="p-10 text-center text-slate-400">No contract types found.</p>
            @endforelse
        </div>

        @if ($contractTypes->hasPages())
            <div class="border-t border-slate-800 p-5">{{ $contractTypes->links() }}</div>
        @endif
    </section>
</x-admin-layout>
