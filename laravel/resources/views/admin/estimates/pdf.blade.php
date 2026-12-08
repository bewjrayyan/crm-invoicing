<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <title>{{ $presentation->estimateNumber($estimate, $padding) }}</title>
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
        .items .description, .items .taxes { color: #64748b; }
        .items .description { white-space: pre-line; }
        .items .taxes { font-size: 8pt; }
        .totals { width: 43%; margin: 20px 0 24px auto; }
        .totals td { padding: 7px 4px; border-bottom: 1px solid #e2e8f0; }
        .totals td:last-child { text-align: right; white-space: nowrap; }
        .totals .total { font-weight: bold; }
        .block { padding-top: 12px; margin-top: 14px; border-top: 1px solid #e2e8f0; page-break-inside: avoid; }
        .block p { white-space: pre-line; }
    </style>
</head>
<body>
    <table class="header"><tr><td><h1>{{ $presentation->estimateNumber($estimate, $padding) }}</h1><p class="muted">Estimate</p></td><td class="right"><span class="status">{{ $presentation->estimateStatus($estimate->status) }}</span></td></tr></table>
    <table class="addresses"><tr>
        <td><h2>{{ $company['invoice_company_name'] ?? config('app.name') }}</h2>
            @foreach (['invoice_company_address', 'invoice_company_city', 'invoice_company_postal_code', 'invoice_company_phonenumber'] as $option)
                @if (! empty($company[$option]))<p>{{ $presentation->plainText($company[$option]) }}</p>@endif
            @endforeach
            @if (! empty($company['company_vat']))<p>VAT: {{ $presentation->plainText($company['company_vat']) }}</p>@endif
        </td>
        <td class="right"><h2>Prepared For</h2><p><strong>{{ $estimate->customer?->company ?: ($estimate->deleted_customer_name ?: 'Customer #'.$estimate->clientid) }}</strong></p>
            <p><strong>Estimate Date:</strong> {{ $estimate->date?->format('d-m-Y') ?: '—' }}</p>
            @if ($estimate->expirydate)<p><strong>Expiry Date:</strong> {{ $estimate->expirydate->format('d-m-Y') }}</p>@endif
            @if ($estimate->reference_no)<p><strong>Reference:</strong> {{ $estimate->reference_no }}</p>@endif
            @foreach ([$estimate->billing_street, trim(implode(' ', array_filter([$estimate->billing_city, $estimate->billing_state, $estimate->billing_zip]))), $estimate->billing_country] as $line)
                @if (filled($line))<p>{{ $presentation->plainText($line) }}</p>@endif
            @endforeach
            @if ((int) $estimate->include_shipping === 1 && (int) $estimate->show_shipping_on_estimate === 1)
                <p><strong>Ship to</strong></p>
                @foreach ([$estimate->shipping_street, trim(implode(' ', array_filter([$estimate->shipping_city, $estimate->shipping_state, $estimate->shipping_zip]))), $estimate->shipping_country] as $line)
                    @if (filled($line))<p>{{ $presentation->plainText($line) }}</p>@endif
                @endforeach
            @endif
        </td>
    </tr></table>
    <table class="items">
        <thead><tr><th style="width: 5%">#</th><th>Item</th><th class="numeric" style="width: 13%">Qty</th><th class="numeric" style="width: 17%">Rate</th><th class="numeric" style="width: 20%">Amount</th></tr></thead>
        <tbody>
        @forelse ($estimate->items as $item)
            <tr><td>{{ $loop->iteration }}</td><td><strong>{{ $presentation->plainText($item->description) }}</strong>
                @if ($item->long_description)<p class="description">{{ $presentation->plainText($item->long_description) }}</p>@endif
                @if ($item->taxes->isNotEmpty())<p class="taxes">@foreach ($item->taxes as $tax){{ $tax->taxname }} ({{ $tax->taxrate }}%)@unless ($loop->last), @endunless @endforeach</p>@endif
            </td>            <td class="numeric">{{ $item->qty }}{{ $item->unit ? ' '.$item->unit : '' }}</td><td class="numeric">{{ $presentation->money($currency, (string) $item->rate, $removeZeroDecimals) }}</td><td class="numeric">{{ $presentation->money($currency, $presentation->lineTotal($item), $removeZeroDecimals) }}</td></tr>
        @empty
            <tr><td colspan="5">No items.</td></tr>
        @endforelse
        </tbody>
    </table>
    <table class="totals">
        <tr><td>Sub Total</td><td>{{ $presentation->money($currency, (string) $estimate->subtotal, $removeZeroDecimals) }}</td></tr>
        @if ($estimate->discount_total !== null && (float) $estimate->discount_total !== 0.0)<tr><td>Discount</td><td>-{{ $presentation->money($currency, (string) $estimate->discount_total, $removeZeroDecimals) }}</td></tr>@endif
        @if ((float) $estimate->total_tax !== 0.0)<tr><td>Tax</td><td>{{ $presentation->money($currency, (string) $estimate->total_tax, $removeZeroDecimals) }}</td></tr>@endif
        @if ($estimate->adjustment !== null && (float) $estimate->adjustment !== 0.0)<tr><td>Adjustment</td><td>{{ $presentation->money($currency, (string) $estimate->adjustment, $removeZeroDecimals) }}</td></tr>@endif
        <tr class="total"><td>Total</td><td>{{ $presentation->money($currency, (string) $estimate->total, $removeZeroDecimals) }}</td></tr>
    </table>
    @if ($estimate->clientnote)<div class="block"><h2>Note</h2><p>{{ $presentation->plainText($estimate->clientnote) }}</p></div>@endif
    @if ($estimate->terms)<div class="block"><h2>Terms &amp; Conditions</h2><p>{{ $presentation->plainText($estimate->terms) }}</p></div>@endif
</body>
</html>
