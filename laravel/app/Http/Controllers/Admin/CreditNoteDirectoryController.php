<?php

namespace App\Http\Controllers\Admin;

use App\Application\Sales\ApplyInvoiceCredit;
use App\Application\Sales\InvoicePresentation;
use App\Application\Sales\SalesDocumentPresentation;
use App\Http\Controllers\Controller;
use App\Models\CreditNote;
use App\Models\Invoice;
use App\Models\LegacyOption;
use App\Models\PaymentMode;
use App\Models\Staff;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

final class CreditNoteDirectoryController extends Controller
{
    public function index(Request $request, SalesDocumentPresentation $presentation): View
    {
        /** @var Staff $staff */
        $staff = $request->user('staff');
        $this->authorizeDirectory($staff);
        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in([1, 2, 3])],
            'client_id' => ['nullable', 'integer', 'min:1'],
        ]);
        $search = trim($validated['q'] ?? '');
        $status = isset($validated['status']) ? (int) $validated['status'] : null;
        $clientId = isset($validated['client_id']) ? (int) $validated['client_id'] : null;
        $notes = $this->visibleNotes($staff)
            ->with(['customer:userid,company', 'currencyRecord:id,name,symbol,decimal_separator,thousand_separator,placement'])
            ->withSum('appliedCredits as applied_total', 'amount')
            ->withSum('refunds as refunded_total', 'amount')
            ->when($search !== '', fn (Builder $query) => $query->where(function (Builder $query) use ($search): void {
                $query->where('formatted_number', 'like', '%'.$search.'%')->orWhere('reference_no', 'like', '%'.$search.'%');
                if (ctype_digit($search)) {
                    $query->orWhere('number', (int) $search);
                }
            }))
            ->when($status !== null, fn (Builder $query) => $query->where('status', $status))
            ->when($clientId !== null, fn (Builder $query) => $query->where('clientid', $clientId))
            ->orderByDesc('date')->orderByDesc('id')->paginate(25)->withQueryString();
        $padding = $this->padding();
        $removeZeroDecimals = $this->removeZeroDecimals();

        return view('admin.credit-notes.index', compact('notes', 'presentation', 'padding', 'removeZeroDecimals', 'search', 'status', 'clientId'));
    }

    public function show(Request $request, CreditNote $creditNote, SalesDocumentPresentation $presentation): View
    {
        /** @var Staff $staff */
        $staff = $request->user('staff');
        $this->authorizeDirectory($staff);
        abort_unless($this->visibleNotes($staff)->whereKey($creditNote->getKey())->exists(), 403);
        $creditNote->load([
            'customer:userid,company',
            'currencyRecord:id,name,symbol,decimal_separator,thousand_separator,placement',
            'appliedCredits' => fn ($query) => $query->orderBy('id'),
            'refunds' => fn ($query) => $query->orderBy('id'),
            'items' => fn ($query) => $query->with('taxes')->orderBy('item_order')->orderBy('id'),
        ]);
        $creditNote->loadSum('appliedCredits as applied_total', 'amount');
        $creditNote->loadSum('refunds as refunded_total', 'amount');
        $padding = $this->padding();
        $removeZeroDecimals = $this->removeZeroDecimals();
        $refundWritesEnabled = (bool) config('legacy.database.writes_enabled')
            && ! config('legacy.database.read_only')
            && (bool) config('legacy.sales.refunds_enabled');
        $canEditRefunds = $refundWritesEnabled && $staff->canPerform('edit', 'credit_notes');
        $canDeleteRefunds = $refundWritesEnabled && $staff->canPerform('delete', 'credit_notes');
        $paymentModes = $refundWritesEnabled
            ? PaymentMode::query()->where('expenses_only', 0)->where(function (Builder $query) use ($creditNote): void {
                $query->where('active', 1)->orWhereIn('id', $creditNote->refunds->pluck('payment_mode')->filter(fn ($value) => ctype_digit((string) $value)));
            })->orderBy('name')->get()
            : collect();
        $canApplyCredit = $this->creditWritesEnabled() && $staff->canPerform('edit', 'credit_notes') && $creditNote->status !== 3;
        $eligibleInvoices = collect();
        $creditSubmissionToken = null;
        if ($canApplyCredit) {
            $assigned = LegacyOption::query()->where('name', 'allow_staff_view_invoices_assigned')->value('value') === '1';
            $eligibleInvoices = Invoice::query()->where('clientid', $creditNote->clientid)->where('currency', $creditNote->currency)
                ->whereIn('status', [1, 3, 4])->when(! $staff->canPerform('view', 'invoices'), function ($query) use ($staff, $assigned): void {
                    $query->where(function ($query) use ($staff, $assigned): void {
                        $query->whereRaw('1 = 0');
                        if ($staff->canPerform('view_own', 'invoices')) {
                            $query->orWhere('addedfrom', $staff->getKey());
                        }
                        if ($assigned) {
                            $query->orWhere('sale_agent', $staff->getKey());
                        }
                    });
                })->with(['payments', 'appliedCredits', 'currencyRecord'])->orderByDesc('id')->limit(100)->get();
            $creditSubmissionToken = (string) Str::uuid();
            $forms = $request->session()->get('credit_application_forms', []);
            $forms[$creditSubmissionToken] = (int) $creditNote->getKey();
            $request->session()->put('credit_application_forms', array_slice($forms, -20, null, true));
        }
        $invoicePresentation = app(InvoicePresentation::class);

        return view('admin.credit-notes.show', compact('creditNote', 'presentation', 'padding', 'removeZeroDecimals', 'refundWritesEnabled', 'canEditRefunds', 'canDeleteRefunds', 'paymentModes', 'canApplyCredit', 'eligibleInvoices', 'creditSubmissionToken', 'invoicePresentation'));
    }

    public function applyCredit(Request $request, CreditNote $creditNote, ApplyInvoiceCredit $credits): RedirectResponse
    {
        abort_unless($this->creditWritesEnabled(), 503);
        $staff = $request->user('staff');
        $this->authorizeDirectory($staff);
        abort_unless($staff->canPerform('edit', 'credit_notes') && $this->visibleNotes($staff)->whereKey($creditNote->getKey())->exists(), 403);
        $data = $request->validate([
            'invoice_id' => ['required', 'integer', 'min:1'],
            'amount' => ['required', 'regex:/^\d{1,9}(?:\.\d{1,2})?$/', 'numeric', 'gt:0'],
            'submission_token' => ['required', 'uuid'],
        ]);
        $token = $data['submission_token'];
        if ($request->session()->get('credit_application_completed.'.$token) === (int) $creditNote->getKey()) {
            return redirect()->route('staff.credit-notes.show', $creditNote);
        }
        abort_unless($request->session()->get('credit_application_forms.'.$token) === (int) $creditNote->getKey(), 419);
        $credits->apply($creditNote, (int) $data['invoice_id'], (string) $data['amount'], $staff);
        $request->session()->forget('credit_application_forms.'.$token);
        $completed = $request->session()->get('credit_application_completed', []);
        $completed[$token] = (int) $creditNote->getKey();
        $request->session()->put('credit_application_completed', array_slice($completed, -20, null, true));

        return redirect()->route('staff.credit-notes.show', $creditNote)->with('status', 'Credit applied to invoice.');
    }

    private function creditWritesEnabled(): bool
    {
        return config('legacy.sales.credits_enabled') && config('legacy.database.writes_enabled') && ! config('legacy.database.read_only');
    }

    private function authorizeDirectory(Staff $staff): void
    {
        abort_unless($staff->canPerform('view', 'credit_notes') || $staff->canPerform('view_own', 'credit_notes'), 403);
    }

    private function visibleNotes(Staff $staff): Builder
    {
        $query = CreditNote::query();

        return $staff->canPerform('view', 'credit_notes') ? $query : $query->where('addedfrom', $staff->getKey());
    }

    private function padding(): int
    {
        return (int) (LegacyOption::query()->where('name', 'number_padding_prefixes')->value('value') ?? 4);
    }

    private function removeZeroDecimals(): bool
    {
        return LegacyOption::query()->where('name', 'remove_decimals_on_zero')->value('value') === '1';
    }
}
