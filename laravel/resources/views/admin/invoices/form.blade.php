<x-admin-layout :title="$invoice ? 'Edit invoice draft' : 'New invoice'" :heading="$invoice ? 'Edit invoice draft' : 'New invoice'" description="Customer, items, taxes and totals follow the legacy invoice schema.">
    <a class="mc-customer-back" href="{{ $invoice ? route('staff.invoices.show', $invoice) : route('staff.invoices.index') }}">← Invoices</a>
    <section class="mc-widget mc-customer-panel">
        @if ($errors->any())<div class="mc-alert mc-alert-error" role="alert"><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
        <form method="POST" action="{{ $invoice ? route('staff.invoices.update', $invoice) : route('staff.invoices.store') }}" class="mc-customer-form">
            @csrf
            @if ($invoice)@method('PUT')@endif
            @php
                $savedItems = $invoice?->items?->map(fn ($row) => [
                    'description' => $row->description,
                    'long_description' => preg_replace('/<br\s*\/?\s*>/i', "\n", (string) $row->long_description),
                    'qty' => $row->qty,
                    'rate' => $row->rate,
                    'unit' => $row->unit,
                    'tax_ids' => $taxes->filter(fn ($tax) => $row->taxes->contains(fn ($itemTax) => $itemTax->taxname === $tax->name && (float) $itemTax->taxrate === (float) $tax->taxrate))->pluck('id')->all(),
                ])->all() ?? [];
                $formItems = old('items', $savedItems ?: [['description' => '', 'qty' => '1', 'rate' => '0']]);
                $allowedModes = $invoice?->allowed_payment_modes ? @unserialize($invoice->allowed_payment_modes, ['allowed_classes' => false]) : [];
                $allowedModes = is_array($allowedModes) ? $allowedModes : [];
                if (!$invoice) $allowedModes = $paymentModes->where('selected_by_default', true)->pluck('id')->all();
            @endphp
            <div class="mc-customer-form-grid">
                <div class="mc-form-field"><label for="invoice-client">Customer</label><select id="invoice-client" name="clientid" data-invoice-customer required><option value="">Select customer</option>@foreach ($customers as $customer)<option value="{{ $customer->userid }}" data-default-currency="{{ $customer->default_currency }}" @selected(old('clientid', $invoice?->clientid) == $customer->userid)>{{ $customer->company ?: '#'.$customer->userid }}</option>@endforeach</select></div>
                <div class="mc-form-field"><label for="invoice-currency">Currency</label><select id="invoice-currency" name="currency" required>@foreach ($currencies as $currency)<option value="{{ $currency->id }}" @selected(old('currency', $invoice?->currency ?? $currencies->firstWhere('isdefault', true)?->id) == $currency->id)>{{ $currency->name }} ({{ $currency->symbol }})</option>@endforeach</select></div>
                <div class="mc-form-field"><label for="invoice-date">Invoice date</label><input id="invoice-date" name="date" type="date" value="{{ old('date', $invoice?->date?->format('Y-m-d') ?? now()->toDateString()) }}" required></div>
                <div class="mc-form-field"><label for="invoice-due">Due date</label><input id="invoice-due" name="duedate" type="date" value="{{ old('duedate', $invoice?->duedate?->format('Y-m-d')) }}"></div>
                <div class="mc-form-field"><label for="invoice-agent">Sales agent</label><select id="invoice-agent" name="sale_agent"><option value="">None</option>@foreach ($staff as $person)<option value="{{ $person->staffid }}" @selected(old('sale_agent', $invoice?->sale_agent) == $person->staffid)>{{ $person->firstname }} {{ $person->lastname }}</option>@endforeach</select></div>
                <div class="mc-form-field"><label for="invoice-discount-type">Discount timing</label><select id="invoice-discount-type" name="discount_type"><option value="before_tax" @selected(old('discount_type', $invoice?->discount_type ?? 'before_tax') === 'before_tax')>Before tax</option><option value="after_tax" @selected(old('discount_type', $invoice?->discount_type) === 'after_tax')>After tax</option></select></div>
            </div>
            <h2>Items</h2>
            <div data-invoice-items>@foreach ($formItems as $index => $item)@include('admin.invoices.item-row', ['index' => $index, 'item' => $item])@endforeach</div>
            <template data-invoice-item-template>@include('admin.invoices.item-row', ['index' => '__INDEX__', 'item' => []])</template>
            <button class="mc-invoice-secondary" type="button" data-add-invoice-item>Add item</button>
            <div class="mc-customer-form-grid mc-invoice-form-extras">
                <div class="mc-form-field"><label for="invoice-discount-percent">Discount %</label><input id="invoice-discount-percent" name="discount_percent" type="number" min="0" max="100" step="0.01" value="{{ old('discount_percent', $invoice?->discount_percent ?? 0) }}"></div>
                <div class="mc-form-field"><label for="invoice-discount-fixed">Fixed discount</label><input id="invoice-discount-fixed" name="discount_total" type="number" min="0" step="0.01" value="{{ old('discount_total', $invoice?->discount_total ?? 0) }}"></div>
                <div class="mc-form-field"><label for="invoice-adjustment">Adjustment</label><input id="invoice-adjustment" name="adjustment" type="number" step="0.01" value="{{ old('adjustment', $invoice?->adjustment ?? 0) }}"></div>
                <div class="mc-form-field"><label><input type="checkbox" name="include_shipping" value="1" @checked(old('include_shipping', $invoice?->include_shipping ?? false))> Include customer shipping address</label></div>
                <div class="mc-form-field"><label for="invoice-client-note">Client note</label><textarea id="invoice-client-note" name="clientnote" rows="3">{{ old('clientnote', $invoice?->clientnote) }}</textarea></div>
                <div class="mc-form-field"><label for="invoice-terms">Terms</label><textarea id="invoice-terms" name="terms" rows="3">{{ old('terms', $invoice?->terms) }}</textarea></div>
                <div class="mc-form-field"><label for="invoice-admin-note">Admin note</label><textarea id="invoice-admin-note" name="adminnote" rows="3">{{ old('adminnote', $invoice?->adminnote) }}</textarea></div>
                <fieldset class="mc-group-field"><legend>Allowed payment modes</legend><div>@foreach ($paymentModes as $mode)<label><input type="checkbox" name="payment_modes[]" value="{{ $mode->id }}" @checked(in_array((string) $mode->id, array_map('strval', old('payment_modes', $allowedModes)), true))> {{ $mode->name }}</label>@endforeach</div></fieldset>
            </div>
            <div class="mc-form-actions"><button type="submit" name="intent" value="draft" class="mc-primary-action">Save draft</button>@if ($canIssue)<button type="submit" name="intent" value="issue" class="mc-invoice-secondary" data-confirm="Issue this invoice and allocate the next invoice number? Email is not sent automatically.">Issue invoice</button>@endif</div>
        </form>
    </section>
</x-admin-layout>
