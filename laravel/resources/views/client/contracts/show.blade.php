<x-client-layout :title="$contract->subject" :heading="$contract->subject" description="Agreement details shared with your company.">
    <a href="{{ route('client.contracts.index') }}" class="inline-flex min-h-11 items-center text-sm text-blue-300 hover:text-blue-200">← All contracts</a>
    <section class="grid gap-4 rounded-2xl border border-slate-800 bg-slate-900 p-5 sm:grid-cols-2" aria-label="Contract details">
        <div><dt class="text-sm text-slate-400">Company</dt><dd class="mt-1 font-medium">{{ $contract->customer?->company }}</dd></div>
        <div><dt class="text-sm text-slate-400">Status</dt><dd class="mt-1 font-medium">{{ $contract->signed || $contract->marked_as_signed ? 'Signed' : 'Unsigned' }}</dd></div>
        <div><dt class="text-sm text-slate-400">Contract number</dt><dd class="mt-1 font-medium">#{{ $contract->id }}</dd></div>
        <div><dt class="text-sm text-slate-400">Type</dt><dd class="mt-1 font-medium">{{ $contract->contractType?->name ?: '—' }}</dd></div>
        <div><dt class="text-sm text-slate-400">Start date</dt><dd class="mt-1 font-medium">{{ $contract->datestart?->format('d M Y') ?: '—' }}</dd></div>
        <div><dt class="text-sm text-slate-400">End date</dt><dd class="mt-1 font-medium">{{ $contract->dateend?->format('d M Y') ?: '—' }}</dd></div>
        @if ($contract->acceptance_date && $contract->signed)<div><dt class="text-sm text-slate-400">Signed date</dt><dd class="mt-1 font-medium">{{ $contract->acceptance_date->format('d M Y') }}</dd></div>@endif
        @if ((float) $contract->contract_value !== 0.0)<div><dt class="text-sm text-slate-400">Contract value</dt><dd class="mt-1 font-medium">{{ number_format((float) $contract->contract_value, 2) }}</dd></div>@endif
    </section>
    <section class="rounded-2xl border border-slate-800 bg-slate-900 p-5"><h2 class="text-lg font-semibold">Agreement</h2><div class="prose prose-invert mt-4 max-w-none break-words text-sm leading-6">{!! $safeContent !!}</div></section>
    @if ($attachments->isNotEmpty())<section class="rounded-2xl border border-slate-800 bg-slate-900 p-5"><h2 class="text-lg font-semibold">Shared files</h2><ul class="mt-4 grid gap-3">@foreach ($attachments as $attachment)<li>@if (in_array($attachment->id, $downloadableIds, true))<a class="inline-flex min-h-11 items-center text-sm text-blue-300 underline" href="{{ route('client.contracts.attachments.download', [$contract, $attachment->id]) }}">{{ $attachment->file_name }}</a>@else<span class="text-sm text-slate-400">{{ $attachment->file_name }} · File unavailable</span>@endif</li>@endforeach</ul></section>@endif
</x-client-layout>
