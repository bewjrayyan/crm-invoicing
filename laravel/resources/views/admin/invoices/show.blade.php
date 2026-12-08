<section class="mc-widget mc-invoice-preview" aria-label="Invoice preview">
    @unless ($printable ?? false)
        <nav class="mc-invoice-tabs" aria-label="Invoice sections" data-invoice-tabs>
            <div class="mc-invoice-tab-links">
                <a class="is-active" href="#invoice-preview">Invoice</a>
                <a href="#invoice-tasks">Tasks</a><a href="#invoice-activity">Activity Log</a><a href="#invoice-reminders">Reminders</a><a href="#invoice-notes">Notes</a><a href="#invoice-attachments">Attachments @if ($attachments->isNotEmpty())<span>{{ $attachments->count() }}</span>@endif</a>
            </div>
            <details class="mc-invoice-tab-more mc-invoice-action-menu"><summary>More <x-admin-icon name="chevron" /></summary><div class="mc-invoice-menu-items">
                @if ($invoice->payments->isNotEmpty())<a href="#invoice-payments">Payments <span>{{ $invoice->payments->count() }}</span></a>@endif
                @if ($invoice->appliedCredits->isNotEmpty())<a href="#invoice-credits">Applied credits <span>{{ $invoice->appliedCredits->count() }}</span></a>@endif
                <a href="#invoice-emails">Email tracking</a><a href="#invoice-views">View tracking</a>
            </div></details>
        </nav>
    @endunless
    <div id="invoice-preview" class="mc-invoice-paper" data-invoice-panel>
        @unless ($printable ?? false)
            <div class="mc-invoice-paper-toolbar">
                <div class="mc-invoice-toolbar-identity"><strong>{{ $presentation->number($invoice, $padding) }}</strong><span class="mc-invoice-status is-{{ $invoice->status }}">{{ $presentation->statusLabel($invoice) }}</span></div>
                <div class="mc-invoice-actions">
                    @if (config('legacy.sales.invoice_drafts_enabled') && config('legacy.database.writes_enabled') && ! config('legacy.database.read_only') && (int) $invoice->status === 6 && auth('staff')->user()->canPerform('edit', 'invoices') && (auth('staff')->user()->isAdministrator() || (int) $invoice->addedfrom === (int) auth('staff')->id()))
                        <a class="mc-invoice-secondary" href="{{ route('staff.invoices.edit', $invoice) }}" aria-label="Edit invoice draft"><x-admin-icon name="edit" /></a>
                    @else
                        <button type="button" class="mc-invoice-secondary" disabled title="Only authorized draft invoices can be edited" aria-label="Edit invoice"><x-admin-icon name="edit" /></button>
                    @endif
                    <details class="mc-invoice-action-menu"><summary class="mc-invoice-secondary" aria-label="Invoice PDF options"><x-admin-icon name="pdf" />PDF <x-admin-icon name="chevron" /></summary><div class="mc-invoice-menu-items"><a href="{{ route('staff.invoices.pdf', $invoice) }}">View PDF</a><a href="{{ route('staff.invoices.pdf', $invoice) }}" target="_blank" rel="noopener">View PDF in New Tab</a><a href="{{ route('staff.invoices.pdf', ['invoice' => $invoice, 'download' => 1]) }}">Download</a><a href="{{ route('staff.invoices.print', $invoice) }}" target="_blank" rel="noopener">Print</a></div></details>
                    <button type="button" class="mc-invoice-secondary" disabled title="Invoice email is not migrated yet" aria-label="Email invoice"><x-admin-icon name="mail" /></button>
                    @if ($canRecordPayment)<a class="mc-invoice-payment" href="{{ route('staff.payments.create', $invoice) }}">+ Payment</a>@else<button type="button" class="mc-invoice-payment" disabled title="Payments require an eligible invoice, permission and the payment write switch">+ Payment</button>@endif
                    <details class="mc-invoice-action-menu"><summary class="mc-invoice-secondary">More <x-admin-icon name="chevron" /></summary><div class="mc-invoice-menu-items"><a href="#invoice-attachments">Attachments</a><span>Customer view, credit note, copy and invoice deletion pending migration</span></div></details>
                </div>
            </div>
        @endunless
        <div class="mc-invoice-document">
            <div class="mc-invoice-document-heading">
                <div><strong class="mc-invoice-company">{{ $company['invoice_company_name'] ?? config('app.name') }}</strong><address>@foreach (['invoice_company_address', 'invoice_company_city', 'invoice_company_postal_code', 'invoice_company_phonenumber'] as $option)@if (! empty($company[$option]))<span>{{ $presentation->plainText($company[$option]) }}</span>@endif @endforeach @if (! empty($company['company_vat']))<span>VAT: {{ $company['company_vat'] }}</span>@endif</address></div>
                <div class="mc-invoice-document-number"><span>INVOICE</span><strong>{{ $presentation->number($invoice, $padding) }}</strong></div>
            </div>
            <div class="mc-invoice-addresses">
                <div class="mc-invoice-bill-to"><strong>Bill To</strong><address><span class="mc-invoice-customer">{{ $invoice->customer?->company ?: ($invoice->deleted_customer_name ?: 'Customer #'.$invoice->clientid) }}</span>@foreach (['billing_street', 'billing_city', 'billing_state', 'billing_zip'] as $field)@if ($invoice->{$field})<span>{{ $presentation->plainText($invoice->{$field}) }}</span>@endif @endforeach</address></div>
                <dl class="mc-invoice-dates"><div><dt>Invoice Date:</dt><dd>{{ $invoice->date?->format('d M Y') ?: '—' }}</dd></div>@if ($invoice->duedate)<div><dt>Due Date:</dt><dd>{{ $invoice->duedate->format('d M Y') }}</dd></div>@endif @if ($invoice->saleAgent)<div><dt>Sales Agent:</dt><dd>{{ trim($invoice->saleAgent->firstname.' '.$invoice->saleAgent->lastname) }}</dd></div>@endif</dl>
            </div>
        <div class="mc-sales-table-wrap"><table class="mc-sales-table mc-invoice-items"><thead><tr><th scope="col">#</th><th scope="col">Item</th><th scope="col">Qty</th><th scope="col">Rate</th><th scope="col">Amount</th></tr></thead><tbody>
            @forelse ($invoice->items as $item)<tr><td>{{ $loop->iteration }}</td><td><strong>{{ $item->description }}</strong>@if ($item->long_description)<span class="mc-invoice-item-description">{{ $presentation->plainText($item->long_description) }}</span>@endif @if ($item->taxes->isNotEmpty())<span class="mc-invoice-item-taxes">@foreach ($item->taxes as $tax){{ $tax->taxname }} ({{ $tax->taxrate }}%)@unless ($loop->last), @endunless @endforeach</span>@endif</td><td>{{ $item->qty }}{{ $item->unit ? ' '.$item->unit : '' }}</td><td>{{ $presentation->money($invoice, (string) $item->rate, $removeZeroDecimals) }}</td><td>{{ $presentation->money($invoice, $presentation->lineTotal($item), $removeZeroDecimals) }}</td></tr>
            @empty<tr><td colspan="5" class="mc-empty">No items.</td></tr>@endforelse
        </tbody></table></div>
        <dl class="mc-invoice-totals"><div><dt>Sub Total</dt><dd>{{ $presentation->money($invoice, (string) $invoice->subtotal, $removeZeroDecimals) }}</dd></div>@if ((float) $invoice->total_tax !== 0.0)<div><dt>Tax</dt><dd>{{ $presentation->money($invoice, (string) $invoice->total_tax, $removeZeroDecimals) }}</dd></div>@endif<div><dt>Total</dt><dd>{{ $presentation->money($invoice, (string) $invoice->total, $removeZeroDecimals) }}</dd></div>@if ($invoice->payments->isNotEmpty())<div><dt>Total Paid</dt><dd>−{{ $presentation->money($invoice, $presentation->paidTotal($invoice), $removeZeroDecimals) }}</dd></div>@endif @if ($invoice->appliedCredits->isNotEmpty())<div><dt>Credits Applied</dt><dd>−{{ $presentation->money($invoice, $presentation->creditTotal($invoice), $removeZeroDecimals) }}</dd></div>@endif<div class="mc-invoice-amount-due"><dt>Amount Due</dt><dd>{{ $presentation->money($invoice, $presentation->balance($invoice), $removeZeroDecimals) }}</dd></div></dl>
            <div class="mc-invoice-document-footer">
                <div class="mc-invoice-text-block"><strong>Payment Advice</strong><p>@if ($invoice->clientnote){{ $presentation->plainText($invoice->clientnote) }}@else Please quote {{ $presentation->number($invoice, $padding) }} as your payment reference. @endif</p></div>
                @if ($invoice->terms)<div class="mc-invoice-text-block"><strong>Terms &amp; Conditions</strong><p>{{ $presentation->plainText($invoice->terms) }}</p></div>@endif
            </div>
        </div>
    </div>
    @unless ($printable ?? false)
        @if ($invoice->payments->isNotEmpty())<section id="invoice-payments" class="mc-invoice-related" data-invoice-panel hidden><h2>Payments</h2><div class="mc-sales-table-wrap"><table class="mc-sales-table"><thead><tr><th scope="col">Date</th><th scope="col">Amount</th><th scope="col">Method</th><th scope="col">Transaction</th>@if ($canSeePayments)<th scope="col">Receipt</th>@endif</tr></thead><tbody>@foreach ($invoice->payments as $payment)<tr><td>{{ $payment->date?->format('d-m-Y') }}</td><td>{{ $presentation->money($invoice, (string) $payment->amount, $removeZeroDecimals) }}</td><td>{{ $payment->paymentModeRecord?->name ?: ($payment->paymentmethod ?: $payment->paymentmode) }}</td><td>{{ $payment->transactionid ?: '—' }}</td>@if ($canSeePayments)<td><a href="{{ route('staff.payments.show', $payment) }}">View</a> · <a href="{{ route('staff.payments.pdf', $payment) }}" target="_blank" rel="noopener">PDF</a></td>@endif</tr>@endforeach</tbody></table></div></section>@endif
        @if ($invoice->appliedCredits->isNotEmpty())<section id="invoice-credits" class="mc-invoice-related" data-invoice-panel hidden><h2>Applied credits</h2><div class="mc-sales-table-wrap"><table class="mc-sales-table"><thead><tr><th scope="col">Date</th><th scope="col">Credit note</th><th scope="col">Amount</th></tr></thead><tbody>@foreach ($invoice->appliedCredits as $credit)<tr><td>{{ $credit->date?->format('d-m-Y') }}</td><td>#{{ $credit->credit_id }}</td><td>{{ $presentation->money($invoice, (string) $credit->amount, $removeZeroDecimals) }}</td></tr>@endforeach</tbody></table></div></section>@endif
        <section id="invoice-tasks" class="mc-invoice-related" data-invoice-panel hidden><h2>Tasks</h2><div class="mc-sales-table-wrap"><table class="mc-sales-table"><thead><tr><th>Task</th><th>Status</th><th>Due date</th></tr></thead><tbody>@forelse ($relatedTasks as $task)<tr><td><a href="{{ route('staff.tasks.show', $task) }}">{{ $task->name }}</a></td><td>{{ [1 => 'Not Started', 2 => 'Awaiting Feedback', 3 => 'Testing', 4 => 'In Progress', 5 => 'Complete'][$task->status] ?? $task->status }}</td><td>{{ $task->duedate?->format('d-m-Y') ?: '—' }}</td></tr>@empty<tr><td colspan="3" class="mc-empty">No visible tasks for this invoice.</td></tr>@endforelse</tbody></table></div></section>
        <section id="invoice-activity" class="mc-invoice-related" data-invoice-panel hidden><h2>Activity Log <span class="mc-widget-note">Latest 20 entries</span></h2><ol class="mc-invoice-activity">@forelse ($recentActivity as $entry)<li><time datetime="{{ $entry->date }}">{{ $entry->date }}</time><span>@if ($entry->full_name)<strong>{{ $entry->full_name }}</strong> · @endif{{ $presentation->activityLabel($entry->description) }}</span></li>@empty<li class="mc-empty">No activity recorded.</li>@endforelse</ol></section>
        <section id="invoice-reminders" class="mc-invoice-related" data-invoice-panel hidden><h2>Reminders</h2><div class="mc-sales-table-wrap"><table class="mc-sales-table"><thead><tr><th>Description</th><th>Date</th><th>Notified</th></tr></thead><tbody>@forelse ($reminders as $reminder)<tr><td>{{ $presentation->plainText($reminder->description) }}</td><td>{{ $reminder->date }}</td><td>{{ $reminder->isnotified ? 'Yes' : 'No' }}</td></tr>@empty<tr><td colspan="3" class="mc-empty">No reminders visible to you.</td></tr>@endforelse</tbody></table></div></section>
        <section id="invoice-notes" class="mc-invoice-related" data-invoice-panel hidden>
            <h2>Notes</h2>
            @if ($noteWritesEnabled)
                <form method="POST" action="{{ route('staff.invoices.notes.store', $invoice) }}" class="mc-invoice-note-form">@csrf<label for="invoice-note-new">Add note</label><textarea id="invoice-note-new" name="description" rows="3" maxlength="10000" required>{{ old('description') }}</textarea><button type="submit" class="mc-invoice-secondary">Add note</button></form>
            @endif
            <ol class="mc-invoice-activity mc-invoice-notes">
                @forelse ($notes as $note)
                    <li><time datetime="{{ $note->dateadded }}">{{ $note->dateadded }}</time><div><p>{{ $presentation->plainText($note->description) }}</p>
                        @if ($noteWritesEnabled && ((int) $note->addedfrom === (int) auth('staff')->id() || auth('staff')->user()?->isAdministrator()))
                            <div class="mc-invoice-note-actions"><details><summary>Edit note</summary><form method="POST" action="{{ route('staff.invoices.notes.update', [$invoice, $note->id]) }}" class="mc-invoice-note-form">@csrf @method('PUT')<label for="invoice-note-{{ $note->id }}">Note</label><textarea id="invoice-note-{{ $note->id }}" name="description" rows="3" maxlength="10000" required>{{ $presentation->plainText($note->description) }}</textarea><button type="submit" class="mc-invoice-secondary">Save note</button></form></details><form method="POST" action="{{ route('staff.invoices.notes.destroy', [$invoice, $note->id]) }}" data-confirm="Delete this note?">@csrf @method('DELETE')<button type="submit" class="mc-invoice-note-delete">Delete</button></form></div>
                        @endif
                    </div></li>
                @empty<li class="mc-empty">No notes recorded.</li>@endforelse
            </ol>
        </section>
        <section id="invoice-attachments" class="mc-invoice-related" data-invoice-panel hidden>
            <h2>Attachments <span class="mc-widget-note">Latest 100 files</span></h2>
            @if ($attachmentWritesEnabled)
                <form method="POST" action="{{ route('staff.invoices.attachments.store', $invoice) }}" enctype="multipart/form-data" class="mc-invoice-note-form">
                    @csrf
                    <label for="invoice-attachment-file">Upload file (up to 10 MB)</label>
                    <input id="invoice-attachment-file" type="file" name="file" required>
                    @error('file')
                        <p role="alert">{{ $message }}</p>
                    @enderror
                    <label><input type="checkbox" name="notification_ack" value="1" required> Keep private; no invoice email is sent.</label>
                    <button type="submit" class="mc-invoice-secondary">Upload attachment</button>
                </form>
            @endif
            <div class="mc-sales-table-wrap"><table class="mc-sales-table"><thead><tr><th>File</th><th>Added</th><th>Customer access</th><th>Action</th></tr></thead><tbody>
                @forelse ($attachments as $attachment)
                    <tr><td>{{ $attachment->file_name }}</td><td>{{ $attachment->dateadded }}</td><td>{{ $attachment->visible_to_customer ? 'Visible' : 'Private' }}</td>
                        <td>
                            @if (! empty($attachment->external))
                                <span>External file</span>
                            @elseif (! in_array($attachment->id, $downloadableAttachmentIds, true))
                                <span>Unavailable</span>
                            @else
                                <a href="{{ route('staff.invoices.attachments.download', [$invoice, $attachment->id]) }}">Download</a>
                                @if ($attachmentWritesEnabled && (auth('staff')->user()?->isAdministrator() || (int) ($attachment->staffid ?? 0) === (int) auth('staff')->id()))
                                    <form method="POST" action="{{ route('staff.invoices.attachments.destroy', [$invoice, $attachment->id]) }}" data-confirm="Move this invoice attachment to recovery storage?">
                                        @csrf @method('DELETE')
                                        <button type="submit" class="mc-invoice-note-delete">Delete</button>
                                    </form>
                                @endif
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="mc-empty">No attachments recorded.</td></tr>
                @endforelse
            </tbody></table></div>
        </section>
        <section id="invoice-emails" class="mc-invoice-related" data-invoice-panel hidden><h2>Email tracking</h2><div class="mc-sales-table-wrap"><table class="mc-sales-table"><thead><tr><th>Date</th><th>Recipient</th><th>Subject</th></tr></thead><tbody>@forelse ($trackedEmails as $mail)<tr><td>{{ $mail->date }}</td><td>{{ $mail->email }}</td><td>{{ $mail->subject ?: '—' }}</td></tr>@empty<tr><td colspan="3" class="mc-empty">No tracked emails.</td></tr>@endforelse</tbody></table></div></section>
        <section id="invoice-views" class="mc-invoice-related" data-invoice-panel hidden><h2>View tracking</h2><div class="mc-sales-table-wrap"><table class="mc-sales-table"><thead><tr><th>Date</th><th>IP address</th></tr></thead><tbody>@forelse ($views as $view)<tr><td>{{ $view->date }}</td><td>{{ $view->view_ip }}</td></tr>@empty<tr><td colspan="2" class="mc-empty">Invoice has not been viewed yet.</td></tr>@endforelse</tbody></table></div></section>
    @endunless
</section>
