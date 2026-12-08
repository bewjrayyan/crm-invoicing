<?php

namespace App\Http\Controllers\Admin;

use App\Application\Customers\CustomerCustomFields;
use App\Application\Sales\InvoicePresentation;
use App\Application\Sales\SalesDocumentPresentation;
use App\Http\Controllers\Controller;
use App\Models\Contract;
use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\Estimate;
use App\Models\Invoice;
use App\Models\InvoicePayment;
use App\Models\LegacyOption;
use App\Models\Staff;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

final class CustomerDirectoryController extends Controller
{
    public function index(Request $request): View
    {
        /** @var Staff $staff */
        $staff = $request->user('staff');
        $this->authorizeDirectory($staff);

        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(['all', 'active', 'inactive'])],
            'sort' => ['nullable', Rule::in(['company', 'newest', 'contacts'])],
        ]);
        $search = trim($filters['q'] ?? '');
        $status = $filters['status'] ?? 'all';
        $sort = $filters['sort'] ?? 'company';
        $visibleCustomers = $this->visibleCustomers($staff);
        $monthStart = now()->startOfMonth();
        $nextMonth = $monthStart->copy()->addMonth();
        $metrics = [
            'total' => (clone $visibleCustomers)->count(),
            'active' => (clone $visibleCustomers)->where('active', 1)->count(),
            'contacts' => DB::connection('legacy')->table('contacts')
                ->whereIn('userid', (clone $visibleCustomers)->select('userid'))
                ->count(),
            'newThisMonth' => (clone $visibleCustomers)
                ->where('datecreated', '>=', $monthStart->toDateTimeString())
                ->where('datecreated', '<', $nextMonth->toDateTimeString())
                ->count(),
        ];
        $query = $visibleCustomers
            ->with(['contacts' => fn ($query) => $query->where('is_primary', true)])
            ->withCount('contacts')
            ->when($search !== '', function (Builder $query) use ($search): void {
                $query->where(function (Builder $matches) use ($search): void {
                    $matches->where('company', 'like', '%'.$search.'%')
                        ->orWhereHas('contacts', fn (Builder $contact) => $contact->where('email', 'like', '%'.$search.'%'));
                });
            })
            ->when($status === 'active', fn (Builder $query) => $query->where('active', 1))
            ->when($status === 'inactive', fn (Builder $query) => $query->where('active', 0));

        match ($sort) {
            'newest' => $query->orderByDesc('datecreated')->orderByDesc('userid'),
            'contacts' => $query->orderByDesc('contacts_count')->orderBy('company')->orderBy('userid'),
            default => $query->orderBy('company')->orderBy('userid'),
        };
        $customers = $query->paginate(25)->withQueryString();
        $customerRows = $customers->getCollection();
        $countryLabels = collect();
        $ownerLabels = collect();

        if (Schema::connection('legacy')->hasColumns('countries', ['country_id', 'short_name'])) {
            $countryIds = $customerRows->pluck('country')->filter(fn ($id) => (int) $id > 0)->unique();
            $countryLabels = DB::connection('legacy')->table('countries')
                ->whereIn('country_id', $countryIds)->pluck('short_name', 'country_id');
        }

        if (Schema::connection('legacy')->hasColumns('staff', ['staffid', 'firstname', 'lastname'])) {
            $ownerIds = $customerRows->pluck('addedfrom')->filter(fn ($id) => (int) $id > 0)->unique();
            $ownerLabels = DB::connection('legacy')->table('staff')
                ->whereIn('staffid', $ownerIds)
                ->get(['staffid', 'firstname', 'lastname'])
                ->mapWithKeys(fn (object $owner): array => [
                    $owner->staffid => trim($owner->firstname.' '.$owner->lastname),
                ]);
        }

        return view('admin.customers.index', compact(
            'customers', 'search', 'status', 'sort', 'metrics', 'countryLabels', 'ownerLabels',
        ));
    }

    public function show(
        Request $request,
        Customer $customer,
        CustomerCustomFields $customFields,
        InvoicePresentation $invoicePresentation,
        SalesDocumentPresentation $salesDocumentPresentation,
    ): View {
        /** @var Staff $staff */
        $staff = $request->user('staff');
        $this->authorizeDirectory($staff);
        abort_unless($this->visibleCustomers($staff)->whereKey($customer->getKey())->exists(), 403);

        $customer->load([
            'contacts' => fn ($query) => $query->orderByDesc('is_primary')->orderBy('id'),
            'groups' => fn ($query) => $query->orderBy('name'),
        ]);
        $primaryContact = $customer->contacts->firstWhere('is_primary', true) ?? $customer->contacts->first();
        $customerDisplayName = trim((string) $customer->company)
            ?: (trim(($primaryContact?->firstname ?? '').' '.($primaryContact?->lastname ?? '')) ?: 'Customer #'.$customer->getKey());
        $invoiceAssignedVisible = $this->optionEnabled('allow_staff_view_invoices_assigned');
        $estimateAssignedVisible = $this->optionEnabled('allow_staff_view_estimates_assigned');
        $canViewInvoices = Schema::connection('legacy')->hasTable('invoices')
            && ($staff->canPerform('view', 'invoices') || $staff->canPerform('view_own', 'invoices') || $invoiceAssignedVisible);
        $canViewEstimates = Schema::connection('legacy')->hasTable('estimates')
            && ($staff->canPerform('view', 'estimates') || $staff->canPerform('view_own', 'estimates') || $estimateAssignedVisible);
        $canViewContracts = Schema::connection('legacy')->hasTable('contracts')
            && ($staff->canPerform('view', 'contracts') || $staff->canPerform('view_own', 'contracts'));
        $canViewPayments = Schema::connection('legacy')->hasTable('invoicepaymentrecords')
            && Schema::connection('legacy')->hasTable('invoices')
            && ($staff->canPerform('view', 'payments') || $staff->canPerform('view_own', 'invoices') || $invoiceAssignedVisible);
        $invoiceQuery = $canViewInvoices
            ? $this->visibleCustomerDocuments(
                Invoice::query()->where('clientid', $customer->getKey()),
                $staff,
                $staff->canPerform('view', 'invoices'),
                $staff->canPerform('view_own', 'invoices'),
                $invoiceAssignedVisible,
                'addedfrom',
                'sale_agent',
            )
            : null;
        $estimateQuery = $canViewEstimates
            ? $this->visibleCustomerDocuments(
                Estimate::query()->where('clientid', $customer->getKey()),
                $staff,
                $staff->canPerform('view', 'estimates'),
                $staff->canPerform('view_own', 'estimates'),
                $estimateAssignedVisible,
                'addedfrom',
                'sale_agent',
            )
            : null;
        $contractQuery = $canViewContracts
            ? $this->visibleCustomerDocuments(
                Contract::query()->where('client', $customer->getKey()),
                $staff,
                $staff->canPerform('view', 'contracts'),
                $staff->canPerform('view_own', 'contracts'),
                false,
                'addedfrom',
                null,
            )
            : null;
        $paymentInvoiceQuery = Invoice::query()->where('clientid', $customer->getKey());
        if (! $staff->canPerform('view', 'payments')) {
            $paymentInvoiceQuery = $this->visibleCustomerDocuments(
                $paymentInvoiceQuery,
                $staff,
                $staff->canPerform('view', 'invoices'),
                $staff->canPerform('view_own', 'invoices'),
                $invoiceAssignedVisible,
                'addedfrom',
                'sale_agent',
            );
        }
        $paymentQuery = $canViewPayments
            ? InvoicePayment::query()->whereIn('invoiceid', $paymentInvoiceQuery->select('id'))
            : null;
        $periodStart = CarbonImmutable::now(config('app.timezone'))->startOfMonth()->subMonths(11);
        $periodEnd = $periodStart->addMonths(12);
        $monthlyInvoices = $invoiceQuery && Schema::connection('legacy')->hasColumn('invoices', 'date')
            ? $this->monthlyCounts(clone $invoiceQuery, $periodStart, $periodEnd)
            : collect();
        $monthlyPayments = $paymentQuery && Schema::connection('legacy')->hasColumn('invoicepaymentrecords', 'date')
            ? $this->monthlyCounts(clone $paymentQuery, $periodStart, $periodEnd)
            : collect();
        $chartMonths = collect(range(0, 11))->map(function (int $offset) use ($periodStart, $monthlyInvoices, $monthlyPayments): array {
            $month = $periodStart->addMonths($offset);
            $key = $month->format('Y-m');

            return [
                'key' => $key,
                'label' => $month->format('M'),
                'invoices' => $monthlyInvoices[$key] ?? 0,
                'payments' => $monthlyPayments[$key] ?? 0,
            ];
        });
        $numberPadding = Schema::connection('legacy')->hasTable('options')
            ? (int) (LegacyOption::query()->where('name', 'number_padding_prefixes')->value('value') ?? 4)
            : 4;
        $invoiceRecords = $invoiceQuery
            ? (clone $invoiceQuery)
                ->when(Schema::connection('legacy')->hasColumn('invoices', 'date'), fn (Builder $query) => $query->orderByDesc('date'))
                ->orderByDesc('id')
                ->limit(10)
                ->get()
                ->map(fn (Invoice $invoice): array => [
                    'id' => $invoice->getKey(),
                    'number' => $invoicePresentation->number($invoice, $numberPadding) ?: 'Invoice #'.$invoice->getKey(),
                    'date' => $invoice->date?->format('M j, Y'),
                    'status' => $invoicePresentation->statusLabel($invoice),
                ])
            : collect();
        $estimateRecords = $estimateQuery
            ? (clone $estimateQuery)
                ->when(Schema::connection('legacy')->hasColumn('estimates', 'date'), fn (Builder $query) => $query->orderByDesc('date'))
                ->orderByDesc('id')
                ->limit(10)
                ->get()
                ->map(fn (Estimate $estimate): array => [
                    'id' => $estimate->getKey(),
                    'number' => $salesDocumentPresentation->estimateNumber($estimate, $numberPadding) ?: 'Estimate #'.$estimate->getKey(),
                    'date' => $estimate->date?->format('M j, Y'),
                    'expiryDate' => $estimate->expirydate?->format('M j, Y'),
                    'status' => $salesDocumentPresentation->estimateStatus((int) $estimate->status),
                ])
            : collect();
        $contractRecords = $contractQuery
            ? (clone $contractQuery)
                ->when(Schema::connection('legacy')->hasColumn('contracts', 'dateadded'), fn (Builder $query) => $query->orderByDesc('dateadded'))
                ->orderByDesc('id')
                ->limit(10)
                ->get()
                ->map(fn (Contract $contract): array => [
                    'id' => $contract->getKey(),
                    'subject' => trim((string) $contract->subject) ?: 'Contract #'.$contract->getKey(),
                    'date' => $contract->dateadded?->format('M j, Y') ?? $contract->datestart?->format('M j, Y'),
                    'status' => $contract->trash
                        ? 'Trashed'
                        : ($contract->dateend && $contract->dateend->toDateString() < now()->toDateString() ? 'Expired' : 'Active'),
                ])
            : collect();
        $overview = [
            'contacts' => $customer->contacts->count(),
            'invoices' => $invoiceQuery ? (clone $invoiceQuery)->count() : 0,
            'estimates' => $estimateQuery ? (clone $estimateQuery)->count() : 0,
            'contracts' => $contractQuery ? (clone $contractQuery)->count() : 0,
            'payments' => $paymentQuery ? (clone $paymentQuery)->count() : 0,
            'customerSince' => $customer->datecreated?->format('M Y'),
            'canViewInvoices' => $canViewInvoices,
            'canViewEstimates' => $canViewEstimates,
            'canViewContracts' => $canViewContracts,
            'canViewPayments' => $canViewPayments,
            'hasInvoiceTrend' => $invoiceQuery && Schema::connection('legacy')->hasColumn('invoices', 'date'),
            'hasPaymentTrend' => $paymentQuery && Schema::connection('legacy')->hasColumn('invoicepaymentrecords', 'date'),
            'months' => $chartMonths,
            'invoiceRecords' => $invoiceRecords,
            'estimateRecords' => $estimateRecords,
            'contractRecords' => $contractRecords,
        ];
        $fields = $customFields->fields($staff);
        $contactFields = $customFields->fields($staff, fieldTo: 'contacts');
        $contactValues = $contactFields->isEmpty() || $customer->contacts->isEmpty() ? collect() :
            DB::connection('legacy')->table('customfieldsvalues')
                ->where('fieldto', 'contacts')
                ->whereIn('relid', $customer->contacts->pluck('id'))
                ->whereIn('fieldid', $contactFields->pluck('id'))
                ->get(['relid', 'fieldid', 'value'])
                ->groupBy('relid');

        return view('admin.customers.show', [
            'customer' => $customer,
            'customerDisplayName' => $customerDisplayName,
            'primaryContact' => $primaryContact,
            'overview' => $overview,
            'groups' => CustomerGroup::query()->orderBy('name')->get(),
            'countryLabels' => DB::connection('legacy')->table('countries')->pluck('short_name', 'country_id'),
            'customerCustomFields' => $fields,
            'customerCustomFieldValues' => $customFields->values((int) $customer->getKey(), $fields),
            'contactCustomFields' => $contactFields,
            'contactCustomFieldValues' => $contactValues,
            'customFields' => $customFields,
            'canEdit' => CustomerProfileController::canEdit($staff, $customer),
            'staffCanCreateContact' => $staff->canPerform('create', 'customers')
                || DB::connection('legacy')->table('customer_admins')->where('customer_id', $customer->getKey())
                    ->where('staff_id', $staff->getKey())->exists(),
            'writesEnabled' => (bool) config('legacy.database.writes_enabled') && ! config('legacy.database.read_only'),
        ]);
    }

    private function visibleCustomerDocuments(
        Builder $query,
        Staff $staff,
        bool $canViewAll,
        bool $canViewOwn,
        bool $canViewAssigned,
        string $ownerColumn,
        ?string $assignedColumn,
    ): Builder {
        if ($canViewAll) {
            return $query;
        }

        $table = $query->getModel()->getTable();
        $canViewOwn = $canViewOwn && Schema::connection('legacy')->hasColumn($table, $ownerColumn);
        $canViewAssigned = $canViewAssigned && $assignedColumn !== null
            && Schema::connection('legacy')->hasColumn($table, $assignedColumn);
        if (! $canViewOwn && ! $canViewAssigned) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where(function (Builder $visible) use ($staff, $canViewOwn, $canViewAssigned, $ownerColumn, $assignedColumn): void {
            if ($canViewOwn) {
                $visible->where($ownerColumn, $staff->getKey());
            }
            if ($canViewAssigned && $assignedColumn !== null) {
                $visible->{$canViewOwn ? 'orWhere' : 'where'}($assignedColumn, $staff->getKey());
            }
        });
    }

    private function monthlyCounts(Builder $query, CarbonImmutable $periodStart, CarbonImmutable $periodEnd): Collection
    {
        $counts = collect(range(0, 11))->mapWithKeys(
            fn (int $offset): array => [$periodStart->addMonths($offset)->format('Y-m') => 0],
        );
        $dates = $query->where('date', '>=', $periodStart->toDateString())
            ->where('date', '<', $periodEnd->toDateString())
            ->pluck('date');

        foreach ($dates as $date) {
            if (! $date) {
                continue;
            }

            $key = CarbonImmutable::parse((string) $date)->format('Y-m');
            if ($counts->has($key)) {
                $counts->put($key, $counts->get($key) + 1);
            }
        }

        return $counts;
    }

    private function optionEnabled(string $name): bool
    {
        return Schema::connection('legacy')->hasTable('options')
            && LegacyOption::query()->where('name', $name)->value('value') === '1';
    }

    private function authorizeDirectory(Staff $staff): void
    {
        if ($staff->canPerform('view', 'customers') || $staff->canPerform('create', 'customers')) {
            return;
        }

        abort_unless(DB::connection('legacy')->table('customer_admins')->where('staff_id', $staff->getKey())->exists(), 403);
    }

    private function visibleCustomers(Staff $staff): Builder
    {
        $query = Customer::query();

        if (! $staff->canPerform('view', 'customers')) {
            $query->whereIn('userid', DB::connection('legacy')->table('customer_admins')
                ->select('customer_id')->where('staff_id', $staff->getKey()));
        }

        return $query;
    }
}
