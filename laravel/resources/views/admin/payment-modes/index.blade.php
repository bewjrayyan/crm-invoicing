<x-admin-layout
    title="Payment modes"
    heading="Payment modes"
    description="Configure offline methods used when recording invoice payments and expenses. Online gateways remain managed by their gateway integrations."
>
    <div class="rounded-xl border border-blue-400/30 bg-blue-400/10 px-4 py-3 text-sm leading-6 text-blue-100" role="note">
        Payment modes shown here are offline methods. Deactivation keeps historical records intact.
    </div>

    @unless ($writesEnabled)
        <div class="rounded-xl border border-amber-400/30 bg-amber-400/10 px-4 py-3 text-sm leading-6 text-amber-100" role="note">
            Payment modes are read-only until their Laravel write cutover is enabled.
        </div>
    @endunless

    @if ($writesEnabled)
        <section class="rounded-2xl border border-slate-800 bg-slate-900 p-5 sm:p-6" aria-labelledby="new-payment-mode-title">
            <h2 id="new-payment-mode-title" class="text-lg font-semibold text-white">Add payment mode</h2>
            <div class="mt-5 max-w-3xl">@include('admin.payment-modes.partials.form')</div>
        </section>
    @endif

    <section class="rounded-2xl border border-slate-800 bg-slate-900" aria-labelledby="payment-mode-list-title">
        <div class="flex flex-col gap-4 border-b border-slate-800 p-5 sm:flex-row sm:items-end sm:justify-between sm:p-6">
            <div>
                <h2 id="payment-mode-list-title" class="text-lg font-semibold text-white">Offline payment modes</h2>
                <p class="mt-1 text-sm text-slate-400">{{ $paymentModes->total() }} modes</p>
            </div>
            <form method="GET" action="{{ route('staff.payment-modes.index') }}" class="flex gap-2">
                <label for="payment-mode-search" class="sr-only">Search payment modes</label>
                <input id="payment-mode-search" name="q" value="{{ $search }}" placeholder="Search name" class="min-h-11 min-w-0 rounded-lg border border-slate-700 bg-slate-950 px-3 text-white outline-none sm:w-64">
                <button class="min-h-11 cursor-pointer rounded-lg border border-slate-700 px-4 font-medium text-slate-200 hover:bg-slate-800">Search</button>
            </form>
        </div>

        <div class="divide-y divide-slate-800">
            @forelse ($paymentModes as $paymentMode)
                <article class="grid gap-4 p-5 lg:grid-cols-[minmax(0,1fr)_auto] lg:items-start">
                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-2">
                            <h3 class="font-semibold text-white">{{ $paymentMode->name }}</h3>
                            <span @class([
                                'rounded-full px-2 py-1 text-xs',
                                'bg-emerald-400/10 text-emerald-200' => $paymentMode->active,
                                'bg-slate-800 text-slate-300' => ! $paymentMode->active,
                            ])>{{ $paymentMode->active ? 'Active' : 'Inactive' }}</span>
                        </div>
                        @if ($paymentMode->description)
                            <p class="mt-2 whitespace-pre-line break-words text-sm leading-6 text-slate-300">{{ $paymentMode->descriptionForEditing() }}</p>
                        @endif
                        <p class="mt-2 text-xs text-slate-400">
                            {{ $invoiceCounts->get((string) $paymentMode->getKey(), 0) }} payments ·
                            {{ $expenseCounts->get((string) $paymentMode->getKey(), 0) }} expenses
                            @if ($paymentMode->invoices_only) · Invoices only @endif
                            @if ($paymentMode->expenses_only) · Expenses only @endif
                        </p>
                    </div>
                    @if ($writesEnabled)
                        <div class="flex flex-wrap justify-end gap-2">
                            <form method="POST" action="{{ route('staff.payment-modes.set-active', $paymentMode) }}">
                                @csrf
                                <input type="hidden" name="active" value="{{ $paymentMode->active ? 0 : 1 }}">
                                <button class="min-h-11 cursor-pointer rounded-lg border border-slate-700 px-3 font-medium text-slate-200 hover:bg-slate-800">{{ $paymentMode->active ? 'Deactivate' : 'Activate' }}</button>
                            </form>
                            <details class="w-full sm:w-auto">
                                <summary class="flex min-h-11 cursor-pointer list-none items-center justify-center rounded-lg border border-slate-700 px-3 font-medium text-slate-200 hover:bg-slate-800">Edit</summary>
                                <div class="mt-3 rounded-xl border border-slate-700 bg-slate-950 p-4 sm:w-[36rem]">
                                    @include('admin.payment-modes.partials.form', ['paymentMode' => $paymentMode])
                                </div>
                            </details>
                            <form method="POST" action="{{ route('staff.payment-modes.destroy', $paymentMode) }}" data-confirm="Delete {{ $paymentMode->name }}? This cannot be undone.">
                                @csrf
                                @method('DELETE')
                                <button class="min-h-11 cursor-pointer rounded-lg border border-red-400/40 px-3 font-medium text-red-200 hover:bg-red-400/10">Delete</button>
                            </form>
                        </div>
                    @endif
                </article>
            @empty
                <p class="p-10 text-center text-slate-400">No payment modes found.</p>
            @endforelse
        </div>

        @if ($paymentModes->hasPages())
            <div class="border-t border-slate-800 p-5">{{ $paymentModes->links() }}</div>
        @endif
    </section>
</x-admin-layout>
