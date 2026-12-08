<x-client-layout title="Contracts" heading="Contracts" description="Agreements shared with your company.">
    <form method="GET" action="{{ route('client.contracts.index') }}" class="flex flex-wrap gap-3" role="search">
        <label for="contract-search" class="sr-only">Search contracts</label>
        <input id="contract-search" name="q" value="{{ $search }}" maxlength="100" placeholder="Search contracts" class="min-h-11 min-w-56 flex-1 rounded-lg border border-slate-700 bg-slate-900 px-4 text-sm text-white placeholder:text-slate-400 focus:border-blue-400 focus:outline-none">
        <button class="min-h-11 rounded-lg bg-blue-600 px-5 text-sm font-semibold text-white hover:bg-blue-500">Search</button>
    </form>
    <section class="overflow-hidden rounded-2xl border border-slate-800 bg-slate-900" aria-label="Contracts">
        <div class="divide-y divide-slate-800">
            @forelse ($contracts as $contract)
                <a href="{{ route('client.contracts.show', $contract) }}" class="flex min-h-20 flex-wrap items-center justify-between gap-4 p-5 hover:bg-slate-800/60 focus-visible:outline focus-visible:outline-2 focus-visible:outline-blue-400">
                    <span><span class="block font-semibold text-white">{{ $contract->subject }}</span><span class="mt-1 block text-sm text-slate-400">{{ $contract->contractType?->name ?: 'Contract' }} · #{{ $contract->id }}</span></span>
                    <span class="flex flex-wrap items-center gap-3 text-sm"><span class="text-slate-300">{{ $contract->datestart?->format('d M Y') ?: 'No start date' }}@if ($contract->dateend) – {{ $contract->dateend->format('d M Y') }}@endif</span><span class="rounded-full border border-slate-600 px-3 py-1 text-slate-200">{{ $contract->signed || $contract->marked_as_signed ? 'Signed' : 'Unsigned' }}</span></span>
                </a>
            @empty
                <p class="p-8 text-center text-sm text-slate-400">No contracts found.</p>
            @endforelse
        </div>
        @if ($contracts->hasPages())<div class="border-t border-slate-800 p-5">{{ $contracts->links() }}</div>@endif
    </section>
</x-client-layout>
