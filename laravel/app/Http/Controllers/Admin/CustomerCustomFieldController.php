<?php

namespace App\Http\Controllers\Admin;

use App\Application\Customers\CustomerCustomFields;
use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Staff;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class CustomerCustomFieldController extends Controller
{
    public function edit(Request $request, Customer $customer, CustomerCustomFields $customFields): View
    {
        /** @var Staff $staff */
        $staff = $request->user('staff');
        $this->authorizeCustomer($staff, $customer);
        $fields = $customFields->fields($staff, editable: true);

        return view('admin.customers.custom-fields', [
            'customer' => $customer,
            'fields' => $fields,
            'values' => $customFields->values((int) $customer->getKey(), $fields),
            'customFields' => $customFields,
            'writesEnabled' => $this->writesEnabled(),
        ]);
    }

    public function update(Request $request, Customer $customer, CustomerCustomFields $customFields): RedirectResponse
    {
        /** @var Staff $staff */
        $staff = $request->user('staff');
        $this->authorizeCustomer($staff, $customer);
        abort_unless($this->writesEnabled(), 503);
        $fields = $customFields->fields($staff, editable: true);
        $values = $customFields->validate($request, $fields);
        $customFields->save($customer, $staff, $fields, $values);

        return to_route('staff.customers.show', $customer)->with('status', 'Customer custom fields updated.');
    }

    private function authorizeCustomer(Staff $staff, Customer $customer): void
    {
        $assigned = DB::connection('legacy')->table('customer_admins')
            ->where('customer_id', $customer->getKey())->where('staff_id', $staff->getKey())->exists();
        abort_unless(($staff->canPerform('view', 'customers') || $assigned)
            && ($staff->canPerform('edit', 'customers') || $assigned), 403);
    }

    private function writesEnabled(): bool
    {
        return (bool) config('legacy.database.writes_enabled')
            && ! config('legacy.database.read_only')
            && (bool) config('legacy.customers.custom_field_writes_enabled');
    }
}
