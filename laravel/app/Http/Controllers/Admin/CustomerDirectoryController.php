<?php

namespace App\Http\Controllers\Admin;

use App\Application\Customers\CustomerCustomFields;
use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\Staff;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class CustomerDirectoryController extends Controller
{
    public function index(Request $request): View
    {
        /** @var Staff $staff */
        $staff = $request->user('staff');
        $this->authorizeDirectory($staff);

        $search = trim((string) $request->query('q', ''));
        $customers = $this->visibleCustomers($staff)
            ->with(['contacts' => fn ($query) => $query->where('is_primary', true)])
            ->withCount('contacts')
            ->when($search !== '', function (Builder $query) use ($search): void {
                $query->where(function (Builder $matches) use ($search): void {
                    $matches->where('company', 'like', '%'.$search.'%')
                        ->orWhereHas('contacts', fn (Builder $contact) => $contact->where('email', 'like', '%'.$search.'%'));
                });
            })
            ->orderBy('company')
            ->orderBy('userid')
            ->paginate(25)
            ->withQueryString();

        return view('admin.customers.index', compact('customers', 'search'));
    }

    public function show(Request $request, Customer $customer, CustomerCustomFields $customFields): View
    {
        /** @var Staff $staff */
        $staff = $request->user('staff');
        $this->authorizeDirectory($staff);
        abort_unless($this->visibleCustomers($staff)->whereKey($customer->getKey())->exists(), 403);

        $customer->load([
            'contacts' => fn ($query) => $query->orderByDesc('is_primary')->orderBy('id'),
            'groups' => fn ($query) => $query->orderBy('name'),
        ]);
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
