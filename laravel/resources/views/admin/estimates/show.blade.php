<x-admin-layout title="Estimate" :heading="$presentation->estimateNumber($estimate, $padding)" description="Estimate details, history and document preview.">
    <div class="mc-estimate-workspace">
        <aside class="mc-estimate-inspector" aria-label="Estimate information">
            <header class="mc-estimate-summary">
                <a class="mc-customer-back" href="{{ route('staff.estimates.index') }}">← Estimates</a>
                <div class="mc-estimate-summary-title">
                    <span>Estimate</span>
                    <span class="mc-invoice-status is-{{ $estimate->status }}">{{ $presentation->estimateStatus($estimate->status) }}</span>
                </div>
                <h2>{{ $estimate->customer?->company ?: ($estimate->deleted_customer_name ?: 'Customer #'.$estimate->clientid) }}</h2>
                <dl class="mc-estimate-summary-meta">
                    <div>
                        <dt>Total</dt>
                        <dd>{{ $presentation->money($currency, (string) $estimate->total, $removeZeroDecimals) }}</dd>
                    </div>
                    <div>
                        <dt>Estimate date</dt>
                        <dd>{{ $estimate->date?->format('d-m-Y') ?: '—' }}</dd>
                    </div>
                    <div>
                        <dt>Valid until</dt>
                        <dd>{{ $estimate->expirydate?->format('d-m-Y') ?: '—' }}</dd>
                    </div>
                </dl>
            </header>

            <div class="mc-estimate-actions" aria-label="Estimate actions">
                <a class="mc-invoice-readonly" href="{{ route('staff.estimates.pdf', $estimate) }}" target="_blank" rel="noopener">Open PDF</a>
                @if ($estimate->hash)
                    <a class="mc-invoice-secondary" href="{{ route('public.sales.estimates.show', ['estimateId' => $estimate, 'hash' => $estimate->hash]) }}" target="_blank" rel="noopener">Public link</a>
                @endif
            </div>
            <p class="mc-estimate-readonly-note">Read-only. Acceptance, email, reminders, editing, status changes and invoice conversion are not migrated yet.</p>

            <nav class="mc-invoice-tabs mc-estimate-tabs" aria-label="Estimate sections" data-estimate-tabs role="tablist">
                <a id="estimate-details-tab" href="#estimate-details" class="is-active" aria-selected="true" aria-controls="estimate-details" role="tab">Details</a>
                <a id="estimate-activity-tab" href="#estimate-activity" aria-selected="false" aria-controls="estimate-activity" role="tab">History <span>{{ $activity->count() }}</span></a>
                <a id="estimate-tasks-tab" href="#estimate-tasks" aria-selected="false" aria-controls="estimate-tasks" role="tab">Tasks <span>{{ $tasks->count() }}</span></a>
                <a id="estimate-reminders-tab" href="#estimate-reminders" aria-selected="false" aria-controls="estimate-reminders" role="tab">Reminders <span>{{ $reminders->count() }}</span></a>
                <a id="estimate-notes-tab" href="#estimate-notes" aria-selected="false" aria-controls="estimate-notes" role="tab">Notes <span>{{ $notes->count() }}</span></a>
                <a id="estimate-attachments-tab" href="#estimate-attachments" aria-selected="false" aria-controls="estimate-attachments" role="tab">Files <span>{{ $attachments->count() }}</span></a>
                <a id="estimate-emails-tab" href="#estimate-emails" aria-selected="false" aria-controls="estimate-emails" role="tab">Emails <span>{{ $trackedEmails->count() }}</span></a>
                <a id="estimate-views-tab" href="#estimate-views" aria-selected="false" aria-controls="estimate-views" role="tab">Views <span>{{ $views->count() }}</span></a>
            </nav>

            <section id="estimate-details" class="mc-estimate-related mc-estimate-details" data-estimate-panel role="tabpanel" aria-labelledby="estimate-details-tab" tabindex="-1">
                <h2>Details</h2>
                <dl class="mc-estimate-detail-list">
                    <div><dt>Estimate no.</dt><dd>{{ $presentation->estimateNumber($estimate, $padding) }}</dd></div>
                    <div><dt>Customer</dt><dd>{{ $estimate->customer?->company ?: ($estimate->deleted_customer_name ?: 'Customer #'.$estimate->clientid) }}</dd></div>
                    <div><dt>Issued</dt><dd>{{ $estimate->date?->format('d-m-Y') ?: '—' }}</dd></div>
                    <div><dt>Valid until</dt><dd>{{ $estimate->expirydate?->format('d-m-Y') ?: '—' }}</dd></div>
                    @if ($estimate->reference_no)<div><dt>Reference</dt><dd>{{ $estimate->reference_no }}</dd></div>@endif
                    @if ($showSaleAgent && $estimate->saleAgent)<div><dt>Sales agent</dt><dd>{{ trim($estimate->saleAgent->firstname.' '.$estimate->saleAgent->lastname) }}</dd></div>@endif
                    <div>
                        <dt>Billing address</dt>
                        <dd>
                            @forelse ($billingAddressLines as $line)
                                <span>{{ $line }}</span>
                            @empty
                                —
                            @endforelse
                        </dd>
                    </div>
                </dl>
            </section>

            <section id="estimate-activity" class="mc-estimate-related" data-estimate-panel hidden role="tabpanel" aria-labelledby="estimate-activity-tab" tabindex="-1">
                <h2>History <span class="mc-widget-note">Latest 20 entries</span></h2>
                <ol class="mc-invoice-activity">
                    @forelse ($activity as $entry)
                        <li><time>{{ $entry->date }}</time><span>@if ($entry->full_name)<strong>{{ $entry->full_name }}</strong> · @endif{{ $presentation->estimateActivityLabel($entry->description) }}</span></li>
                    @empty
                        <li class="mc-empty">No activity recorded.</li>
                    @endforelse
                </ol>
            </section>

            <section id="estimate-tasks" class="mc-estimate-related" data-estimate-panel hidden role="tabpanel" aria-labelledby="estimate-tasks-tab" tabindex="-1">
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

            <section id="estimate-reminders" class="mc-estimate-related" data-estimate-panel hidden role="tabpanel" aria-labelledby="estimate-reminders-tab" tabindex="-1">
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

            <section id="estimate-notes" class="mc-estimate-related" data-estimate-panel hidden role="tabpanel" aria-labelledby="estimate-notes-tab" tabindex="-1">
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

            <section id="estimate-attachments" class="mc-estimate-related" data-estimate-panel hidden role="tabpanel" aria-labelledby="estimate-attachments-tab" tabindex="-1">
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

            <section id="estimate-emails" class="mc-estimate-related" data-estimate-panel hidden role="tabpanel" aria-labelledby="estimate-emails-tab" tabindex="-1">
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

            <section id="estimate-views" class="mc-estimate-related" data-estimate-panel hidden role="tabpanel" aria-labelledby="estimate-views-tab" tabindex="-1">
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
        </aside>

        <section class="mc-estimate-document-stage" aria-label="Estimate document preview">
            <div class="mc-estimate-stage-toolbar">
                <span>Document preview</span>
                <span>{{ $presentation->estimateNumber($estimate, $padding) }}@if ($estimate->date) · {{ $estimate->date->format('d-m-Y') }}@endif</span>
            </div>
            <section id="estimate-preview" class="mc-invoice-paper" tabindex="-1">
                <div class="mc-invoice-paper-toolbar">
                    <span>Estimate {{ $presentation->estimateNumber($estimate, $padding) }}</span>
                    <span>{{ $estimate->date?->format('d-m-Y') ?: '—' }}@if ($estimate->expirydate) · Expires {{ $estimate->expirydate->format('d-m-Y') }}@endif</span>
                </div>
                <div class="mc-invoice-document">
                    <header class="mc-invoice-document-heading">
                        <div>
                            <strong class="mc-invoice-company">{{ $company['invoice_company_name'] ?? config('app.name') }}</strong>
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
        </section>
    </div>
</x-admin-layout>
