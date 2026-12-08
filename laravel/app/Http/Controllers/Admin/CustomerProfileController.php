<?php

namespace App\Http\Controllers\Admin;

use App\Application\Customers\SaveCustomerProfile;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveCustomerProfileRequest;
use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\Staff;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class CustomerProfileController extends Controller
{
    public function create(Request $request): View
    {
        /** @var Staff $staff */
        $staff = $request->user('staff');
        abort_unless($staff->canPerform('create', 'customers'), 403);

        return view('admin.customers.create', [
            'groups' => CustomerGroup::query()->orderBy('name')->get(),
            'writesEnabled' => $this->writesEnabled(),
        ]);
    }

    public function store(SaveCustomerProfileRequest $request, SaveCustomerProfile $save): RedirectResponse
    {
        /** @var Staff $staff */
        $staff = $request->user('staff');
        $customer = $save->handle($request->validated(), $staff);

        return to_route('staff.customers.show', $customer)->with('status', 'Customer added successfully.');
    }

    public function update(SaveCustomerProfileRequest $request, Customer $customer, SaveCustomerProfile $save): RedirectResponse
    {
        /** @var Staff $staff */
        $staff = $request->user('staff');
        $save->handle($request->validated(), $staff, $customer);

        return to_route('staff.customers.show', $customer)->with('status', 'Customer updated successfully.');
    }

    public static function canEdit(Staff $staff, Customer $customer): bool
    {
        return $staff->canPerform('edit', 'customers')
            || DB::connection('legacy')->table('customer_admins')
                ->where('customer_id', $customer->getKey())->where('staff_id', $staff->getKey())->exists();
    }

    private function writesEnabled(): bool
    {
        return (bool) config('legacy.database.writes_enabled') && ! config('legacy.database.read_only');
    }
}
