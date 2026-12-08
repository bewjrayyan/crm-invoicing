<x-admin-layout title="Estimate" :heading="$presentation->estimateNumber($estimate, $padding)" description="Estimate preview and related records.">
    <div class="mc-invoice-head">
        <div>
            <a class="mc-customer-back" href="{{ route('staff.estimates.index') }}">← Estimates</a>
            <p>{{ $estimate->customer?->company ?: ($estimate->deleted_customer_name ?: 'Customer #'.$estimate->clientid) }}</p>
        </div>
        <span class="mc-invoice-status is-{{ $estimate->status }}">{{ $presentation->estimateStatus($estimate->status) }}</span>
    </div>

    <div class="mc-invoice-toolbar">
        <a class="mc-invoice-readonly" href="{{ route('staff.estimates.pdf', $estimate) }}" target="_blank" rel="noopener">PDF</a>
        @if ($estimate->hash)
            <a class="mc-invoice-secondary" href="{{ route('public.sales.estimates.show', ['estimateId' => $estimate, 'hash' => $estimate->hash]) }}" target="_blank" rel="noopener">Open public link</a>
        @endif
        <span class="mc-invoice-toolbar-note">Read-only view. Email, reminders, status changes, editing, and invoice conversion are not migrated yet.</span>
    </div>

    <section class="mc-widget mc-invoice-preview">
        <nav class="mc-invoice-tabs" aria-label="Estimate sections" data-estimate-tabs>
            <a href="#estimate-preview" class="is-active" aria-current="page">Estimate</a>
            <a href="#estimate-tasks">Tasks <span>{{ $tasks->count() }}</span></a>
            <a href="#estimate-activity">Activity <span>{{ $activity->count() }}</span></a>
            <a href="#estimate-reminders">Reminders <span>{{ $reminders->count() }}</span></a>
            <a href="#estimate-notes">Notes <span>{{ $notes->count() }}</span></a>
            <a href="#estimate-attachments">Attachments <span>{{ $attachments->count() }}</span></a>
            <a href="#estimate-emails">Email tracking <span>{{ $trackedEmails->count() }}</span></a>
            <a href="#estimate-views">View tracking <span>{{ $views->count() }}</span></a>
        </nav>

        <section id="estimate-preview" class="mc-invoice-paper" data-estimate-panel tabindex="-1">
            <div class="mc-invoice-paper-toolbar">
                <span>Estimate {{ $presentation->estimateNumber($estimate, $padding) }}</span>
                <span>{{ $estimate->date?->format('d-m-Y') ?: '—' }}@if ($estimate->expirydate) · Expires {{ $estimate->expirydate->format('d-m-Y') }}@endif</span>
            </div>
            <div class="mc-invoice-document">
                <header class="mc-invoice-document-heading">
                    <div>
                        <h1>{{ $company['invoice_company_name'] ?? config('app.name') }}</h1>
                        <address>
                            @foreach (['invoice_company_address', 'invoice_company_city', 'invoice_company_postal_code', 'invoice_company_phonenumber'] as $option)
                                @if (! empty($company[$option]))<span>{{ $presentation->plainText($company[$option]) }}</span>@endif
                            @endforeach
                            @if (! empty($company['company_vat']))<span>VAT: {{ $presentation->plainText($company['company_vat']) }}</span>@endif
                        </address>
                    </div>
                    <div class="mc-invoice-document-number">
                        <span>ESTIMATE</span>
                        <strong>{{ $presentation->estimateNumber($estimate, $padding) }}</strong>
                        <span class="mc-invoice-status is-{{ $estimate->status }}">{{ $presentation->estimateStatus($estimate->status) }}</span>
                    </div>
                </header>

                <div class="mc-invoice-addresses">
                    <section>
                        <h2>Bill to</h2>
                        <address>
                            <strong>{{ $estimate->customer?->company ?: ($estimate->deleted_customer_name ?: 'Customer #'.$estimate->clientid) }}</strong>
                            @foreach ($billingAddressLines as $line)<span>{{ $line }}</span>@endforeach
                        </address>
                    </section>
                    @if ((int) $estimate->include_shipping === 1 && (int) $estimate->show_shipping_on_estimate === 1)
                        <section class="mc-invoice-bill-to">
                            <h2>Ship to</h2>
                            <address>
                                @foreach ($shippingAddressLines as $line)<span>{{ $line }}</span>@endforeach
                            </address>
                        </section>
                    @endif
                </div>

                <dl class="mc-invoice-document-meta">
                    <div><dt>Estimate date</dt><dd>{{ $estimate->date?->format('d-m-Y') ?: '—' }}</dd></div>
                    <div><dt>Expiry date</dt><dd>{{ $estimate->expirydate?->format('d-m-Y') ?: '—' }}</dd></div>
                    @if ($estimate->reference_no)<div><dt>Reference</dt><dd>{{ $estimate->reference_no }}</dd></div>@endif
                    @if ($showSaleAgent && $estimate->saleAgent)<div><dt>Sales agent</dt><dd>{{ trim($estimate->saleAgent->firstname.' '.$estimate->saleAgent->lastname) }}</dd></div>@endif
                </dl>

                <div class="mc-sales-table-wrap">
                    <table class="mc-sales-table mc-invoice-items">
                        <thead><tr><th scope="col">#</th><th scope="col">Item</th><th scope="col">Quantity</th><th scope="col">Rate</th><th scope="col">Amount</th></tr></thead>
                        <tbody>
                            @forelse ($estimate->items as $item)
                                <tr>
                                    <td>{{ $loop->iteration }}</td>
                                    <td>
                                        <strong>{{ $item->description }}</strong>
                                        @if ($item->long_description)<span class="mc-invoice-item-description">{{ $presentation->plainText($item->long_description) }}</span>@endif
                                        @if ($item->taxes->isNotEmpty())<span class="mc-invoice-item-taxes">@foreach ($item->taxes as $tax){{ $tax->taxname }} ({{ $tax->taxrate }}%)@unless ($loop->last), @endunless @endforeach</span>@endif
                                    </td>
                                    <td>{{ $item->qty }}{{ $item->unit ? ' '.$item->unit : '' }}</td>
                                    <td>{{ $presentation->money($currency, (string) $item->rate, $removeZeroDecimals) }}</td>
                                    <td>{{ $presentation->money($currency, $presentation->lineTotal($item), $removeZeroDecimals) }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="mc-empty">No items.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                <dl class="mc-invoice-totals">
                    <div><dt>Subtotal</dt><dd>{{ $presentation->money($currency, (string) $estimate->subtotal, $removeZeroDecimals) }}</dd></div>
                    @if ($estimate->discount_total !== null && (float) $estimate->discount_total !== 0.0)
                        <div><dt>Discount</dt><dd>-{{ $presentation->money($currency, (string) $estimate->discount_total, $removeZeroDecimals) }}</dd></div>
                    @endif
                    @if ((float) $estimate->total_tax !== 0.0)
                        <div><dt>Tax</dt><dd>{{ $presentation->money($currency, (string) $estimate->total_tax, $removeZeroDecimals) }}</dd></div>
                    @endif
                    @if ($estimate->adjustment !== null && (float) $estimate->adjustment !== 0.0)
                        <div><dt>Adjustment</dt><dd>{{ $presentation->money($currency, (string) $estimate->adjustment, $removeZeroDecimals) }}</dd></div>
                    @endif
                    <div class="mc-invoice-amount-due"><dt>Total</dt><dd>{{ $presentation->money($currency, (string) $estimate->total, $removeZeroDecimals) }}</dd></div>
                </dl>

                @if ($estimate->clientnote)
                    <section class="mc-invoice-text-block"><strong>Client note</strong><p>{{ $presentation->plainText($estimate->clientnote) }}</p></section>
                @endif
                @if ($estimate->terms)
                    <section class="mc-invoice-text-block"><strong>Terms &amp; Conditions</strong><p>{{ $presentation->plainText($estimate->terms) }}</p></section>
                @endif
                @if ((int) $estimate->status === 4 && ($estimate->acceptance_firstname || $estimate->acceptance_lastname || $estimate->acceptance_email))
                    <section class="mc-invoice-text-block">
                        <strong>Accepted by</strong>
                        <p>{{ trim(($estimate->acceptance_firstname ?? '').' '.($estimate->acceptance_lastname ?? '')) ?: '—' }}
                            @if ($estimate->acceptance_email) · {{ $estimate->acceptance_email }}@endif
                            @if ($estimate->acceptance_date) · {{ \Illuminate\Support\Carbon::parse($estimate->acceptance_date)->format('d-m-Y H:i') }}@endif
                            @if ($estimate->acceptance_ip) · {{ $estimate->acceptance_ip }}@endif
                        </p>
                    </section>
                @endif
            </div>
        </section>

        <section id="estimate-tasks" class="mc-invoice-related" data-estimate-panel hidden tabindex="-1">
            <h2>Tasks</h2>
            <div class="mc-sales-table-wrap"><table class="mc-sales-table">
                <thead><tr><th scope="col">Task</th><th scope="col">Status</th><th scope="col">Due date</th></tr></thead>
                <tbody>
                    @forelse ($tasks as $task)
                        <tr><td>{{ $task->name }}</td><td>{{ [1 => 'Not Started', 2 => 'Awaiting Feedback', 3 => 'Testing', 4 => 'In Progress', 5 => 'Complete'][$task->status] ?? $task->status }}</td><td>{{ $task->duedate ?: '—' }}</td></tr>
                    @empty
                        <tr><td colspan="3" class="mc-empty">No visible tasks for this estimate.</td></tr>
                    @endforelse
                </tbody>
            </table></div>
        </section>

        <section id="estimate-activity" class="mc-invoice-related" data-estimate-panel hidden tabindex="-1">
            <h2>Activity <span class="mc-widget-note">Latest 20 entries</span></h2>
            <ol class="mc-invoice-activity">
                @forelse ($activity as $entry)
                    <li><time>{{ $entry->date }}</time><span>@if ($entry->full_name)<strong>{{ $entry->full_name }}</strong> · @endif{{ $presentation->estimateActivityLabel($entry->description) }}</span></li>
                @empty
                    <li class="mc-empty">No activity recorded.</li>
                @endforelse
            </ol>
        </section>

        <section id="estimate-reminders" class="mc-invoice-related" data-estimate-panel hidden tabindex="-1">
            <h2>Reminders <span class="mc-widget-note">Visible to you</span></h2>
            <div class="mc-sales-table-wrap"><table class="mc-sales-table">
                <thead><tr><th scope="col">Description</th><th scope="col">Date</th><th scope="col">Notified</th></tr></thead>
                <tbody>
                    @forelse ($reminders as $reminder)
                        <tr><td>{{ $presentation->plainText($reminder->description) }}</td><td>{{ $reminder->date }}</td><td>{{ $reminder->isnotified ? 'Yes' : 'No' }}</td></tr>
                    @empty
                        <tr><td colspan="3" class="mc-empty">No reminders visible to you.</td></tr>
                    @endforelse
                </tbody>
            </table></div>
        </section>

        <section id="estimate-notes" class="mc-invoice-related" data-estimate-panel hidden tabindex="-1">
            <h2>Notes</h2>
            <div class="mc-sales-table-wrap"><table class="mc-sales-table">
                <thead><tr><th scope="col">Date</th><th scope="col">Note</th></tr></thead>
                <tbody>
                    @forelse ($notes as $note)
                        <tr><td>{{ $note->dateadded }}</td><td>{{ $presentation->plainText($note->description) }}</td></tr>
                    @empty
                        <tr><td colspan="2" class="mc-empty">No notes recorded.</td></tr>
                    @endforelse
                </tbody>
            </table></div>
        </section>

        <section id="estimate-attachments" class="mc-invoice-related" data-estimate-panel hidden tabindex="-1">
            <h2>Attachments <span class="mc-widget-note">Private files only</span></h2>
            <div class="mc-sales-table-wrap"><table class="mc-sales-table">
                <thead><tr><th scope="col">File</th><th scope="col">Date</th><th scope="col">Access</th></tr></thead>
                <tbody>
                    @forelse ($attachments as $attachment)
                        <tr>
                            <td>
                                @if (in_array($attachment->id, $downloadableAttachmentIds, true))
                                    <a href="{{ route('staff.estimates.attachments.download', ['estimate' => $estimate, 'attachment' => $attachment->id]) }}">{{ $attachment->file_name }}</a>
                                @else
                                    {{ $attachment->file_name }}
                                @endif
                            </td>
                            <td>{{ $attachment->dateadded ?: '—' }}</td>
                            <td>{{ in_array($attachment->id, $downloadableAttachmentIds, true) ? 'Available' : 'Not imported or external' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="3" class="mc-empty">No attachments.</td></tr>
                    @endforelse
                </tbody>
            </table></div>
        </section>

        <section id="estimate-emails" class="mc-invoice-related" data-estimate-panel hidden tabindex="-1">
            <h2>Email tracking</h2>
            <div class="mc-sales-table-wrap"><table class="mc-sales-table">
                <thead><tr><th scope="col">Date</th><th scope="col">Recipient</th><th scope="col">Subject</th></tr></thead>
                <tbody>
                    @forelse ($trackedEmails as $mail)
                        <tr><td>{{ $mail->date }}</td><td>{{ $mail->email }}</td><td>{{ $mail->subject ?: '—' }}</td></tr>
                    @empty
                        <tr><td colspan="3" class="mc-empty">No tracked emails.</td></tr>
                    @endforelse
                </tbody>
            </table></div>
        </section>

        <section id="estimate-views" class="mc-invoice-related" data-estimate-panel hidden tabindex="-1">
            <h2>View tracking</h2>
            <div class="mc-sales-table-wrap"><table class="mc-sales-table">
                <thead><tr><th scope="col">Date</th><th scope="col">IP address</th></tr></thead>
                <tbody>
                    @forelse ($views as $view)
                        <tr><td>{{ $view->date }}</td><td>{{ $view->view_ip }}</td></tr>
                    @empty
                        <tr><td colspan="2" class="mc-empty">Estimate has not been viewed yet.</td></tr>
                    @endforelse
                </tbody>
            </table></div>
        </section>
    </section>
</x-admin-layout>
