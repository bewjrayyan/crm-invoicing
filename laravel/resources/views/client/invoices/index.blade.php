<x-client-layout title="Invoices" heading="Invoices" description="Your invoices and payment history.">
    <nav class="flex flex-wrap gap-2" aria-label="Invoice status">
        @foreach ([null => 'All', 1 => 'Unpaid', 2 => 'Paid', 3 => 'Partially paid', 4 => 'Overdue', 5 => 'Cancelled', 6 => 'Draft'] as $value => $label)
            @if ($value !== 6 || ! $hideDraft)
                <a href="{{ $value === null ? route('client.invoices.index') : route('client.invoices.index', ['status' => $value]) }}" class="inline-flex min-h-11 items-center rounded-lg px-4 text-sm font-medium focus-visible:outline focus-visible:outline-2 focus-visible:outline-blue-400 {{ $currentStatus === $value ? 'bg-blue-600 text-white' : 'bg-slate-800 text-slate-200 hover:bg-slate-700' }}">{{ $label }}</a>
            @endif
        @endforeach
    </nav>
    <section class="overflow-hidden rounded-2xl border border-slate-800 bg-slate-900" aria-label="Invoices">
        <div class="divide-y divide-slate-800">
            @forelse ($invoices as $invoice)
                <a href="{{ route('client.invoices.show', $invoice) }}" class="flex min-h-20 flex-wrap items-center justify-between gap-4 p-5 hover:bg-slate-800/60 focus-visible:outline focus-visible:outline-2 focus-visible:outline-blue-400">
                    <span><span class="block font-semibold text-white">{{ $presentation->number($invoice, $padding) }}</span><span class="mt-1 block text-sm text-slate-400">{{ $invoice->date?->format('d M Y') }}@if ($invoice->duedate) · Due {{ $invoice->duedate->format('d M Y') }}@endif</span></span>
                    <span class="flex flex-wrap items-center gap-3"><span class="text-sm font-medium text-white">{{ $presentation->money($invoice, (string) $invoice->total, $removeZeroDecimals) }}</span><span class="rounded-full border border-slate-600 px-3 py-1 text-sm text-slate-200">{{ $presentation->statusLabel($invoice) }}</span></span>
                </a>
            @empty
                <p class="p-8 text-center text-slate-400">No invoices found.</p>
            @endforelse
        </div>
        @if ($invoices->hasPages())<div class="border-t border-slate-800 p-5">{{ $invoices->links() }}</div>@endif
    </section>
</x-client-layout>
