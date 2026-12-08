<!doctype html>
<html lang="en"><head><meta charset="utf-8"><title>Payment receipt #{{ $payment->id }}</title>
    <style>
        @page { margin: 18mm 16mm; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 9pt; color: #273244; line-height: 1.5; }
        h1 { font-size: 18pt; margin-top: 30px; } h2 { font-size: 11pt; margin: 0 0 8px; }
        table { width: 100%; border-collapse: collapse; } td { vertical-align: top; }
        .addresses td { width: 50%; } .right { text-align: right; }
        p { margin: 3px 0; white-space: pre-line; }
        .amount { padding: 16px; margin: 22px 0; background: #f3f4f6; width: 45%; }
        .amount strong { font-size: 16pt; }
        .items th { text-align: left; background: #f3f4f6; }
        .items th, .items td { padding: 9px 6px; border-bottom: 1px solid #e2e8f0; }
    </style>
</head><body>
    <table class="addresses"><tr><td><h2>{{ $company['invoice_company_name'] ?? config('app.name') }}</h2>@foreach (['invoice_company_address', 'invoice_company_city', 'invoice_company_postal_code', 'invoice_company_phonenumber'] as $key)@if (!empty($company[$key]))<p>{{ $presentation->plainText($company[$key]) }}</p>@endif @endforeach @if (!empty($company['company_vat']))<p>VAT: {{ $company['company_vat'] }}</p>@endif</td>
        <td class="right"><h2>Bill To</h2><p>{{ $invoice->customer?->company ?: ($invoice->deleted_customer_name ?: 'Customer #'.$invoice->clientid) }}</p>@foreach (['billing_street', 'billing_city', 'billing_state', 'billing_zip'] as $field)@if ($invoice->{$field})<p>{{ $presentation->plainText($invoice->{$field}) }}</p>@endif @endforeach</td></tr></table>
    <h1>PAYMENT RECEIPT #{{ $payment->id }}</h1>
    <p><strong>Payment date:</strong> {{ $payment->date?->format('d-m-Y') }}</p>
    <p><strong>Payment mode:</strong> {{ $payment->paymentModeRecord?->name ?: $payment->paymentmode }}@if ($payment->paymentmethod) — {{ $payment->paymentmethod }}@endif</p>
    @if ($payment->transactionid)<p><strong>Transaction ID:</strong> {{ $payment->transactionid }}</p>@endif
    <div class="amount">Total amount received<br><strong>{{ $presentation->money($invoice, (string) $payment->amount) }}</strong></div>
    <h2>Payment for</h2>
    <table class="items"><thead><tr><th>Invoice number</th><th>Invoice date</th><th>Invoice amount</th><th>Payment amount</th><th>Amount due</th></tr></thead><tbody><tr><td>{{ $presentation->number($invoice, $padding) }}</td><td>{{ $invoice->date?->format('d-m-Y') }}</td><td>{{ $presentation->money($invoice, (string) $invoice->total) }}</td><td>{{ $presentation->money($invoice, (string) $payment->amount) }}</td><td>{{ $presentation->money($invoice, $presentation->balance($invoice)) }}</td></tr></tbody></table>
</body></html>
