<?php

namespace App\Http\Controllers;

use App\Application\Sales\InvoicePresentation;
use App\Models\Contact;
use App\Models\Invoice;
use App\Models\LegacyOption;
use App\Services\PrivateAttachmentStorage;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class ClientInvoiceController extends Controller
{
    public function index(Request $request, InvoicePresentation $presentation, ?int $status = null): View
    {
        $contact = $this->authorizedContact($request);
        abort_if($status !== null && ! in_array($status, [1, 2, 3, 4, 5, 6], true), 404);
        $invoices = $this->visibleInvoices($contact)
            ->with('currencyRecord:id,name,symbol,decimal_separator,thousand_separator,placement')
            ->when($status !== null, fn (Builder $query) => $query->where('status', $status))
            ->orderByDesc('date')->orderByDesc('id')->paginate(25);

        return view('client.invoices.index', [
            'invoices' => $invoices,
            'presentation' => $presentation,
            'padding' => $this->numberPadding(),
            'currentStatus' => $status,
            'removeZeroDecimals' => $this->removeZeroDecimals(),
            'hideDraft' => LegacyOption::query()->where('name', 'exclude_invoice_from_client_area_with_draft_status')->value('value') === '1',
        ]);
    }

    public function show(Request $request, Invoice $invoice, InvoicePresentation $presentation, PrivateAttachmentStorage $storage): View
    {
        $this->authorizeInvoice($request, $invoice);
        $this->loadDetails($invoice);
        $attachments = DB::connection('legacy')->table('files')
            ->where('rel_type', 'invoice')->where('rel_id', $invoice->getKey())
            ->where('visible_to_customer', 1)->orderByDesc('id')->limit(100)
            ->get(['id', 'file_name', 'filetype', 'external', 'dateadded']);
        $downloadableIds = $attachments
            ->filter(fn (object $file) => $storage->path('invoices', (int) $invoice->getKey(), $file) !== null)
            ->pluck('id')->all();

        return view('client.invoices.show', [
            'invoice' => $invoice,
            'presentation' => $presentation,
            'padding' => $this->numberPadding(),
            'removeZeroDecimals' => $this->removeZeroDecimals(),
            'attachments' => $attachments,
            'downloadableIds' => $downloadableIds,
        ]);
    }

    public function pdf(Request $request, Invoice $invoice, InvoicePresentation $presentation): Response
    {
        $this->authorizeInvoice($request, $invoice);
        $this->loadDetails($invoice);
        $padding = $this->numberPadding();
        $company = LegacyOption::query()->whereIn('name', [
            'invoice_company_name', 'invoice_company_address', 'invoice_company_city',
            'invoice_company_postal_code', 'invoice_company_phonenumber', 'company_vat',
        ])->pluck('value', 'name')->all();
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
            'company' => $company,
            'padding' => $padding,
            'removeZeroDecimals' => $this->removeZeroDecimals(),
        ])->render(), 'UTF-8');
        $pdf->setPaper('A4');
        $pdf->render();
        $number = $presentation->number($invoice, $padding);
        $filename = trim(preg_replace('/[^A-Za-z0-9._-]+/', '-', $number) ?? '', '.-') ?: 'invoice-'.$invoice->getKey();

        return response($pdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => ($request->boolean('download') ? 'attachment' : 'inline').'; filename="'.$filename.'.pdf"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            'X-Robots-Tag' => 'noindex, nofollow',
        ]);
    }

    public function downloadAttachment(Request $request, Invoice $invoice, int $attachment, PrivateAttachmentStorage $storage): BinaryFileResponse
    {
        $this->authorizeInvoice($request, $invoice);
        $file = DB::connection('legacy')->table('files')
            ->where('id', $attachment)->where('rel_type', 'invoice')
            ->where('rel_id', $invoice->getKey())->where('visible_to_customer', 1)
            ->first(['file_name', 'external']);
        abort_unless($file !== null, 404);
        $path = $storage->path('invoices', (int) $invoice->getKey(), $file);
        abort_unless($path !== null, 404);

        return response()->download($path, $file->file_name, [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            'X-Robots-Tag' => 'noindex, nofollow',
        ]);
    }

    private function authorizedContact(Request $request): Contact
    {
        /** @var Contact $contact */
        $contact = $request->user('client');
        abort_unless($contact->active, 403);
        abort_unless(DB::connection('legacy')->table('contact_permissions')
            ->where('userid', $contact->getKey())->where('permission_id', 1)->exists(), 403);

        return $contact;
    }

    private function authorizeInvoice(Request $request, Invoice $invoice): void
    {
        $contact = $this->authorizedContact($request);
        abort_unless($this->visibleInvoices($contact)->whereKey($invoice->getKey())->exists(), 404);
    }

    private function visibleInvoices(Contact $contact): Builder
    {
        $query = Invoice::query()->where('clientid', $contact->userid);
        if (LegacyOption::query()->where('name', 'exclude_invoice_from_client_area_with_draft_status')->value('value') === '1') {
            $query->where('status', '!=', 6);
        }

        return $query;
    }

    private function loadDetails(Invoice $invoice): void
    {
        $invoice->load([
            'customer:userid,company',
            'currencyRecord:id,name,symbol,decimal_separator,thousand_separator,placement',
            'items' => fn ($query) => $query->with('taxes')->orderBy('item_order')->orderBy('id'),
            'payments' => fn ($query) => $query->with('paymentModeRecord:id,name')->orderBy('id'),
            'appliedCredits' => fn ($query) => $query->orderBy('id'),
        ]);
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
