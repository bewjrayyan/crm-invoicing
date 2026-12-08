<?php

namespace App\Http\Controllers\Admin;

use App\Application\Sales\InvoicePresentation;
use App\Http\Controllers\Controller;
use App\Infrastructure\Legacy\LegacyClock;
use App\Models\Invoice;
use App\Models\LegacyOption;
use App\Models\Staff;
use App\Models\Task;
use App\Services\PrivateAttachmentStorage;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

final class InvoiceDirectoryController extends Controller
{
    public function index(Request $request, InvoicePresentation $presentation, PrivateAttachmentStorage $storage): View
    {
        return $this->workspace($request, $presentation, $storage);
    }

    public function show(Request $request, Invoice $invoice, InvoicePresentation $presentation, PrivateAttachmentStorage $storage): View
    {
        return $this->workspace($request, $presentation, $storage, $invoice);
    }

    public function printable(Request $request, Invoice $invoice, InvoicePresentation $presentation): Response
    {
        /** @var Staff $staff */
        $staff = $request->user('staff');
        $this->authorizeDirectory($staff);
        abort_unless($this->visibleInvoices($staff)->whereKey($invoice->getKey())->exists(), 403);

        $this->loadInvoiceDetails($invoice);

        return response()->view('admin.invoices.print', [
            'invoice' => $invoice,
            'presentation' => $presentation,
            'company' => $this->companyOptions(),
            'padding' => $this->numberPadding(),
            'removeZeroDecimals' => $this->removeZeroDecimals(),
        ], headers: ['Cache-Control' => 'private, no-store', 'X-Robots-Tag' => 'noindex, nofollow']);
    }

