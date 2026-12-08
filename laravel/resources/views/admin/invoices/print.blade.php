<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="light">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <title>{{ $presentation->number($invoice, $padding) }} · {{ config('app.name') }}</title>
    @fonts
    @vite(['resources/css/adminator.css', 'resources/js/app.js'])
</head>
<body class="mc-admin mc-adminator mc-invoice-print">
    <header class="mc-invoice-print-actions">
        <a href="{{ route('staff.invoices.show', $invoice) }}">← Back to invoice</a>
        <span>Use your browser's Save as PDF destination for a copy.</span>
        <button type="button" data-invoice-print>Print / Save as PDF</button>
    </header>
    <main class="mc-invoice-print-document">
        @include('admin.invoices.show', ['printable' => true])
    </main>
</body>
</html>
