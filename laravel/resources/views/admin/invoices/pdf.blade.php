<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <title>{{ $presentation->number($invoice, $padding) }}</title>
    <style>
        @page { margin: 18mm 16mm; }
        body { margin: 0; color: #273244; font-family: DejaVu Sans, sans-serif; font-size: 9pt; line-height: 1.45; }
        h1 { margin: 0; color: #2563eb; font-size: 20pt; }
        h2 { margin: 0 0 7px; font-size: 11pt; }
        p { margin: 3px 0; }
        .muted { color: #64748b; }
        .header, .addresses, .items, .totals { width: 100%; border-collapse: collapse; }
        .header { margin-bottom: 24px; }
        .header td { vertical-align: top; }
        .header .right, .addresses .right { text-align: right; }
        .status { display: inline-block; padding: 5px 9px; border: 1px solid #cbd5e1; border-radius: 3px; font-size: 8pt; }
        .addresses { margin-bottom: 24px; }
        .addresses td { width: 50%; vertical-align: top; }
        .addresses p { white-space: pre-line; }
        .items th { padding: 8px 6px; border: 1px solid #e2e8f0; background: #f5f7fa; text-align: left; font-size: 8pt; }
        .items td { padding: 9px 6px; border-bottom: 1px solid #e2e8f0; vertical-align: top; }
        .items .numeric { text-align: right; white-space: nowrap; }
        .items .description { white-space: pre-line; color: #64748b; }
        .items .taxes { color: #64748b; font-size: 8pt; }
        .totals { width: 43%; margin: 20px 0 24px auto; }
        .totals td { padding: 7px 4px; border-bottom: 1px solid #e2e8f0; }
        .totals td:last-child { text-align: right; white-space: nowrap; }
        .totals .due { color: #b42318; font-weight: bold; }
        .block { padding-top: 12px; margin-top: 14px; border-top: 1px solid #e2e8f0; page-break-inside: avoid; }
        .block p { white-space: pre-line; }
    </style>
</head>
<body>
    <table class="header"><tr><td><h1>{{ $presentation->number($invoice, $padding) }}</h1><p class="muted">Invoice</p></td><td class="right"><span class="status">{{ $presentation->statusLabel($invoice) }}</span></td></tr></table>
    <table class="addresses"><tr>
        <td><h2>{{ $company['invoice_company_name'] ?? config('app.name') }}</h2>
            @foreach (['invoice_company_address', 'invoice_company_city', 'invoice_company_postal_code', 'invoice_company_phonenumber'] as $option)
                @if (! empty($company[$option]))<p>{{ $presentation->plainText($company[$option]) }}</p>@endif
            @endforeach
            @if (! empty($company['company_vat']))<p>VAT: {{ $company['company_vat'] }}</p>@endif
        </td>
        <td class="right"><h2>Bill To</h2><p><strong>{{ $invoice->customer?->company ?: ($invoice->deleted_customer_name ?: 'Customer #'.$invoice->clientid) }}</strong></p>
            @foreach (['billing_street', 'billing_city', 'billing_state', 'billing_zip'] as $field)
                @if ($invoice->{$field})<p>{{ $invoice->{$field} }}</p>@endif
            @endforeach
            <p><strong>Invoice Date:</strong> {{ $invoice->date?->format('d-m-Y') ?: '—' }}</p>
            @if ($invoice->duedate)<p><strong>Due Date:</strong> {{ $invoice->duedate->format('d-m-Y') }}</p>@endif
        </td>
    </tr></table>
    <table class="items">
        <thead><tr><th style="width: 5%">#</th><th>Item</th><th class="numeric" style="width: 13%">Qty</th><th class="numeric" style="width: 17%">Rate</th><th class="numeric" style="width: 20%">Amount</th></tr></thead>
        <tbody>
        @forelse ($invoice->items as $item)
            <tr><td>{{ $loop->iteration }}</td><td><strong>{{ $item->description }}</strong>
                @if ($item->long_description)<p class="description">{{ $presentation->plainText($item->long_description) }}</p>@endif
                @if ($item->taxes->isNotEmpty())<p class="taxes">@foreach ($item->taxes as $tax){{ $tax->taxname }} ({{ $tax->taxrate }}%)@unless ($loop->last), @endunless @endforeach</p>@endif
            </td><td class="numeric">{{ $item->qty }}{{ $item->unit ? ' '.$item->unit : '' }}</td><td class="numeric">{{ $presentation->money($invoice, (string) $item->rate, $removeZeroDecimals) }}</td><td class="numeric">{{ $presentation->money($invoice, $presentation->lineTotal($item), $removeZeroDecimals) }}</td></tr>
        @empty
            <tr><td colspan="5">No items.</td></tr>
        @endforelse
        </tbody>
    </table>
    <table class="totals">
        <tr><td>Sub Total</td><td>{{ $presentation->money($invoice, (string) $invoice->subtotal, $removeZeroDecimals) }}</td></tr>
        @if ((float) $invoice->total_tax !== 0.0)<tr><td>Tax</td><td>{{ $presentation->money($invoice, (string) $invoice->total_tax, $removeZeroDecimals) }}</td></tr>@endif
        <tr><td>Total</td><td>{{ $presentation->money($invoice, (string) $invoice->total, $removeZeroDecimals) }}</td></tr>
        @if ($invoice->payments->isNotEmpty())<tr><td>Total Paid</td><td>−{{ $presentation->money($invoice, $presentation->paidTotal($invoice), $removeZeroDecimals) }}</td></tr>@endif
        @if ($invoice->appliedCredits->isNotEmpty())<tr><td>Credits Applied</td><td>−{{ $presentation->money($invoice, $presentation->creditTotal($invoice), $removeZeroDecimals) }}</td></tr>@endif
        <tr class="due"><td>Amount Due</td><td>{{ $presentation->money($invoice, $presentation->balance($invoice), $removeZeroDecimals) }}</td></tr>
    </table>
    @if ($invoice->clientnote)<div class="block"><h2>Note</h2><p>{{ $presentation->plainText($invoice->clientnote) }}</p></div>@endif
    @if ($invoice->terms)<div class="block"><h2>Terms &amp; Conditions</h2><p>{{ $presentation->plainText($invoice->terms) }}</p></div>@endif
</body>
</html>
