@php
    $paymentMode ??= null;
    $input = 'min-h-11 rounded-lg border border-slate-700 bg-slate-950 px-3 text-white outline-none focus:border-blue-400 focus:ring-2 focus:ring-blue-400/30';
@endphp

<form method="POST" action="{{ route('staff.payment-modes.manage') }}" class="grid gap-4">
    @csrf
    @if ($paymentMode)
        <input type="hidden" name="paymentmodeid" value="{{ $paymentMode->getKey() }}">
    @endif
    <label class="grid gap-1 text-sm font-medium text-slate-200">
        Name
        <input name="name" value="{{ $paymentMode?->name }}" required maxlength="100" class="{{ $input }}">
    </label>
    <label class="grid gap-1 text-sm font-medium text-slate-200">
        Description
        <textarea name="description" rows="4" maxlength="65535" class="rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-white outline-none focus:border-blue-400 focus:ring-2 focus:ring-blue-400/30">{{ $paymentMode?->descriptionForEditing() }}</textarea>
    </label>
    <div class="grid gap-2 sm:grid-cols-2">
        @foreach ([
            'active' => 'Active',
            'show_on_pdf' => 'Show description on invoice PDF',
            'selected_by_default' => 'Selected by default on invoices',
            'invoices_only' => 'Invoices only',
            'expenses_only' => 'Expenses only',
        ] as $field => $label)
            <label class="flex min-h-11 items-center gap-3 text-sm text-slate-200">
                <input type="checkbox" name="{{ $field }}" value="1" @checked($paymentMode ? $paymentMode->{$field} : $field === 'active') class="size-4 rounded border-slate-600 bg-slate-950 text-blue-600">
                {{ $label }}
            </label>
        @endforeach
    </div>
    <p class="text-xs leading-5 text-slate-400">Invoices only and Expenses only are mutually exclusive.</p>
    <button class="min-h-11 cursor-pointer justify-self-start rounded-lg bg-blue-600 px-5 font-semibold text-white transition hover:bg-blue-500">
        {{ $paymentMode ? 'Save changes' : 'Add payment mode' }}
    </button>
</form>
