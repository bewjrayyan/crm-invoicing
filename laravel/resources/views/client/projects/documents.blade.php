@php
    $title = ucfirst($kind);
@endphp
<x-client-layout :title="$project->name.' '.$title" :heading="$project->name.' '.$title" :description="$title.' associated with this project.'">
    <a href="{{ route('client.projects.show', $project) }}" class="inline-flex min-h-11 items-center text-sm text-blue-300 hover:text-blue-200">← Project overview</a>
    <section class="overflow-hidden rounded-2xl border border-slate-800 bg-slate-900" aria-label="Project {{ $title }}">
        <div class="divide-y divide-slate-800">
            @forelse ($documents as $document)
                @php
                    $number = match ($kind) {
                        'invoices' => $invoicePresentation->number($document, $padding),
                        'estimates' => $salesPresentation->estimateNumber($document, $padding),
                        'proposals' => $salesPresentation->proposalNumber($document, $proposalPrefix, $padding),
                        default => $document->subject,
                    };
                    $status = match ($kind) {
                        'invoices' => $invoicePresentation->statusLabel($document),
                        'estimates' => $salesPresentation->estimateStatus((int) $document->status),
                        'proposals' => $salesPresentation->proposalStatus((int) $document->status),
                        default => $document->signed || $document->marked_as_signed ? 'Signed' : 'Unsigned',
                    };
                    $url = match ($kind) {
                        'invoices' => route('client.invoices.show', $document),
                        'estimates' => route('client.sales.estimates.show', $document),
                        'proposals' => route('client.sales.proposals.show', $document),
                        default => route('client.contracts.show', $document),
                    };
                @endphp
                <a href="{{ $url }}" class="flex min-h-20 flex-wrap items-center justify-between gap-4 p-5 hover:bg-slate-800/60 focus-visible:outline focus-visible:outline-2 focus-visible:outline-blue-400">
                    <span><span class="block font-semibold text-white">{{ $number }}@if ($kind === 'proposals' && $document->subject) · {{ $document->subject }}@endif</span><span class="mt-1 block text-sm text-slate-400">{{ ($kind === 'contracts' ? $document->datestart : $document->date)?->format('d M Y') ?: 'No date' }}</span></span>
                    <span class="flex flex-wrap items-center gap-3 text-sm">@if ($kind !== 'contracts')<span class="font-medium text-white">{{ $kind === 'invoices' ? $invoicePresentation->money($document, (string) $document->total, $removeZeroDecimals) : $salesPresentation->money($kind === 'proposals' && (int) $document->currency === 0 ? $baseCurrency : $document->currencyRecord, (string) $document->total, $removeZeroDecimals) }}</span>@endif<span class="rounded-full border border-slate-600 px-3 py-1 text-slate-200">{{ $status }}</span></span>
                </a>
            @empty
                <p class="p-8 text-center text-sm text-slate-400">No {{ $kind }} found.</p>
            @endforelse
        </div>
        @if ($documents->hasPages())<div class="border-t border-slate-800 p-5">{{ $documents->links() }}</div>@endif
    </section>
</x-client-layout>
