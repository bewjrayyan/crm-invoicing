<?php

namespace App\Http\Controllers\Admin;

use App\Application\Customers\SaveCustomerAddresses;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveCustomerAddressesRequest;
use App\Models\Customer;
use App\Models\Staff;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class CustomerAddressController extends Controller
{
    public function edit(Request $request, Customer $customer): View
    {
        /** @var Staff $staff */
        $staff = $request->user('staff');
        $assigned = DB::connection('legacy')->table('customer_admins')
            ->where('customer_id', $customer->getKey())->where('staff_id', $staff->getKey())->exists();
        abort_unless(($staff->canPerform('view', 'customers') || $assigned)
            && ($staff->canPerform('edit', 'customers') || $assigned), 403);

        return view('admin.customers.address-form', [
            'customer' => $customer,
            'countries' => DB::connection('legacy')->table('countries')
                ->orderBy('short_name')->get(['country_id', 'short_name']),
            'writesEnabled' => $this->writesEnabled(),
            'propagationEnabled' => (bool) config('legacy.customers.address_propagation_enabled'),
        ]);
    }

    public function update(SaveCustomerAddressesRequest $request, Customer $customer, SaveCustomerAddresses $save): RedirectResponse
    {
        abort_unless($this->writesEnabled(), 503);

        /** @var Staff $staff */
        $staff = $request->user('staff');
        $save->handle($request->validated(), $customer, $staff);

        return to_route('staff.customers.show', $customer)->with('status', 'Billing and shipping addresses updated.');
    }

    private function writesEnabled(): bool
    {
        return (bool) config('legacy.database.writes_enabled')
            && ! config('legacy.database.read_only')
            && (bool) config('legacy.customers.address_writes_enabled');
    }
}