    public function pdf(Request $request, Invoice $invoice, InvoicePresentation $presentation): Response
    {
        /** @var Staff $staff */
        $staff = $request->user('staff');
        $this->authorizeInvoice($staff, $invoice);
        $this->loadInvoiceDetails($invoice);

        $padding = $this->numberPadding();
        $options = new Options;
        $options->setChroot(resource_path('views/admin/invoices'));
        $options->setIsRemoteEnabled(false);
        $options->setIsPhpEnabled(false);
        $options->setIsJavascriptEnabled(false);
        $options->setDefaultFont('DejaVu Sans');

        $pdf = new Dompdf($options);
        $pdf->loadHtml(view('admin.invoices.pdf', [
            'invoice' => $invoice,
            'presentation' => $presentation,
            'company' => $this->companyOptions(),
            'padding' => $padding,
            'removeZeroDecimals' => $this->removeZeroDecimals(),
        ])->render(), 'UTF-8');
        $pdf->setPaper('A4');
        $pdf->render();

        $number = $presentation->number($invoice, $padding);
        $safeFilename = trim(preg_replace('/[^A-Za-z0-9._-]+/', '-', $number) ?? '', '.-') ?: 'invoice-'.$invoice->getKey();
        $disposition = $request->boolean('download') ? 'attachment' : 'inline';

        return response($pdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => $disposition.'; filename="'.$safeFilename.'.pdf"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            'X-Robots-Tag' => 'noindex, nofollow',
        ]);
    }

    public function downloadAttachment(Request $request, Invoice $invoice, int $attachment, PrivateAttachmentStorage $storage): BinaryFileResponse
    {
        /** @var Staff $staff */
        $staff = $request->user('staff');
        $this->authorizeInvoice($staff, $invoice);

        $file = DB::connection('legacy')->table('files')
            ->where('id', $attachment)->where('rel_type', 'invoice')->where('rel_id', $invoice->getKey())
            ->first(['file_name', 'external']);
        abort_unless($file !== null, 404);
        $path = $storage->path('invoices', (int) $invoice->getKey(), $file);
        abort_unless($path !== null, 404);

        $response = response()->download($path, $file->file_name, [
            'X-Content-Type-Options' => 'nosniff',
            'X-Robots-Tag' => 'noindex, nofollow',
        ]);
        $response->setPrivate();
        $response->headers->addCacheControlDirective('no-store');

        return $response;
    }

    public function storeAttachment(Request $request, Invoice $invoice, LegacyClock $clock, PrivateAttachmentStorage $storage): RedirectResponse
    {
        $staff = $this->authorizeAttachmentWrite($request, $invoice);
        $request->validate([
            'file' => ['required', 'file', 'max:10240',
                'mimes:jpg,jpeg,png,gif,pdf,doc,docx,xls,xlsx,zip,rar,mp4,txt',
                'extensions:jpg,jpeg,png,gif,pdf,doc,docx,xls,xlsx,zip,rar,mp4,txt'],
            'notification_ack' => ['accepted'],
        ]);
        $file = $request->file('file');
        $allowed = array_map('trim', explode(',', strtolower((string) LegacyOption::query()->where('name', 'allowed_files')->value('value'))));
        if (! in_array('.'.strtolower($file->getClientOriginalExtension()), $allowed, true)) {
            throw ValidationException::withMessages(['file' => 'This file type is not enabled in the legacy settings.']);
        }
        $stored = $storage->store('invoices', (int) $invoice->getKey(), $file);
        try {
            DB::connection('legacy')->transaction(function () use ($invoice, $staff, $file, $stored, $clock): void {
                $date = $clock->now()->toDateTimeString();
                DB::connection('legacy')->table('files')->insert([
                    'rel_id' => $invoice->getKey(), 'rel_type' => 'invoice',
                    'file_name' => $stored['file_name'], 'filetype' => substr((string) $file->getMimeType(), 0, 40),
                    'visible_to_customer' => 0, 'attachment_key' => md5(random_bytes(32)),
                    'staffid' => $staff->getKey(), 'contact_id' => 0, 'task_comment_id' => 0,
                    'dateadded' => $date,
                ]);
                DB::connection('legacy')->table('sales_activity')->insert([
                    'description' => 'invoice_activity_added_attachment', 'date' => $date,
                    'rel_id' => $invoice->getKey(), 'rel_type' => 'invoice',
                    'staffid' => (string) $staff->getKey(),
                    'full_name' => trim($staff->firstname.' '.$staff->lastname),
                ]);
            });
        } catch (Throwable $exception) {
            $storage->delete($stored['path']);

            throw $exception;
        }

        return redirect(route('staff.invoices.show', $invoice).'#invoice-attachments')
            ->with('status', 'Invoice attachment uploaded privately. Email was not sent.');
    }

    public function destroyAttachment(Request $request, Invoice $invoice, int $attachment, PrivateAttachmentStorage $storage): RedirectResponse
    {
        $staff = $this->authorizeAttachmentWrite($request, $invoice);
        $file = DB::connection('legacy')->table('files')->where('id', $attachment)
            ->where('rel_type', 'invoice')->where('rel_id', $invoice->getKey())->first();
        abort_unless($file !== null && ($staff->isAdministrator() || (int) $file->staffid === (int) $staff->getKey()), 404);
        $path = $storage->path('invoices', (int) $invoice->getKey(), $file);
        abort_unless($path !== null, 404);
        $trashPath = null;
        try {
            DB::connection('legacy')->transaction(function () use ($invoice, $staff, $attachment, $storage, $path, &$trashPath): void {
                $record = DB::connection('legacy')->table('files')->where('id', $attachment)
                    ->where('rel_type', 'invoice')->where('rel_id', $invoice->getKey())->lockForUpdate()->first();
                abort_unless($record !== null && ($staff->isAdministrator() || (int) $record->staffid === (int) $staff->getKey()), 404);
                $trashPath = $storage->moveToTrash($path, 'invoices', (int) $invoice->getKey());
                DB::connection('legacy')->table('files')->where('id', $attachment)->delete();
                DB::connection('legacy')->table('activity_log')->insert([
                    'description' => 'Invoice Attachment Deleted [InvoiceID: '.$invoice->getKey().']',
                    'staffid' => (string) $staff->getKey(), 'date' => now()->toDateTimeString(),
                ]);
            });
        } catch (Throwable $exception) {
            if ($trashPath !== null) {
                $storage->restore($trashPath, $path);
            }

            throw $exception;
        }

        return redirect(route('staff.invoices.show', $invoice).'#invoice-attachments')
            ->with('status', 'Invoice attachment moved to private recovery storage.');
    }

    public function storeNote(Request $request, Invoice $invoice): RedirectResponse
    {
        $this->authorizeNoteCutover();
        /** @var Staff $staff */
        $staff = $request->user('staff');
        $this->authorizeInvoice($staff, $invoice);
        $data = $request->validate(['description' => ['required', 'string', 'max:10000']]);

        DB::connection('legacy')->transaction(function () use ($invoice, $staff, $data): void {
            DB::connection('legacy')->table('notes')->insert([
                'rel_type' => 'invoice',
                'rel_id' => $invoice->getKey(),
                'description' => nl2br(trim($data['description'])),
                'addedfrom' => $staff->getKey(),
                'dateadded' => now()->toDateTimeString(),
            ]);
        });

        return redirect(route('staff.invoices.show', $invoice).'#invoice-notes')->with('status', 'Note added.');
    }

    public function updateNote(Request $request, Invoice $invoice, int $note): RedirectResponse
    {
        $this->authorizeNoteCutover();
        /** @var Staff $staff */
        $staff = $request->user('staff');
        $this->authorizeInvoice($staff, $invoice);
        $record = $this->editableNote($staff, $invoice, $note);
        $data = $request->validate(['description' => ['required', 'string', 'max:10000']]);

        DB::connection('legacy')->transaction(function () use ($record, $data): void {
            DB::connection('legacy')->table('notes')->where('id', $record->id)
                ->update(['description' => nl2br(trim($data['description']))]);
        });

        return redirect(route('staff.invoices.show', $invoice).'#invoice-notes')->with('status', 'Note updated.');
    }

    public function destroyNote(Request $request, Invoice $invoice, int $note): RedirectResponse
    {
        $this->authorizeNoteCutover();
        /** @var Staff $staff */
        $staff = $request->user('staff');
        $this->authorizeInvoice($staff, $invoice);
        $record = $this->editableNote($staff, $invoice, $note);

        DB::connection('legacy')->transaction(function () use ($record): void {
            DB::connection('legacy')->table('notes')->where('id', $record->id)->delete();
        });

        return redirect(route('staff.invoices.show', $invoice).'#invoice-notes')->with('status', 'Note deleted.');
    }

    private function workspace(Request $request, InvoicePresentation $presentation, PrivateAttachmentStorage $storage, ?Invoice $selectedInvoice = null): View
    {
        /** @var Staff $staff */
        $staff = $request->user('staff');
        $this->authorizeDirectory($staff);
        if ($selectedInvoice) {
            abort_unless($this->visibleInvoices($staff)->whereKey($selectedInvoice->getKey())->exists(), 403);
        }
        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in([1, 2, 3, 4, 5, 6])],
            'client_id' => ['nullable', 'integer', 'min:1'],
        ]);
        $search = trim($validated['q'] ?? '');
        $status = isset($validated['status']) ? (int) $validated['status'] : null;
        $clientId = isset($validated['client_id']) ? (int) $validated['client_id'] : null;

        $invoices = $this->visibleInvoices($staff)
            ->with(['customer:userid,company', 'currencyRecord:id,name,symbol,decimal_separator,thousand_separator,placement'])
            ->when($search !== '', fn (Builder $query) => $query->where(function (Builder $query) use ($search): void {
                $query->where('formatted_number', 'like', '%'.$search.'%');
                if (ctype_digit($search)) {
                    $query->orWhere('number', (int) $search);
                }
            }))
            ->when($status !== null, fn (Builder $query) => $query->where('status', $status))
            ->when($clientId !== null, fn (Builder $query) => $query->where('clientid', $clientId))
            ->orderByDesc('date')->orderByDesc('id')
            ->paginate(25)->withQueryString();

        $selectedInvoice ??= $invoices->first();
        if ($selectedInvoice) {
            $this->loadInvoiceDetails($selectedInvoice);
        }
        $recentActivity = $selectedInvoice
            ? DB::connection('legacy')->table('sales_activity')
                ->where('rel_type', 'invoice')->where('rel_id', $selectedInvoice->getKey())
                ->orderByDesc('id')->limit(20)->get(['id', 'description', 'full_name', 'date'])
            : collect();
        $relatedTasks = collect();
        $reminders = collect();
        $notes = collect();
        $trackedEmails = collect();
        $views = collect();
        $attachments = collect();
        if ($selectedInvoice) {
            $invoiceId = $selectedInvoice->getKey();
            if (Schema::connection('legacy')->hasTable('tasks')) {
                $relatedTasks = Task::query()->where('rel_type', 'invoice')->where('rel_id', $invoiceId)
                    ->when(! $staff->canPerform('view', 'tasks'), function (Builder $query) use ($staff): void {
                        $query->where(function (Builder $query) use ($staff): void {
                            $query->where('addedfrom', $staff->getKey())->where('is_added_from_contact', false)
                                ->orWhere('is_public', true);
                            if (Schema::connection('legacy')->hasTable('task_assigned')) {
                                $query->orWhereIn('id', DB::connection('legacy')->table('task_assigned')->select('taskid')->where('staffid', $staff->getKey()));
                            }
                            if (Schema::connection('legacy')->hasTable('task_followers')) {
                                $query->orWhereIn('id', DB::connection('legacy')->table('task_followers')->select('taskid')->where('staffid', $staff->getKey()));
                            }
                        });
                    })
                    ->orderByDesc('dateadded')->limit(50)->get(['id', 'name', 'status', 'startdate', 'duedate']);
            }
            if (Schema::connection('legacy')->hasTable('reminders')) {
                $reminders = DB::connection('legacy')->table('reminders')->where('rel_type', 'invoice')->where('rel_id', $invoiceId)
                    ->where(function ($query) use ($staff): void {
                        $query->where('staff', $staff->getKey())->orWhere('creator', $staff->getKey());
                    })->orderByDesc('date')->limit(50)->get(['id', 'description', 'date', 'isnotified']);
            }
            if (Schema::connection('legacy')->hasTable('notes')) {
                $notes = DB::connection('legacy')->table('notes')->where('rel_type', 'invoice')->where('rel_id', $invoiceId)
                    ->orderByDesc('dateadded')->limit(50)->get(['id', 'description', 'dateadded', 'addedfrom']);
            }
            if (Schema::connection('legacy')->hasTable('tracked_mails')) {
                $trackedEmails = DB::connection('legacy')->table('tracked_mails')->where('rel_type', 'invoice')->where('rel_id', $invoiceId)
                    ->orderByDesc('date')->limit(50)->get(['id', 'subject', 'email', 'date']);
            }
            if (Schema::connection('legacy')->hasTable('views_tracking')) {
                $views = DB::connection('legacy')->table('views_tracking')->where('rel_type', 'invoice')->where('rel_id', $invoiceId)
                    ->orderByDesc('date')->limit(50)->get(['id', 'date', 'view_ip']);
            }
            if (Schema::connection('legacy')->hasTable('files')) {
                $attachments = DB::connection('legacy')->table('files')
                    ->where('rel_type', 'invoice')->where('rel_id', $invoiceId)
                    ->orderByDesc('id')->limit(100)
                    ->get(['id', 'file_name', 'external', 'dateadded', 'visible_to_customer', 'staffid']);
            }
        }

        $statusCounts = $this->visibleInvoices($staff)
            ->selectRaw('status, COUNT(*) as aggregate')->groupBy('status')
            ->pluck('aggregate', 'status')->all();
        $totalInvoices = array_sum($statusCounts);
        $selectedIsOutsidePage = $selectedInvoice && ! $invoices->contains('id', $selectedInvoice->getKey());
        $mergeableInvoices = $selectedInvoice && $search === '' && $status === null && $clientId === null
            && ! in_array($selectedInvoice->status, [2, 3, 5], true)
            ? $this->visibleInvoices($staff)->where('clientid', $selectedInvoice->clientid)
                ->whereKeyNot($selectedInvoice->getKey())->whereIn('status', [1, 4, 6])
                ->with('currencyRecord:id,name,symbol,decimal_separator,thousand_separator,placement')
                ->orderByDesc('date')->limit(5)->get()
            : collect();
        $company = $this->companyOptions();

        $padding = $this->numberPadding();
        $removeZeroDecimals = $this->removeZeroDecimals();
        $canSeePayments = $staff->canPerform('view', 'payments')
            || $staff->canPerform('view_own', 'invoices') || $this->assignedInvoicesVisible();
        $noteWritesEnabled = (bool) config('legacy.sales.invoice_notes_enabled')
            && config('legacy.database.writes_enabled') && ! config('legacy.database.read_only');
        $canRecordPayment = (bool) config('legacy.sales.payments_enabled')
            && config('legacy.database.writes_enabled') && ! config('legacy.database.read_only')
            && $staff->canPerform('create', 'payments') && $selectedInvoice
            && ! in_array((int) $selectedInvoice->status, [2, 5, 6], true);
        $downloadableAttachmentIds = $selectedInvoice
            ? $attachments->filter(fn (object $attachment): bool => $storage->path('invoices', (int) $selectedInvoice->getKey(), $attachment) !== null)->pluck('id')->all()
            : [];
        $attachmentWritesEnabled = $selectedInvoice && $this->attachmentWritesEnabled()
            && $this->mayEditInvoice($staff, $selectedInvoice);

        return view('admin.invoices.index', compact(
            'invoices', 'selectedInvoice', 'selectedIsOutsidePage', 'mergeableInvoices', 'recentActivity', 'company',
            'statusCounts', 'totalInvoices', 'presentation', 'padding', 'removeZeroDecimals',
            'search', 'status', 'clientId', 'canSeePayments', 'canRecordPayment', 'noteWritesEnabled', 'relatedTasks', 'reminders', 'notes', 'trackedEmails', 'views', 'attachments', 'downloadableAttachmentIds', 'attachmentWritesEnabled',
        ));
    }

    private function loadInvoiceDetails(Invoice $invoice): void
    {
        $invoice->load([
            'customer',
            'currencyRecord:id,name,symbol,decimal_separator,thousand_separator,placement',
            'saleAgent:staffid,firstname,lastname',
            'items' => fn ($query) => $query->with('taxes')->orderBy('item_order')->orderBy('id'),
            'payments' => fn ($query) => $query->with('paymentModeRecord:id,name')->orderBy('id'),
            'appliedCredits' => fn ($query) => $query->orderBy('id'),
        ]);
    }

    private function companyOptions(): array
    {
        return LegacyOption::query()->whereIn('name', [
            'invoice_company_name', 'invoice_company_address', 'invoice_company_city',
            'invoice_company_postal_code', 'invoice_company_phonenumber', 'company_vat',
        ])->pluck('value', 'name')->all();
    }

    private function authorizeDirectory(Staff $staff): void
    {
        abort_unless($staff->canPerform('view', 'invoices')
            || $staff->canPerform('view_own', 'invoices')
            || $this->assignedInvoicesVisible(), 403);
    }

    private function authorizeInvoice(Staff $staff, Invoice $invoice): void
    {
        $this->authorizeDirectory($staff);
        abort_unless($this->visibleInvoices($staff)->whereKey($invoice->getKey())->exists(), 403);
    }

    private function authorizeAttachmentWrite(Request $request, Invoice $invoice): Staff
    {
        abort_unless(config('legacy.sales.invoice_attachments_enabled'), 503, 'Invoice attachment writes are not enabled for this cutover.');
        /** @var Staff $staff */
        $staff = $request->user('staff');
        $this->authorizeInvoice($staff, $invoice);
        abort_unless($this->mayEditInvoice($staff, $invoice), 403);

        return $staff;
    }

    private function mayEditInvoice(Staff $staff, Invoice $invoice): bool
    {
        return $staff->canPerform('edit', 'invoices')
            || ($staff->canPerform('edit_own', 'invoices') && (int) $invoice->addedfrom === (int) $staff->getKey());
    }

    private function attachmentWritesEnabled(): bool
    {
        return (bool) config('legacy.sales.invoice_attachments_enabled')
            && config('legacy.database.writes_enabled') && ! config('legacy.database.read_only');
    }

    private function authorizeNoteCutover(): void
    {
        abort_unless(config('legacy.sales.invoice_notes_enabled'), 503, 'Invoice note writes are not enabled for this cutover.');
    }

    private function editableNote(Staff $staff, Invoice $invoice, int $note): object
    {
        $record = DB::connection('legacy')->table('notes')->where('id', $note)
            ->where('rel_type', 'invoice')->where('rel_id', $invoice->getKey())->first(['id', 'addedfrom']);
        abort_unless($record, 404);
        abort_unless((int) $record->addedfrom === (int) $staff->getKey() || $staff->isAdministrator(), 403);

        return $record;
    }

    private function visibleInvoices(Staff $staff): Builder
    {
        $query = Invoice::query();
        if ($staff->canPerform('view', 'invoices')) {
            return $query;
        }

        $own = $staff->canPerform('view_own', 'invoices');
        $assigned = $this->assignedInvoicesVisible();

        return $query->where(function (Builder $query) use ($staff, $own, $assigned): void {
            if ($own) {
                $query->where('addedfrom', $staff->getKey());
            }
            if ($assigned) {
                $method = $own ? 'orWhere' : 'where';
                $query->{$method}('sale_agent', $staff->getKey());
            }
        });
    }

    private function assignedInvoicesVisible(): bool
    {
        return LegacyOption::query()->where('name', 'allow_staff_view_invoices_assigned')->value('value') === '1';
    }

    private function numberPadding(): int
    {
        return (int) (LegacyOption::query()->where('name', 'number_padding_prefixes')->value('value') ?? 4);
    }

    private function removeZeroDecimals(): bool
    {
        return LegacyOption::query()->where('name', 'remove_decimals_on_zero')->value('value') === '1';
    }
}
