@php
    $isEstimate = $kind === 'estimates';
    $title = $isEstimate ? 'Estimates' : 'Proposals';
    $statuses = $isEstimate ? [1 => 'Draft', 2 => 'Sent', 3 => 'Declined', 4 => 'Accepted', 5 => 'Expired'] : [1 => 'Open', 2 => 'Declined', 3 => 'Accepted', 4 => 'Sent', 5 => 'Revised', 6 => 'Draft'];
    $indexRoute = $isEstimate ? 'client.sales.estimates.index' : 'client.sales.proposals.index';
    $showRoute = $isEstimate ? 'client.sales.estimates.show' : 'client.sales.proposals.show';
@endphp
<x-client-layout :title="$title" :heading="$title" :description="'Your '.strtolower($title).' and their current status.'">
    <nav class="flex flex-wrap gap-2" aria-label="{{ $title }} status">
        <a href="{{ route($indexRoute) }}" class="inline-flex min-h-11 items-center rounded-lg px-4 text-sm font-medium {{ $status === null ? 'bg-blue-600 text-white' : 'bg-slate-800 text-slate-200 hover:bg-slate-700' }}">All</a>
        @foreach ($statuses as $code => $label)
            @if (! $hideDraft || $label !== 'Draft')<a href="{{ route($indexRoute, ['status' => $code]) }}" class="inline-flex min-h-11 items-center rounded-lg px-4 text-sm font-medium {{ $status === $code ? 'bg-blue-600 text-white' : 'bg-slate-800 text-slate-200 hover:bg-slate-700' }}">{{ $label }}</a>@endif
        @endforeach
    </nav>
    <form method="GET" action="{{ $status === null ? route($indexRoute) : route($indexRoute, ['status' => $status]) }}" class="flex flex-wrap gap-3" role="search">
        <label for="sales-search" class="sr-only">Search {{ strtolower($title) }}</label>
        <input id="sales-search" name="q" value="{{ $search }}" maxlength="100" placeholder="Search {{ strtolower($title) }}" class="min-h-11 min-w-56 flex-1 rounded-lg border border-slate-700 bg-slate-900 px-4 text-sm text-white placeholder:text-slate-400 focus:border-blue-400 focus:outline-none">
        <button class="min-h-11 rounded-lg bg-blue-600 px-5 text-sm font-semibold text-white hover:bg-blue-500">Search</button>
    </form>
    <section class="overflow-hidden rounded-2xl border border-slate-800 bg-slate-900" aria-label="{{ $title }}">
        <div class="divide-y divide-slate-800">
            @forelse ($documents as $document)
                @php
                    $number = $isEstimate ? $presentation->estimateNumber($document, $padding) : $presentation->proposalNumber($document, $prefix, $padding);
                    $currency = ! $isEstimate && (int) $document->currency === 0 ? $baseCurrency : $document->currencyRecord;
                    $state = $isEstimate ? $presentation->estimateStatus($document->status) : $presentation->proposalStatus($document->status);
                @endphp
                <a href="{{ route($showRoute, $document) }}" class="flex min-h-20 flex-wrap items-center justify-between gap-4 p-5 hover:bg-slate-800/60 focus-visible:outline focus-visible:outline-2 focus-visible:outline-blue-400">
                    <span><span class="block font-semibold text-white">{{ $number }}@if (! $isEstimate && $document->subject) · {{ $document->subject }}@endif</span><span class="mt-1 block text-sm text-slate-400">{{ $document->date?->format('d M Y') }}@if ($isEstimate && $document->expirydate) · Expires {{ $document->expirydate->format('d M Y') }}@elseif (! $isEstimate && $document->open_till) · Open until {{ $document->open_till->format('d M Y') }}@endif</span></span>
                    <span class="flex flex-wrap items-center gap-3"><span class="text-sm font-medium text-white">{{ $presentation->money($currency, (string) ($document->total ?? '0.00'), $removeZeroDecimals) }}</span><span class="rounded-full border border-slate-600 px-3 py-1 text-sm text-slate-200">{{ $state }}</span></span>
                </a>
            @empty
                <p class="p-8 text-center text-sm text-slate-400">No {{ strtolower($title) }} found.</p>
            @endforelse
        </div>
        @if ($documents->hasPages())<div class="border-t border-slate-800 p-5">{{ $documents->links() }}</div>@endif
    </section>
</x-client-layout>
