<?php

namespace App\Http\Controllers\Admin;

use App\Application\Sales\InvoicePresentation;
use App\Application\Sales\ManageInvoicePayment;
use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\InvoicePayment;
use App\Models\LegacyOption;
use App\Models\PaymentMode;
use App\Models\Staff;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class PaymentDirectoryController extends Controller
{
    public function index(Request $request, InvoicePresentation $presentation): View
    {
        /** @var Staff $staff */
        $staff = $request->user('staff');
        $this->authorizeDirectory($staff);
        $validated = $request->validate(['client_id' => ['nullable', 'integer', 'min:1']]);
        $clientId = isset($validated['client_id']) ? (int) $validated['client_id'] : null;

        $payments = $this->visiblePayments($staff)
            ->with(['invoice.customer:userid,company', 'invoice.currencyRecord:id,name,symbol,decimal_separator,thousand_separator,placement', 'paymentModeRecord:id,name'])
            ->when($clientId !== null, fn (Builder $query) => $query->whereHas('invoice', fn (Builder $invoice) => $invoice->where('clientid', $clientId)))
            ->orderByDesc('date')->orderByDesc('id')
            ->paginate(25)->withQueryString();
        $padding = $this->numberPadding();
        $canSeeInvoices = $staff->canPerform('view', 'invoices')
            || $staff->canPerform('view_own', 'invoices') || $this->assignedInvoicesVisible();

        return view('admin.payments.index', compact('payments', 'presentation', 'padding', 'clientId', 'canSeeInvoices'));
    }

    public function show(Request $request, InvoicePayment $payment, InvoicePresentation $presentation): View
    {
        /** @var Staff $staff */
        $staff = $request->user('staff');
        $this->authorizeDirectory($staff);
        abort_unless($this->visiblePayments($staff)->whereKey($payment->getKey())->exists(), 403);
        $payment->load(['invoice.customer:userid,company', 'invoice.currencyRecord:id,name,symbol,decimal_separator,thousand_separator,placement', 'paymentModeRecord:id,name']);
        $padding = $this->numberPadding();
        $invoice = $payment->invoice;
        $canViewInvoice = $invoice && ($staff->canPerform('view', 'invoices')
            || ($staff->canPerform('view_own', 'invoices') && (int) $invoice->addedfrom === (int) $staff->getKey())
            || ($this->assignedInvoicesVisible() && (int) $invoice->sale_agent === (int) $staff->getKey()));

        $manual = ctype_digit((string) $payment->paymentmode) && $invoice && ! in_array((int) $invoice->status, [5, 6], true);
        $canEditPayment = $manual && $this->writesEnabled() && $staff->canPerform('edit', 'payments');
        $canDeletePayment = $manual && $this->writesEnabled() && $staff->canPerform('delete', 'payments');
        $paymentModes = $canEditPayment ? PaymentMode::query()->where(function ($query) use ($payment): void {
            $query->where(fn ($query) => $query->where('active', true)->where('expenses_only', false))->orWhere('id', $payment->paymentmode);
        })->orderBy('name')->get() : collect();

        return view('admin.payments.show', compact('payment', 'presentation', 'padding', 'canViewInvoice', 'canEditPayment', 'canDeletePayment', 'paymentModes'));
    }

    public function create(Request $request, Invoice $invoice, InvoicePresentation $presentation): View
    {
        $this->authorizeCreate($request, $invoice);
        $invoice->load(['customer', 'currencyRecord', 'payments', 'appliedCredits']);
        $paymentModes = PaymentMode::query()->where('active', true)->where('expenses_only', false)->orderBy('name')->get();
        $padding = $this->numberPadding();
        $submissionToken = (string) Str::uuid();
        $forms = $request->session()->get('invoice_payment_forms', []);
        $forms[$submissionToken] = (int) $invoice->getKey();
        $request->session()->put('invoice_payment_forms', array_slice($forms, -20, null, true));

        return view('admin.payments.create', compact('invoice', 'presentation', 'padding', 'paymentModes', 'submissionToken'));
    }

    public function store(Request $request, Invoice $invoice, ManageInvoicePayment $payments): RedirectResponse
    {
        $this->authorizeCreate($request, $invoice);
        $request->validate(['submission_token' => ['required', 'uuid'], 'do_not_send_email_template' => ['accepted']]);
        $token = $request->string('submission_token')->toString();
        if ($request->session()->get('invoice_payment_completed.'.$token) === (int) $invoice->getKey()) {
            return redirect(route('staff.invoices.show', $invoice).'#invoice-payments');
        }
        if ($request->session()->get('invoice_payment_forms.'.$token) !== (int) $invoice->getKey()) {
            throw ValidationException::withMessages(['amount' => 'This payment form has expired. Open a new payment form.']);
        }
        $payments->create($invoice, $request->user('staff'), $this->paymentData($request));
        $request->session()->forget('invoice_payment_forms.'.$token);
        $completed = $request->session()->get('invoice_payment_completed', []);
        $completed[$token] = (int) $invoice->getKey();
        $request->session()->put('invoice_payment_completed', array_slice($completed, -20, null, true));

        return redirect(route('staff.invoices.show', $invoice).'#invoice-payments')->with('status', 'Payment recorded.');
    }

    public function update(Request $request, InvoicePayment $payment, ManageInvoicePayment $payments): RedirectResponse
    {
        $this->authorizeMutation($request, $payment, 'edit');
        $payments->update($payment, $request->user('staff'), $this->paymentData($request));

        return redirect()->route('staff.payments.show', $payment)->with('status', 'Payment updated.');
    }

    public function destroy(Request $request, InvoicePayment $payment, ManageInvoicePayment $payments): RedirectResponse
    {
        $this->authorizeMutation($request, $payment, 'delete');
        $payments->delete($payment, $request->user('staff'));

        return redirect()->route('staff.payments.index')->with('status', 'Payment deleted.');
    }

    public function pdf(Request $request, InvoicePayment $payment, InvoicePresentation $presentation): Response
    {
        $staff = $request->user('staff');
        $this->authorizeDirectory($staff);
        abort_unless($this->visiblePayments($staff)->whereKey($payment->getKey())->exists(), 403);
        $payment->load(['invoice.customer', 'invoice.currencyRecord', 'invoice.payments', 'invoice.appliedCredits', 'paymentModeRecord']);
        abort_unless($payment->invoice, 404);
        $options = new Options;
        $options->setChroot(resource_path('views/admin/payments'));
        $options->setIsRemoteEnabled(false);
        $options->setIsPhpEnabled(false);
        $options->setIsJavascriptEnabled(false);
        $options->setDefaultFont('DejaVu Sans');
        $pdf = new Dompdf($options);
        $pdf->loadHtml(view('admin.payments.pdf', [
            'payment' => $payment, 'invoice' => $payment->invoice, 'presentation' => $presentation,
            'padding' => $this->numberPadding(),
            'company' => LegacyOption::query()->whereIn('name', ['invoice_company_name', 'invoice_company_address', 'invoice_company_city', 'invoice_company_postal_code', 'invoice_company_phonenumber', 'company_vat'])->pluck('value', 'name')->all(),
        ])->render(), 'UTF-8');
        $pdf->setPaper('A4');
        $pdf->render();

        return response($pdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => ($request->boolean('download') ? 'attachment' : 'inline').'; filename="PAYMENT-'.$payment->getKey().'.pdf"',
            'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff', 'X-Robots-Tag' => 'noindex, nofollow',
        ]);
    }

    private function writesEnabled(): bool
    {
        return (bool) config('legacy.sales.payments_enabled') && config('legacy.database.writes_enabled') && ! config('legacy.database.read_only');
    }

    public function batch(Request $request, InvoicePresentation $presentation): View
    {
        abort_unless($this->writesEnabled(), 503);
        $staff = $request->user('staff');
        abort_unless($staff->canPerform('create', 'payments'), 403);
        $invoices = Invoice::query()->whereIn('status', [1, 3, 4])->where('total', '>', 0)
            ->when(! $staff->canPerform('view', 'invoices'), function (Builder $query) use ($staff): void {
                $query->where(function (Builder $query) use ($staff): void {
                    $query->whereRaw('1 = 0');
                    if ($staff->canPerform('view_own', 'invoices')) {
                        $query->orWhere('addedfrom', $staff->getKey());
                    }
                    if ($this->assignedInvoicesVisible()) {
                        $query->orWhere('sale_agent', $staff->getKey());
                    }
                });
            })->with(['customer', 'currencyRecord', 'payments', 'appliedCredits'])->orderByDesc('id')->paginate(25);
        $paymentModes = PaymentMode::query()->where('active', true)->where('expenses_only', false)->orderBy('name')->get();
        $submissionToken = (string) Str::uuid();
        $request->session()->put('invoice_batch_token', $submissionToken);
        $padding = $this->numberPadding();

        return view('admin.payments.batch', compact('invoices', 'paymentModes', 'submissionToken', 'presentation', 'padding'));
    }

    public function storeBatch(Request $request, ManageInvoicePayment $payments): RedirectResponse
    {
        abort_unless($this->writesEnabled(), 503);
        abort_unless($request->user('staff')->canPerform('create', 'payments'), 403);
        $data = $request->validate([
            'submission_token' => ['required', 'uuid'],
            'selected' => ['required', 'array', 'min:1', 'max:25'],
            'selected.*' => ['required', 'integer', 'min:1', 'distinct'],
            'amounts' => ['required', 'array'],
            'amounts.*' => ['nullable', 'regex:/^\d{1,9}(?:\.\d{1,2})?$/'],
            'date' => ['required', 'date_format:Y-m-d'],
            'paymentmode' => ['required', 'regex:/^\d+$/'],
            'do_not_send_email_template' => ['accepted'],
        ]);
        if ($request->session()->get('invoice_batch_completed') === $data['submission_token']) {
            return redirect()->route('staff.invoices.index');
        }
        abort_unless($request->session()->get('invoice_batch_token') === $data['submission_token'], 419);
        $ids = array_map('intval', $data['selected']);
        sort($ids);
        DB::connection('legacy')->transaction(function () use ($ids, $data, $request, $payments): void {
            foreach ($ids as $id) {
                $invoice = Invoice::query()->whereKey($id)->lockForUpdate()->firstOrFail();
                $this->authorizeCreate($request, $invoice);
                if (empty($data['amounts'][$id])) {
                    throw ValidationException::withMessages(['amounts' => 'Enter an amount for each selected invoice.']);
                }
                $payments->create($invoice, $request->user('staff'), [
                    'amount' => $data['amounts'][$id], 'date' => $data['date'], 'paymentmode' => $data['paymentmode'],
                ]);
            }
        }, 3);
        $request->session()->forget('invoice_batch_token');
        $request->session()->put('invoice_batch_completed', $data['submission_token']);

        return redirect()->route('staff.invoices.index')->with('status', count($ids).' payments recorded.');
    }

    private function authorizeCreate(Request $request, Invoice $invoice): void
    {
        abort_unless($this->writesEnabled(), 503, 'Payment recording is not enabled.');
        $staff = $request->user('staff');
        abort_unless($staff->canPerform('create', 'payments'), 403);
        abort_unless($staff->canPerform('view', 'invoices')
            || ($staff->canPerform('view_own', 'invoices') && (int) $invoice->addedfrom === (int) $staff->getKey())
            || ($this->assignedInvoicesVisible() && (int) $invoice->sale_agent === (int) $staff->getKey()), 403);
    }

    private function authorizeMutation(Request $request, InvoicePayment $payment, string $capability): void
    {
        abort_unless($this->writesEnabled(), 503, 'Payment changes are not enabled.');
        $staff = $request->user('staff');
        $this->authorizeDirectory($staff);
        abort_unless($staff->canPerform($capability, 'payments') && $this->visiblePayments($staff)->whereKey($payment->getKey())->exists(), 403);
    }

    private function paymentData(Request $request): array
    {
        return $request->validate([
            'amount' => ['required', 'regex:/^\d{1,9}(?:\.\d{1,2})?$/', 'numeric', 'gt:0'],
            'date' => ['required', 'date_format:Y-m-d'],
            'paymentmode' => ['required', 'regex:/^\d+$/', 'max:40'],
            'transactionid' => ['nullable', 'string', 'max:191'],
            'note' => ['nullable', 'string', 'max:10000'],
        ]);
    }

    private function authorizeDirectory(Staff $staff): void
    {
        abort_unless($staff->canPerform('view', 'payments')
            || $staff->canPerform('view_own', 'invoices')
            || $this->assignedInvoicesVisible(), 403);
    }

    private function visiblePayments(Staff $staff): Builder
    {
        $query = InvoicePayment::query();
        if ($staff->canPerform('view', 'payments')) {
            return $query;
        }

        $own = $staff->canPerform('view_own', 'invoices');
        $assigned = $this->assignedInvoicesVisible();

        return $query->whereHas('invoice', function (Builder $invoice) use ($staff, $own, $assigned): void {
            $invoice->where(function (Builder $invoice) use ($staff, $own, $assigned): void {
                if ($own) {
                    $invoice->where('addedfrom', $staff->getKey());
                }
                if ($assigned) {
                    $method = $own ? 'orWhere' : 'where';
                    $invoice->{$method}('sale_agent', $staff->getKey());
                }
            });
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
}
