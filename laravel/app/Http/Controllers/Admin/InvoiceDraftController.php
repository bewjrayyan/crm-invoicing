<?php

namespace App\Http\Controllers\Admin;

use App\Application\Sales\SaveInvoiceDraft;
use App\Http\Controllers\Controller;
use App\Models\Currency;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\PaymentMode;
use App\Models\Staff;
use App\Models\Tax;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class InvoiceDraftController extends Controller
{
    public function create(Request $request): View
    {
        $this->authorizeWrite($request, 'create');

        return $this->form(null);
    }

    public function edit(Request $request, Invoice $invoice): View
    {
        $staff = $this->authorizeWrite($request, 'edit');
        $this->authorizeDraft($invoice, $staff);

        return $this->form($invoice);
    }

    public function store(Request $request, SaveInvoiceDraft $writer): RedirectResponse
    {
        $staff = $this->authorizeWrite($request, 'create');
        $invoiceId = $writer->save($this->validatedData($request), $staff);

        return redirect()->route('staff.invoices.show', $invoiceId)->with('status', 'Invoice saved.');
    }

    public function update(Request $request, Invoice $invoice, SaveInvoiceDraft $writer): RedirectResponse
    {
        $staff = $this->authorizeWrite($request, 'edit');
        $this->authorizeDraft($invoice, $staff);
        $invoiceId = $writer->save($this->validatedData($request), $staff, $invoice);

        return redirect()->route('staff.invoices.show', $invoiceId)->with('status', 'Invoice updated.');
    }

    private function form(?Invoice $invoice): View
    {
        $invoice?->load(['items.taxes', 'customer']);
        $customers = Customer::query()->where('active', true)->orderBy('company')->get(['userid', 'company', 'default_currency']);
        $currencies = Currency::query()->orderBy('name')->get(['id', 'name', 'symbol', 'isdefault']);
        $taxes = Tax::query()->orderBy('name')->get(['id', 'name', 'taxrate']);
        $paymentModes = PaymentMode::query()->where('active', true)->where('expenses_only', false)->orderBy('name')->get(['id', 'name', 'selected_by_default']);
        $staff = Staff::query()->where('active', true)->where('is_not_staff', false)->orderBy('firstname')->get(['staffid', 'firstname', 'lastname']);
        $canIssue = config('legacy.sales.invoice_issue_enabled');

        return view('admin.invoices.form', compact('invoice', 'customers', 'currencies', 'taxes', 'paymentModes', 'staff', 'canIssue'));
    }

    private function authorizeWrite(Request $request, string $capability): Staff
    {
        abort_unless(config('legacy.sales.invoice_drafts_enabled'), 503, 'Invoice draft writes are not enabled for this cutover.');

        /** @var Staff $staff */
        $staff = $request->user('staff');
        abort_unless($staff->canPerform($capability, 'invoices'), 403);

        return $staff;
    }

    private function authorizeDraft(Invoice $invoice, Staff $staff): void
    {
        abort_unless($invoice->status === 6, 409, 'Only draft invoices can be edited.');
        abort_unless($staff->isAdministrator() || (int) $invoice->addedfrom === (int) $staff->getKey(), 403);
    }

    /** @return array<string, mixed> */
    private function validatedData(Request $request): array
    {
        $data = $request->validate([
            'intent' => ['required', Rule::in(['draft', 'issue'])],
            'clientid' => ['required', 'integer', Rule::exists('legacy.clients', 'userid')->where('active', 1)],
            'currency' => ['required', 'integer', Rule::exists('legacy.currencies', 'id')],
            'date' => ['required', 'date_format:Y-m-d'],
            'duedate' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date'],
            'sale_agent' => ['nullable', 'integer', Rule::exists('legacy.staff', 'staffid')],
            'discount_type' => ['required', Rule::in(['before_tax', 'after_tax'])],
            'discount_percent' => ['nullable', 'numeric', 'between:0,100', 'regex:/^\d{1,3}(?:\.\d{1,2})?$/'],
            'discount_total' => ['nullable', 'numeric', 'between:0,999999999.99', 'regex:/^\d{1,9}(?:\.\d{1,2})?$/'],
            'adjustment' => ['nullable', 'numeric', 'between:-999999999.99,999999999.99', 'regex:/^-?\d{1,9}(?:\.\d{1,2})?$/'],
            'clientnote' => ['nullable', 'string', 'max:20000'],
            'adminnote' => ['nullable', 'string', 'max:20000'],
            'terms' => ['nullable', 'string', 'max:20000'],
            'include_shipping' => ['nullable', 'boolean'],
            'payment_modes' => ['nullable', 'array'],
            'payment_modes.*' => ['integer', 'distinct', Rule::exists('legacy.payment_modes', 'id')->where('active', 1)],
            'items' => ['required', 'array', 'min:1', 'max:30'],
            'items.*.description' => ['nullable', 'string', 'max:10000'],
            'items.*.long_description' => ['nullable', 'string', 'max:20000'],
            'items.*.qty' => ['nullable', 'required_with:items.*.description', 'numeric', 'gt:0', 'lte:999999', 'regex:/^\d{1,6}(?:\.\d{1,2})?$/'],
            'items.*.rate' => ['nullable', 'required_with:items.*.description', 'numeric', 'min:0', 'lte:999999', 'regex:/^\d{1,6}(?:\.\d{1,2})?$/'],
            'items.*.unit' => ['nullable', 'string', 'max:40'],
            'items.*.tax_ids' => ['nullable', 'array', 'max:10'],
            'items.*.tax_ids.*' => ['integer', 'distinct', Rule::exists('legacy.taxes', 'id')],
        ]);
        if ($data['intent'] === 'issue') {
            abort_unless(config('legacy.sales.invoice_issue_enabled'), 503, 'Invoice issuing is not enabled for this cutover.');
        }

        return $data;
    }
}
