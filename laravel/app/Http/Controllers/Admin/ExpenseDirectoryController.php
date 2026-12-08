<?php

namespace App\Http\Controllers\Admin;

use App\Application\Customers\CustomerCustomFields;
use App\Application\Expenses\CopyExpense;
use App\Application\Expenses\ExpensePresentation;
use App\Application\Expenses\ExpenseTotals;
use App\Application\Expenses\SaveExpenseRecord;
use App\Application\Sales\SalesDocumentPresentation;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveExpenseRecordRequest;
use App\Infrastructure\Legacy\LegacyClock;
use App\Models\Currency;
use App\Models\Customer;
use App\Models\Expense;
use App\Models\ExpenseAttachment;
use App\Models\ExpenseCategory;
use App\Models\LegacyOption;
use App\Models\PaymentMode;
use App\Models\Project;
use App\Models\Staff;
use App\Models\Tax;
use App\Services\PrivateAttachmentStorage;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

final class ExpenseDirectoryController extends Controller
{
    public function index(Request $request, ExpensePresentation $presentation, ExpenseTotals $expenseTotals, SalesDocumentPresentation $money): View
    {
        /** @var Staff $staff */
        $staff = $request->user('staff');
        $this->authorizeDirectory($staff);
        $data = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'category' => ['nullable', 'integer', 'min:1'],
            'client_id' => ['nullable', 'integer', 'min:1'],
            'year' => ['nullable', 'integer', 'between:1900,2100'],
            'billable' => ['nullable', Rule::in([0, 1])],
            'summary_currency' => ['nullable', 'integer', Rule::exists('legacy.currencies', 'id')],
        ]);
        $search = trim($data['q'] ?? '');
        $categoryId = isset($data['category']) ? (int) $data['category'] : null;
        $clientId = isset($data['client_id']) ? (int) $data['client_id'] : null;
        $year = isset($data['year']) ? (int) $data['year'] : null;
        $billable = isset($data['billable']) ? (int) $data['billable'] : null;
        $expenses = $this->visibleExpenses($staff)
            ->with([
                'categoryRecord:id,name', 'currencyRecord:id,name,symbol,decimal_separator,thousand_separator,placement',
                'customer:userid,company', 'project:id,name', 'invoice:id,status',
                'firstTax:id,name,taxrate', 'secondTax:id,name,taxrate', 'receipt:id,rel_id,rel_type,file_name',
            ])
            ->when($search !== '', fn (Builder $query) => $query->where(function (Builder $query) use ($search): void {
                $query->where('expense_name', 'like', '%'.$search.'%')->orWhere('reference_no', 'like', '%'.$search.'%');
            }))
            ->when($categoryId !== null, fn (Builder $query) => $query->where('category', $categoryId))
            ->when($clientId !== null, fn (Builder $query) => $query->where('clientid', $clientId))
            ->when($year !== null, fn (Builder $query) => $query->whereBetween('date', [$year.'-01-01', $year.'-12-31']))
            ->when($billable !== null, fn (Builder $query) => $query->where('billable', $billable))
            ->orderByDesc('date')->orderByDesc('id')->paginate(25)->withQueryString();
        $categories = ExpenseCategory::query()->orderBy('name')->get(['id', 'name']);
        $removeZeroDecimals = $this->removeZeroDecimals();
        $currencies = Currency::query()->orderByDesc('isdefault')->orderBy('name')->get([
            'id', 'name', 'symbol', 'isdefault', 'decimal_separator', 'thousand_separator', 'placement',
        ]);
        $customerCurrencyId = $clientId === null ? 0 : (int) Customer::query()
            ->whereKey($clientId)->value('default_currency');
        $summaryCurrency = $currencies->firstWhere('id', (int) ($data['summary_currency'] ?? $customerCurrencyId))
            ?? $currencies->firstWhere('isdefault', true) ?? $currencies->first();
        $summaryYear = $year ?? (int) now()->format('Y');
        $totals = $summaryCurrency
            ? $expenseTotals->calculate($staff, $summaryCurrency, $summaryYear, $clientId) : [];

        return view('admin.expenses.index', compact('expenses', 'presentation', 'categories', 'search', 'categoryId', 'clientId', 'year', 'billable', 'removeZeroDecimals', 'currencies', 'summaryCurrency', 'summaryYear', 'totals', 'money'));
    }

    public function show(Request $request, Expense $expense, ExpensePresentation $presentation, PrivateAttachmentStorage $storage): View
    {
        /** @var Staff $staff */
        $staff = $request->user('staff');
        $this->authorizeDirectory($staff);
        abort_unless($this->visibleExpenses($staff)->whereKey($expense->getKey())->exists(), 403);
        $expense->load([
            'categoryRecord:id,name', 'currencyRecord:id,name,symbol,decimal_separator,thousand_separator,placement',
            'customer:userid,company', 'project:id,name', 'invoice:id,status',
            'paymentModeRecord:id,name', 'firstTax:id,name,taxrate', 'secondTax:id,name,taxrate',
            'receipt:id,rel_id,rel_type,file_name,staffid',
            'childExpenses' => function (HasMany $query) use ($staff): void {
                if (! $staff->canPerform('view', 'expenses')) {
                    $query->where('addedfrom', $staff->getKey());
                }
                $query->with('categoryRecord:id,name')->orderByDesc('date')->orderByDesc('id');
            },
        ]);
        $removeZeroDecimals = $this->removeZeroDecimals();

        $canCopy = $this->copyEnabled() && $staff->canPerform('create', 'expenses');
        $receiptAvailable = $expense->receipt !== null
            && $storage->path('expenses', (int) $expense->getKey(), $expense->receipt) !== null;
        $receiptWritesEnabled = $this->receiptWritesEnabled()
            && $this->mayEditExpense($staff, $expense);
        $canEdit = $this->recordWritesEnabled() && $this->mayEditExpense($staff, $expense)
            && $expense->invoiceid === null && ! $expense->recurring && $expense->recurring_from === null;

        return view('admin.expenses.show', compact('expense', 'presentation', 'removeZeroDecimals', 'canCopy', 'canEdit', 'receiptAvailable', 'receiptWritesEnabled', 'staff'));
    }

    public function create(Request $request, CustomerCustomFields $customFields): View
    {
        /** @var Staff $staff */
        $staff = $request->user('staff');
        abort_unless($staff->canPerform('create', 'expenses'), 403);

        return $this->form(null, $staff, $customFields);
    }

    public function edit(Request $request, Expense $expense, CustomerCustomFields $customFields): View
    {
        /** @var Staff $staff */
        $staff = $request->user('staff');
        $this->authorizeDirectory($staff);
        abort_unless($this->mayEditExpense($staff, $expense), 403);
        abort_unless($this->visibleExpenses($staff)->whereKey($expense->getKey())->exists(), 403);
        abort_unless($expense->invoiceid === null && ! $expense->recurring
            && $expense->recurring_from === null, 409, 'Invoiced or recurring expenses cannot be edited in Laravel yet.');

        return $this->form($expense, $staff, $customFields);
    }

    public function store(SaveExpenseRecordRequest $request, SaveExpenseRecord $save, CustomerCustomFields $customFields): RedirectResponse
    {
        abort_unless($this->recordWritesEnabled(), 503, 'Expense record writes are not enabled for this cutover.');
        /** @var Staff $staff */
        $staff = $request->user('staff');
        $this->assertRequiredFieldsAvailable($staff);
        $fields = $customFields->fields($staff, editable: true, fieldTo: 'expenses');
        $expense = $save->handle($request->validated(), $staff, $fields,
            $customFields->validate($request, $fields, fieldTo: 'expenses'));

        return to_route('staff.expenses.show', $expense)->with('status', 'Expense added. Recurring schedules, project activity and module hooks were not run.');
    }

    public function update(SaveExpenseRecordRequest $request, Expense $expense, SaveExpenseRecord $save, CustomerCustomFields $customFields): RedirectResponse
    {
        abort_unless($this->recordWritesEnabled(), 503, 'Expense record writes are not enabled for this cutover.');
        /** @var Staff $staff */
        $staff = $request->user('staff');
        abort_unless($this->visibleExpenses($staff)->whereKey($expense->getKey())->exists(), 403);
        $fields = $customFields->fields($staff, editable: true, fieldTo: 'expenses');
        $save->handle($request->validated(), $staff, $fields,
            $customFields->validate($request, $fields, fieldTo: 'expenses'), $expense);

        return to_route('staff.expenses.show', $expense)->with('status', 'Expense updated. Project activity and module hooks were not run.');
    }

    private function form(?Expense $expense, Staff $staff, CustomerCustomFields $customFields): View
    {
        $fields = $customFields->fields($staff, editable: true, fieldTo: 'expenses');
        $requiredHidden = $expense === null && ! $staff->isAdministrator()
            && DB::connection('legacy')->table('customfields')->where('fieldto', 'expenses')
                ->where('active', 1)->where('required', 1)->where('only_admin', 1)->exists();

        return view('admin.expenses.form', [
            'expense' => $expense,
            'categories' => ExpenseCategory::query()->orderBy('name')->get(['id', 'name']),
            'currencies' => Currency::query()->orderByDesc('isdefault')->orderBy('name')->get(['id', 'name', 'symbol', 'isdefault']),
            'taxes' => Tax::query()->orderBy('name')->get(['id', 'name', 'taxrate']),
            'paymentModes' => PaymentMode::query()->where('invoices_only', '!=', 1)->orderBy('name')->get(['id', 'name']),
            'customers' => Customer::query()->orderBy('company')->get(['userid', 'company']),
            'projects' => Project::query()->orderBy('name')->get(['id', 'name', 'clientid']),
            'fields' => $fields,
            'customFields' => $customFields,
            'fieldValues' => $expense ? $customFields->values((int) $expense->getKey(), $fields, 'expenses') : [],
            'writesEnabled' => $this->recordWritesEnabled() && ! $requiredHidden,
            'requiredHidden' => $requiredHidden,
        ]);
    }

    private function assertRequiredFieldsAvailable(Staff $staff): void
    {
        abort_if(! $staff->isAdministrator() && DB::connection('legacy')->table('customfields')
            ->where('fieldto', 'expenses')->where('active', 1)->where('required', 1)
            ->where('only_admin', 1)->exists(), 503, 'Expense creation requires administrator-only custom fields.');
    }

    public function copy(Request $request, Expense $expense, CopyExpense $copier): RedirectResponse
    {
        abort_unless($this->copyEnabled(), 503, 'Expense copying is not enabled for this cutover.');

        /** @var Staff $staff */
        $staff = $request->user('staff');
        abort_unless($staff->canPerform('create', 'expenses'), 403);
        $this->authorizeDirectory($staff);
        abort_unless($this->visibleExpenses($staff)->whereKey($expense->getKey())->exists(), 403);

        $copyId = $copier->copy($expense, $staff);

        return redirect()->route('staff.expenses.show', $copyId)->with('status', 'Expense copied.');
    }

    public function download(Request $request, ExpenseAttachment $attachment, PrivateAttachmentStorage $storage): BinaryFileResponse
    {
        /** @var Staff $staff */
        $staff = $request->user('staff');
        $this->authorizeDirectory($staff);
        abort_unless($attachment->rel_type === 'expense'
            && $this->visibleExpenses($staff)->whereKey($attachment->rel_id)->exists(), 404);

        $path = $storage->path('expenses', (int) $attachment->rel_id, $attachment);
        abort_if($path === null, 404);

        return response()->download($path, $attachment->file_name, [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function storeReceipt(Request $request, Expense $expense, LegacyClock $clock, PrivateAttachmentStorage $storage): RedirectResponse
    {
        $staff = $this->authorizeReceiptWrite($request, $expense);
        abort_if(DB::connection('legacy')->table('files')->where('rel_type', 'expense')
            ->where('rel_id', $expense->getKey())->exists(), 409, 'Delete the existing receipt before uploading another.');
        $request->validate([
            'file' => ['required', 'file', 'max:10240',
                'mimes:jpg,jpeg,png,gif,pdf,doc,docx,xls,xlsx,zip,rar,mp4,txt',
                'extensions:jpg,jpeg,png,gif,pdf,doc,docx,xls,xlsx,zip,rar,mp4,txt'],
        ]);
        $file = $request->file('file');
        $allowed = array_map('trim', explode(',', strtolower((string) LegacyOption::query()->where('name', 'allowed_files')->value('value'))));
        if (! in_array('.'.strtolower($file->getClientOriginalExtension()), $allowed, true)) {
            throw ValidationException::withMessages(['file' => 'This file type is not enabled in the legacy settings.']);
        }
        $stored = $storage->store('expenses', (int) $expense->getKey(), $file);
        try {
            DB::connection('legacy')->transaction(function () use ($expense, $staff, $file, $stored, $clock): void {
                DB::connection('legacy')->table('expenses')->where('id', $expense->getKey())->lockForUpdate()->first();
                abort_if(DB::connection('legacy')->table('files')->where('rel_type', 'expense')
                    ->where('rel_id', $expense->getKey())->exists(), 409, 'This expense already has a receipt.');
                DB::connection('legacy')->table('files')->insert([
                    'rel_id' => $expense->getKey(), 'rel_type' => 'expense',
                    'file_name' => $stored['file_name'], 'filetype' => substr((string) $file->getMimeType(), 0, 40),
                    'visible_to_customer' => 0, 'attachment_key' => md5(random_bytes(32)),
                    'staffid' => $staff->getKey(), 'contact_id' => 0, 'task_comment_id' => 0,
                    'dateadded' => $clock->now()->toDateTimeString(),
                ]);
            });
        } catch (Throwable $exception) {
            $storage->delete($stored['path']);

            throw $exception;
        }

        return to_route('staff.expenses.show', $expense)->with('status', 'Expense receipt uploaded privately.');
    }

    public function destroyReceipt(Request $request, Expense $expense, PrivateAttachmentStorage $storage): RedirectResponse
    {
        $staff = $this->authorizeReceiptWrite($request, $expense);
        $record = DB::connection('legacy')->table('files')->where('rel_type', 'expense')
            ->where('rel_id', $expense->getKey())->orderBy('id')->first();
        abort_unless($record !== null && ($staff->isAdministrator() || (int) $record->staffid === (int) $staff->getKey()), 404);
        $path = $storage->path('expenses', (int) $expense->getKey(), $record);
        abort_unless($path !== null, 404);
        $trashPath = null;
        try {
            DB::connection('legacy')->transaction(function () use ($expense, $staff, $record, $storage, $path, &$trashPath): void {
                $current = DB::connection('legacy')->table('files')->where('id', $record->id)
                    ->where('rel_type', 'expense')->where('rel_id', $expense->getKey())->lockForUpdate()->first();
                abort_unless($current !== null && ($staff->isAdministrator() || (int) $current->staffid === (int) $staff->getKey()), 404);
                $trashPath = $storage->moveToTrash($path, 'expenses', (int) $expense->getKey());
                DB::connection('legacy')->table('files')->where('id', $record->id)->delete();
                DB::connection('legacy')->table('activity_log')->insert([
                    'description' => 'Expense Receipt Deleted [ExpenseID: '.$expense->getKey().']',
                    'staffid' => (string) $staff->getKey(), 'date' => now()->toDateTimeString(),
                ]);
            });
        } catch (Throwable $exception) {
            if ($trashPath !== null) {
                $storage->restore($trashPath, $path);
            }

            throw $exception;
        }

        return to_route('staff.expenses.show', $expense)->with('status', 'Expense receipt moved to private recovery storage.');
    }

    private function authorizeDirectory(Staff $staff): void
    {
        abort_unless($staff->canPerform('view', 'expenses') || $staff->canPerform('view_own', 'expenses'), 403);
    }

    private function visibleExpenses(Staff $staff): Builder
    {
        $query = Expense::query();

        return $staff->canPerform('view', 'expenses') ? $query : $query->where('addedfrom', $staff->getKey());
    }

    private function removeZeroDecimals(): bool
    {
        return LegacyOption::query()->where('name', 'remove_decimals_on_zero')->value('value') === '1';
    }

    private function copyEnabled(): bool
    {
        return (bool) config('legacy.expenses.copy_enabled')
            && (bool) config('legacy.database.writes_enabled')
            && ! config('legacy.database.read_only');
    }

    private function recordWritesEnabled(): bool
    {
        return (bool) config('legacy.expenses.record_writes_enabled')
            && (bool) config('legacy.database.writes_enabled')
            && ! config('legacy.database.read_only');
    }

    private function authorizeReceiptWrite(Request $request, Expense $expense): Staff
    {
        abort_unless(config('legacy.expenses.receipt_writes_enabled'), 503, 'Expense receipt writes are not enabled for this cutover.');
        /** @var Staff $staff */
        $staff = $request->user('staff');
        $this->authorizeDirectory($staff);
        abort_unless($this->visibleExpenses($staff)->whereKey($expense->getKey())->exists(), 403);
        abort_unless($this->mayEditExpense($staff, $expense), 403);

        return $staff;
    }

    private function mayEditExpense(Staff $staff, Expense $expense): bool
    {
        return $staff->canPerform('edit', 'expenses')
            || ($staff->canPerform('edit_own', 'expenses') && (int) $expense->addedfrom === (int) $staff->getKey());
    }

    private function receiptWritesEnabled(): bool
    {
        return (bool) config('legacy.expenses.receipt_writes_enabled')
            && config('legacy.database.writes_enabled') && ! config('legacy.database.read_only');
    }
}
