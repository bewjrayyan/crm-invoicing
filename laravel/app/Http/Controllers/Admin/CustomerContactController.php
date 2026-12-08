<?php

namespace App\Http\Controllers\Admin;

use App\Application\Customers\CustomerCustomFields;
use App\Application\Customers\SaveCustomerContact;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveCustomerContactRequest;
use App\Models\Contact;
use App\Models\Customer;
use App\Models\Staff;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class CustomerContactController extends Controller
{
    private const PERMISSIONS = [
        1 => 'Invoices', 2 => 'Estimates', 3 => 'Contracts',
        4 => 'Proposals', 5 => 'Support', 6 => 'Projects',
    ];

    public function create(Request $request, Customer $customer, CustomerCustomFields $customFields): View
    {
        $this->authorizeContact($request, $customer, null, 'create');

        return $this->form($customer, null, $request->user('staff'), $customFields);
    }

    public function edit(Request $request, Customer $customer, Contact $contact, CustomerCustomFields $customFields): View
    {
        $this->authorizeContact($request, $customer, $contact, 'edit');

        return $this->form($customer, $contact, $request->user('staff'), $customFields);
    }

    public function store(SaveCustomerContactRequest $request, Customer $customer, SaveCustomerContact $save, CustomerCustomFields $customFields): RedirectResponse
    {
        abort_unless($this->writesEnabled(), 503);
        /** @var Staff $staff */
        $staff = $request->user('staff');
        $fields = $customFields->fields($staff, editable: true, fieldTo: 'contacts');
        $save->handle($request->validated(), $customer, $staff, $fields,
            $customFields->validate($request, $fields, fieldTo: 'contacts'));

        return to_route('staff.customers.show', $customer)->with('status', 'Contact added successfully. Matching unassigned email tickets were transferred; welcome email was not sent.');
    }

    public function update(SaveCustomerContactRequest $request, Customer $customer, Contact $contact, SaveCustomerContact $save, CustomerCustomFields $customFields): RedirectResponse
    {
        abort_unless($this->writesEnabled(), 503);
        /** @var Staff $staff */
        $staff = $request->user('staff');
        $fields = $customFields->fields($staff, editable: true, fieldTo: 'contacts');
        $save->handle($request->validated(), $customer, $staff, $fields,
            $customFields->validate($request, $fields, fieldTo: 'contacts'), $contact);

        return to_route('staff.customers.show', $customer)->with('status', 'Contact updated successfully.');
    }

    private function form(Customer $customer, ?Contact $contact, Staff $staff, CustomerCustomFields $customFields): View
    {
        $permissions = $contact
            ? DB::connection('legacy')->table('contact_permissions')->where('userid', $contact->getKey())
                ->pluck('permission_id')->map(fn ($id) => (int) $id)->all()
            : $this->defaultPermissions();

        $fields = $customFields->fields($staff, editable: true, fieldTo: 'contacts');

        return view('admin.customers.contact-form', [
            'customer' => $customer,
            'contact' => $contact,
            'permissions' => $permissions,
            'permissionLabels' => self::PERMISSIONS,
            'notificationDefaults' => [
                'invoice_emails' => in_array(1, $permissions),
                'estimate_emails' => in_array(2, $permissions),
                'credit_note_emails' => in_array(1, $permissions),
                'contract_emails' => in_array(3, $permissions),
                'task_emails' => in_array(6, $permissions),
                'project_emails' => in_array(6, $permissions),
                'ticket_emails' => in_array(5, $permissions),
            ],
            'hasPrimary' => $customer->contacts()->where('is_primary', true)->exists(),
            'customFields' => $customFields,
            'contactCustomFields' => $fields,
            'customFieldValues' => $contact ? $customFields->values((int) $contact->getKey(), $fields, 'contacts') : [],
            'writesEnabled' => $this->writesEnabled(),
        ]);
    }

    /** @return list<int> */
    private function defaultPermissions(): array
    {
        $raw = DB::connection('legacy')->table('options')->where('name', 'default_contact_permissions')->value('value');
        if (! is_string($raw)) {
            return [];
        }
        $values = @unserialize($raw, ['allowed_classes' => false]);

        return is_array($values)
            ? array_values(array_intersect(array_map('intval', array_filter($values, 'is_numeric')), array_keys(self::PERMISSIONS)))
            : [];
    }

    private function authorizeContact(Request $request, Customer $customer, ?Contact $contact, string $capability): void
    {
        /** @var Staff $staff */
        $staff = $request->user('staff');
        $assigned = DB::connection('legacy')->table('customer_admins')->where('customer_id', $customer->getKey())
            ->where('staff_id', $staff->getKey())->exists();
        abort_unless(($staff->canPerform('view', 'customers') || $assigned)
            && ($staff->canPerform($capability, 'customers') || $assigned), 403);
        abort_if($contact && (int) $contact->userid !== (int) $customer->getKey(), 404);
    }

    private function writesEnabled(): bool
    {
        return (bool) config('legacy.database.writes_enabled')
            && ! config('legacy.database.read_only')
            && (bool) config('legacy.customers.contact_writes_enabled');
    }
}
