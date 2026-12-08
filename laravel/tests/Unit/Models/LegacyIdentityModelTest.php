<?php

namespace Tests\Unit\Models;

use App\Models\Contact;
use App\Models\Customer;
use App\Models\Role;
use App\Models\Staff;
use App\Models\StaffPermission;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class LegacyIdentityModelTest extends TestCase
{
    public function test_customer_maps_to_the_legacy_schema(): void
    {
        $customer = new Customer;

        $this->assertSame('legacy', $customer->getConnectionName());
        $this->assertSame('clients', $customer->getTable());
        $this->assertSame('userid', $customer->getKeyName());
        $this->assertFalse($customer->usesTimestamps());
        $this->assertSame('userid', $customer->contacts()->getForeignKeyName());
    }

    public function test_contact_is_a_legacy_authenticatable_customer_contact(): void
    {
        $contact = new Contact;

        $this->assertSame('legacy', $contact->getConnectionName());
        $this->assertSame('contacts', $contact->getTable());
        $this->assertSame('userid', $contact->customer()->getForeignKeyName());
        $this->assertNull($contact->getRememberTokenName());
        $this->assertContains('password', $contact->getHidden());
    }

    public function test_staff_maps_role_and_permissions_without_assuming_foreign_keys(): void
    {
        $staff = new Staff;

        $this->assertSame('legacy', $staff->getConnectionName());
        $this->assertSame('staff', $staff->getTable());
        $this->assertSame('staffid', $staff->getKeyName());
        $this->assertSame('role', $staff->staffRole()->getForeignKeyName());
        $this->assertSame('staff_id', $staff->permissions()->getForeignKeyName());
        $this->assertNull($staff->getRememberTokenName());
    }

    public function test_role_and_permission_models_are_read_only_legacy_mappings(): void
    {
        $role = new Role;
        $permission = new StaffPermission;

        $this->assertSame('legacy', $role->getConnectionName());
        $this->assertSame('roleid', $role->getKeyName());
        $this->assertSame('legacy', $permission->getConnectionName());
        $this->assertFalse($permission->getIncrementing());
        $this->assertSame('staff_id', $permission->staff()->getForeignKeyName());
    }

    public function test_separate_client_and_staff_guards_resolve_legacy_authenticatable_models(): void
    {
        $clientModel = Auth::guard('client')->getProvider()->createModel();
        $staffModel = Auth::guard('staff')->getProvider()->createModel();

        $this->assertInstanceOf(Contact::class, $clientModel);
        $this->assertInstanceOf(Staff::class, $staffModel);
    }
}
