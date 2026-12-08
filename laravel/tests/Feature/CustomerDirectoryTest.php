<?php

namespace Tests\Feature;

use App\Models\Staff;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

final class CustomerDirectoryTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.connections.legacy' => [
                'driver' => 'sqlite',
                'database' => ':memory:',
                'prefix' => 'tbl',
                'foreign_key_constraints' => true,
            ],
            'legacy.database.connection' => 'legacy',
            'legacy.database.read_only' => false,
            'legacy.database.writes_enabled' => true,
        ]);
        DB::purge('legacy');

        Schema::connection('legacy')->create('staff', function (Blueprint $table): void {
            $table->increments('staffid');
            $table->string('firstname');
            $table->string('lastname');
            $table->string('email');
            $table->string('password');
            $table->boolean('active')->default(true);
            $table->boolean('admin')->default(false);
        });
        Schema::connection('legacy')->create('staff_permissions', function (Blueprint $table): void {
            $table->unsignedInteger('staff_id');
            $table->string('feature');
            $table->string('capability');
        });
        Schema::connection('legacy')->create('clients', function (Blueprint $table): void {
            $table->increments('userid');
            $table->string('company')->nullable();
            $table->string('vat')->nullable();
            $table->string('phonenumber')->nullable();
            $table->string('website')->nullable();
            $table->string('address')->nullable();
            $table->unsignedInteger('country')->default(0);
            $table->string('city')->nullable();
            $table->string('state')->nullable();
            $table->string('zip')->nullable();
            $table->dateTime('datecreated')->nullable();
            $table->unsignedInteger('addedfrom')->default(0);
            $table->boolean('active')->default(true);
            foreach (['billing', 'shipping'] as $prefix) {
                $table->string($prefix.'_street', 200)->nullable();
                $table->string($prefix.'_city', 100)->nullable();
                $table->string($prefix.'_state', 100)->nullable();
                $table->string($prefix.'_zip', 100)->nullable();
                $table->unsignedInteger($prefix.'_country')->default(0);
            }
        });
        Schema::connection('legacy')->create('countries', function (Blueprint $table): void {
            $table->increments('country_id');
            $table->string('short_name');
        });
        foreach (['invoices', 'estimates', 'creditnotes'] as $document) {
            Schema::connection('legacy')->create($document, function (Blueprint $table): void {
                $table->increments('id');
                $table->unsignedInteger('clientid');
                $table->unsignedInteger('status')->default(1);
                $table->string('prefix')->default('');
                $table->unsignedInteger('number')->default(0);
                $table->unsignedInteger('number_format')->default(1);
                foreach (['billing', 'shipping'] as $prefix) {
                    $table->string($prefix.'_street', 200)->nullable();
                    $table->string($prefix.'_city', 100)->nullable();
                    $table->string($prefix.'_state', 100)->nullable();
                    $table->string($prefix.'_zip', 100)->nullable();
                    $table->unsignedInteger($prefix.'_country')->default(0);
                }
            });
        }
        foreach (['invoices', 'estimates'] as $document) {
            Schema::connection('legacy')->table($document, function (Blueprint $table) use ($document): void {
                $table->date('date')->nullable();
                $table->unsignedInteger('addedfrom')->default(0);
                $table->unsignedInteger('sale_agent')->default(0);
                if ($document === 'estimates') {
                    $table->date('expirydate')->nullable();
                }
            });
        }
        Schema::connection('legacy')->create('contracts', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('client');
            $table->unsignedInteger('addedfrom')->default(0);
            $table->string('subject')->nullable();
            $table->dateTime('dateadded')->nullable();
            $table->date('datestart')->nullable();
            $table->date('dateend')->nullable();
            $table->boolean('trash')->default(false);
        });
        Schema::connection('legacy')->create('invoicepaymentrecords', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('invoiceid');
            $table->decimal('amount', 11, 2)->default(0);
            $table->date('date')->nullable();
        });
        Schema::connection('legacy')->create('contacts', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('userid');
            $table->string('firstname');
            $table->string('lastname');
            $table->string('email');
            $table->string('phonenumber')->default('');
            $table->string('title')->default('');
            $table->dateTime('datecreated')->nullable();
            $table->string('password')->nullable();
            $table->dateTime('last_password_change')->nullable();
            $table->dateTime('email_verified_at')->nullable();
            $table->string('direction')->nullable();
            foreach (['invoice_emails', 'estimate_emails', 'credit_note_emails', 'contract_emails', 'task_emails', 'project_emails', 'ticket_emails'] as $flag) {
                $table->boolean($flag)->default(false);
            }
            $table->boolean('is_primary')->default(true);
            $table->boolean('active')->default(true);
        });
        Schema::connection('legacy')->create('contact_permissions', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('permission_id');
            $table->unsignedInteger('userid');
        });
        Schema::connection('legacy')->create('tickets', function (Blueprint $table): void {
            $table->increments('ticketid');
            $table->unsignedInteger('userid')->default(0);
            $table->unsignedInteger('contactid')->default(0);
            $table->unsignedInteger('admin')->nullable();
            $table->text('email')->nullable();
            $table->text('name')->nullable();
        });
        Schema::connection('legacy')->create('ticket_replies', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('userid')->nullable();
            $table->unsignedInteger('contactid')->default(0);
            $table->unsignedInteger('admin')->nullable();
            $table->text('email')->nullable();
            $table->text('name')->nullable();
        });
        Schema::connection('legacy')->create('options', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('name');
            $table->text('value')->nullable();
        });
        Schema::connection('legacy')->create('customer_admins', function (Blueprint $table): void {
            $table->unsignedInteger('staff_id');
            $table->unsignedInteger('customer_id');
        });
        Schema::connection('legacy')->create('customers_groups', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('name');
        });
        Schema::connection('legacy')->create('customer_groups', function (Blueprint $table): void {
            $table->unsignedInteger('groupid');
            $table->unsignedInteger('customer_id');
        });
        Schema::connection('legacy')->create('customfields', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('fieldto', 30);
            $table->string('name', 150);
            $table->string('type', 20);
            $table->text('options')->nullable();
            $table->boolean('required')->default(false);
            $table->text('default_value')->nullable();
            $table->boolean('only_admin')->default(false);
            $table->boolean('active')->default(true);
            $table->integer('field_order')->default(0);
        });
        Schema::connection('legacy')->create('customfieldsvalues', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('relid');
            $table->unsignedInteger('fieldid');
            $table->string('fieldto', 15);
            $table->text('value');
        });
        Schema::connection('legacy')->create('activity_log', function (Blueprint $table): void {
            $table->increments('id');
            $table->text('description');
            $table->dateTime('date');
            $table->string('staffid')->nullable();
        });
    }

    public function test_administrator_can_search_and_open_customer_profile_without_rendering_html_from_data(): void
    {
        $staff = $this->staff(admin: true);
        $customerId = $this->customer('<script>Acme</script>', 'team@example.test');

        $this->actingAs($staff, 'staff')
            ->get('/admin/clients?q=team%40example.test')
            ->assertOk()
            ->assertSee('&lt;script&gt;Acme&lt;/script&gt;', escape: false)
            ->assertDontSee('<script>Acme</script>', escape: false);

        $this->get('/admin/clients/client/'.$customerId)
            ->assertOk()
            ->assertSee('team@example.test')
            ->assertSee('Customer details')
            ->assertSee('Overview')
            ->assertSee('role="tablist"', false)
            ->assertSee('aria-selected="true"', false)
            ->assertSee('href="#customer-profile-contacts"', false)
            ->assertSee('id="customer-profile-contacts"', false)
            ->assertDontSee('href="#contacts"', false)
            ->assertSee('href="#customer-contracts-panel"', false)
            ->assertSee('href="#customer-estimates-panel"', false)
            ->assertSee('href="#customer-billing-panel"', false)
            ->assertSee('Billing & shipping')
            ->assertSee('mailto:team@example.test')
            ->assertSee('&lt;script&gt;Acme&lt;/script&gt;', false)
            ->assertDontSee('<script>Acme</script>', false);
    }

    public function test_customer_profile_uses_primary_contact_name_when_company_is_blank(): void
    {
        $staff = $this->staff(admin: true);
        $customerId = $this->customer('', 'primary@example.test');

        $this->actingAs($staff, 'staff')->get('/admin/clients/client/'.$customerId)
            ->assertOk()
            ->assertSee('Primary Contact')
            ->assertSee('Customer #'.$customerId)
            ->assertSee('primary@example.test');
    }

    public function test_customer_overview_shows_permission_scoped_document_counts_and_monthly_activity(): void
    {
        $staff = $this->staff(admin: true);
        $customerId = $this->customer('Overview Co', 'overview@example.test');
        $otherCustomerId = $this->customer('Other Co', 'other@example.test');
        $currentMonth = now()->startOfMonth()->toDateString();
        $previousMonth = now()->subMonth()->startOfMonth()->toDateString();

        DB::connection('legacy')->table('invoices')->insert([
            ['clientid' => $customerId, 'status' => 1, 'date' => $currentMonth, 'addedfrom' => $staff->getKey(), 'prefix' => 'INV-', 'number' => 12, 'number_format' => 1],
            ['clientid' => $customerId, 'status' => 1, 'date' => $previousMonth, 'addedfrom' => $staff->getKey(), 'prefix' => 'INV-', 'number' => 11, 'number_format' => 1],
            ['clientid' => $otherCustomerId, 'status' => 1, 'date' => $currentMonth, 'addedfrom' => $staff->getKey(), 'prefix' => 'INV-', 'number' => 10, 'number_format' => 1],
        ]);
        DB::connection('legacy')->table('estimates')->insert([
            ['clientid' => $customerId, 'status' => 1, 'date' => $currentMonth, 'addedfrom' => $staff->getKey(), 'prefix' => 'EST-', 'number' => 7, 'number_format' => 1],
            ['clientid' => $otherCustomerId, 'status' => 1, 'date' => $currentMonth, 'addedfrom' => $staff->getKey(), 'prefix' => 'EST-', 'number' => 8, 'number_format' => 1],
        ]);
        DB::connection('legacy')->table('contracts')->insert([
            ['client' => $customerId, 'addedfrom' => $staff->getKey(), 'subject' => 'Annual Support', 'dateadded' => $currentMonth],
            ['client' => $otherCustomerId, 'addedfrom' => $staff->getKey(), 'subject' => 'Other Agreement', 'dateadded' => $currentMonth],
        ]);
        DB::connection('legacy')->table('invoicepaymentrecords')->insert([
            ['invoiceid' => 1, 'amount' => 300, 'date' => $currentMonth],
            ['invoiceid' => 3, 'amount' => 999, 'date' => $currentMonth],
        ]);

        $this->actingAs($staff, 'staff')->get('/admin/clients/client/'.$customerId)
            ->assertOk()
            ->assertSee('aria-label="Invoices issued: 2"', false)
            ->assertSee('aria-label="Estimates: 1"', false)
            ->assertSee('aria-label="Contracts: 1"', false)
            ->assertSee('aria-label="Monthly payment record counts"', false)
            ->assertSee('aria-label="Monthly invoice counts"', false)
            ->assertSee('INV-0012')
            ->assertSee('EST-0007')
            ->assertSee('Annual Support')
            ->assertDontSee('Other Agreement')
            ->assertSee(now()->format('Y-m').': 1 payments', false)
            ->assertDontSee('999.00');
    }

    public function test_customer_directory_renders_real_summary_location_owner_and_status_filters(): void
    {
        $staff = $this->staff(admin: true);
        $activeCustomer = $this->customer('Northstar Travel', 'northstar@example.test');
        $inactiveCustomer = $this->customer('Inactive Customer', 'inactive@example.test');
        DB::connection('legacy')->table('countries')->insert([
            'country_id' => 1,
            'short_name' => 'Malaysia',
        ]);
        DB::connection('legacy')->table('clients')->where('userid', $activeCustomer)->update([
            'city' => 'Kuala Lumpur',
            'state' => 'W.P. Kuala Lumpur',
            'country' => 1,
            'datecreated' => now()->startOfMonth()->toDateTimeString(),
            'addedfrom' => $staff->getKey(),
        ]);
        DB::connection('legacy')->table('clients')->where('userid', $inactiveCustomer)->update([
            'active' => false,
            'datecreated' => now()->subYear()->toDateTimeString(),
        ]);

        $this->actingAs($staff, 'staff')->get('/admin/clients')
            ->assertOk()
            ->assertSee('Northstar Travel')
            ->assertSee('Kuala Lumpur, W.P. Kuala Lumpur, Malaysia')
            ->assertSee('Team Member')
            ->assertSee('Created by')
            ->assertSee('Inactive Customer')
            ->assertSee('aria-label="Total customers: 2"', false)
            ->assertSee('aria-label="Active customers: 1"', false)
            ->assertSee('aria-label="Total contacts: 2"', false)
            ->assertSee('aria-label="New this month: 1"', false);

        $this->get('/admin/clients?status=inactive&sort=newest')
            ->assertOk()
            ->assertSee('Inactive Customer')
            ->assertDontSee('Northstar Travel');
        $this->get('/admin/clients?status=unknown')->assertSessionHasErrors('status');
        $this->get('/admin/clients?sort=unsafe')->assertSessionHasErrors('sort');
    }

    public function test_staff_without_global_view_permission_sees_only_assigned_customers(): void
    {
        $staff = $this->staff();
        $assignedId = $this->customer('Assigned company', 'assigned@example.test');
        $otherId = $this->customer('Other company', 'other@example.test');
        DB::connection('legacy')->table('customer_admins')->insert([
            'staff_id' => $staff->getKey(),
            'customer_id' => $assignedId,
        ]);

        $this->actingAs($staff, 'staff')
            ->get('/admin/clients')
            ->assertOk()
            ->assertSee('Assigned company')
            ->assertSee('aria-label="Total customers: 1"', false)
            ->assertDontSee('Other company');

        $this->get('/admin/clients/client/'.$otherId)->assertForbidden();
        $this->get('/admin/clients/client/'.$assignedId)
            ->assertOk()
            ->assertDontSee('Invoices issued')
            ->assertDontSee('Payments per month')
            ->assertDontSee('Estimates');
    }

    public function test_staff_without_permission_or_assignment_cannot_open_customer_directory(): void
    {
        $staff = $this->staff();
        $this->actingAs($staff, 'staff')->get('/admin/clients')->assertForbidden();
    }

    public function test_administrator_can_create_and_update_customer_profile_and_groups(): void
    {
        $admin = $this->staff(admin: true);
        $groupId = DB::connection('legacy')->table('customers_groups')->insertGetId(['name' => 'VIP']);
        $this->actingAs($admin, 'staff')->get('/admin/clients/client')->assertOk();

        $this->post('/admin/clients/client', [
            'company' => 'Example Co', 'phonenumber' => '0123456789', 'groups_in' => [$groupId],
        ])->assertRedirect('/admin/clients/client/1');
        $this->assertDatabaseHas('clients', ['userid' => 1, 'company' => 'Example Co', 'addedfrom' => $admin->getKey()], 'legacy');
        $this->assertDatabaseHas('customer_groups', ['customer_id' => 1, 'groupid' => $groupId], 'legacy');
        $this->assertDatabaseHas('activity_log', ['description' => 'New Client Created [ID: 1, From Staff: '.$admin->getKey().']'], 'legacy');

        $this->post('/admin/clients/client/1', ['company' => 'Example Updated', 'groups_in' => []])
            ->assertRedirect('/admin/clients/client/1');
        $this->assertDatabaseHas('clients', ['userid' => 1, 'company' => 'Example Updated'], 'legacy');
        $this->assertDatabaseMissing('customer_groups', ['customer_id' => 1], 'legacy');
        $this->assertDatabaseHas('activity_log', ['description' => 'Customer Info Updated [ID: 1]'], 'legacy');
    }

    public function test_creator_without_global_view_receives_only_the_new_customer_assignment(): void
    {
        $staff = $this->staff();
        DB::connection('legacy')->table('staff_permissions')->insert([
            'staff_id' => $staff->getKey(), 'feature' => 'customers', 'capability' => 'create',
        ]);
        $this->actingAs($staff, 'staff')->post('/admin/clients/client', ['company' => 'Assigned Co'])
            ->assertRedirect('/admin/clients/client/1');
        $this->assertDatabaseHas('customer_admins', ['customer_id' => 1, 'staff_id' => $staff->getKey()], 'legacy');
        $this->get('/admin/clients/client/1')->assertOk();
    }

    public function test_customer_write_requires_permission_valid_group_and_enabled_write_cutover(): void
    {
        $staff = $this->staff();
        $this->actingAs($staff, 'staff')->post('/admin/clients/client', ['company' => 'Denied'])->assertForbidden();

        $admin = $this->staff(admin: true);
        $this->actingAs($admin, 'staff')->post('/admin/clients/client', ['company' => 'Invalid', 'groups_in' => [999]])
            ->assertSessionHasErrors('groups_in.0');
        $this->assertDatabaseCount('clients', 0, 'legacy');

        config(['legacy.database.writes_enabled' => false]);
        $this->post('/admin/clients/client', ['company' => 'Disabled'])->assertStatus(503);
    }

    public function test_administrator_can_create_and_edit_contact_with_primary_and_permission_sync(): void
    {
        config(['legacy.customers.contact_writes_enabled' => true]);
        $admin = $this->staff(admin: true);
        $customerId = $this->customer('Example Co', 'first@example.test');
        DB::connection('legacy')->table('options')->insert([
            'name' => 'default_contact_permissions', 'value' => serialize([1, 5]),
        ]);

        $this->actingAs($admin, 'staff')->get('/admin/clients/client/'.$customerId.'/contacts/create')
            ->assertOk()->assertSee('Add contact')->assertSee('Invoices');
        $this->post('/admin/clients/client/'.$customerId.'/contacts', [
            'firstname' => 'Second', 'lastname' => 'Person', 'email' => 'second@example.test',
            'password' => 'LongPassword123!', 'active' => '1', 'is_primary' => '1',
            'permissions' => [1, 5], 'invoice_emails' => '1',
        ])->assertRedirect('/admin/clients/client/'.$customerId);

        $new = DB::connection('legacy')->table('contacts')->where('email', 'second@example.test')->first();
        $this->assertNotNull($new);
        $this->assertTrue(Hash::check('LongPassword123!', $new->password));
        $this->assertSame(1, (int) $new->is_primary);
        $this->assertSame(0, (int) DB::connection('legacy')->table('contacts')->where('email', 'first@example.test')->value('is_primary'));
        $this->assertDatabaseHas('contact_permissions', ['userid' => $new->id, 'permission_id' => 5], 'legacy');

        $this->get('/admin/clients/client/'.$customerId.'/contacts/'.$new->id.'/edit')->assertOk();
        $this->put('/admin/clients/client/'.$customerId.'/contacts/'.$new->id, [
            'firstname' => 'Updated', 'lastname' => 'Person', 'email' => 'second@example.test',
            'active' => '1', 'permissions' => [6], 'project_emails' => '1',
        ])->assertRedirect('/admin/clients/client/'.$customerId);
        $this->assertDatabaseHas('contacts', ['id' => $new->id, 'firstname' => 'Updated', 'is_primary' => 1], 'legacy');
        $this->assertDatabaseHas('contact_permissions', ['userid' => $new->id, 'permission_id' => 6], 'legacy');
        $this->assertDatabaseMissing('contact_permissions', ['userid' => $new->id, 'permission_id' => 5], 'legacy');
        $this->assertDatabaseHas('activity_log', ['description' => 'Contact Updated [ID: '.$new->id.']'], 'legacy');
    }

    public function test_new_contact_claims_only_matching_unowned_email_tickets(): void
    {
        config(['legacy.customers.contact_writes_enabled' => true]);
        $admin = $this->staff(admin: true);
        $customerId = $this->customer('Example Co', 'first@example.test');
        foreach (['tickets', 'ticket_replies'] as $table) {
            DB::connection('legacy')->table($table)->insert([
                ['userid' => 0, 'contactid' => 0, 'admin' => null, 'email' => 'second@example.test', 'name' => 'Second'],
                ['userid' => 7, 'contactid' => 0, 'admin' => null, 'email' => 'second@example.test', 'name' => 'Other customer'],
                ['userid' => 0, 'contactid' => 0, 'admin' => 9, 'email' => 'second@example.test', 'name' => 'Staff'],
                ['userid' => 0, 'contactid' => 0, 'admin' => null, 'email' => 'unrelated@example.test', 'name' => 'Other'],
            ]);
        }

        $this->actingAs($admin, 'staff')->post('/admin/clients/client/'.$customerId.'/contacts', [
            'firstname' => 'Second', 'lastname' => 'Person', 'email' => 'second@example.test',
            'password' => 'LongPassword123!', 'active' => '1',
        ])->assertRedirect('/admin/clients/client/'.$customerId);
        $contactId = DB::connection('legacy')->table('contacts')->where('email', 'second@example.test')->value('id');
        foreach (['tickets', 'ticket_replies'] as $table) {
            $this->assertDatabaseHas($table, [
                'userid' => $customerId, 'contactid' => $contactId, 'email' => null, 'name' => null,
            ], 'legacy');
            $this->assertDatabaseHas($table, ['userid' => 7, 'email' => 'second@example.test'], 'legacy');
            $this->assertDatabaseHas($table, ['admin' => 9, 'email' => 'second@example.test'], 'legacy');
            $this->assertDatabaseHas($table, ['email' => 'unrelated@example.test'], 'legacy');
            $this->assertSame(1, DB::connection('legacy')->table($table)->where('contactid', $contactId)->count());
        }
    }

    public function test_contact_write_rejects_duplicate_email_and_cross_customer_or_unauthorized_access(): void
    {
        config(['legacy.customers.contact_writes_enabled' => true]);
        $admin = $this->staff(admin: true);
        $first = $this->customer('First', 'first@example.test');
        $second = $this->customer('Second', 'second@example.test');
        $otherContact = DB::connection('legacy')->table('contacts')->where('userid', $second)->value('id');

        $this->actingAs($admin, 'staff')->post('/admin/clients/client/'.$first.'/contacts', [
            'firstname' => 'Duplicate', 'lastname' => 'Person', 'email' => 'second@example.test',
            'password' => 'LongPassword123!',
        ])->assertSessionHasErrors('email');
        $this->get('/admin/clients/client/'.$first.'/contacts/'.$otherContact.'/edit')->assertNotFound();
        $this->put('/admin/clients/client/'.$first.'/contacts/'.$otherContact, [
            'firstname' => 'Changed', 'lastname' => 'Person', 'email' => 'other@example.test',
        ])->assertForbidden();

        $unauthorized = $this->staff();
        $this->actingAs($unauthorized, 'staff')->get('/admin/clients/client/'.$first.'/contacts/create')->assertForbidden();
        $this->post('/admin/clients/client/'.$first.'/contacts', [
            'firstname' => 'Denied', 'lastname' => 'Person', 'email' => 'denied@example.test',
            'password' => 'LongPassword123!',
        ])->assertForbidden();

        DB::connection('legacy')->table('staff_permissions')->insert([
            'staff_id' => $unauthorized->getKey(), 'feature' => 'customers', 'capability' => 'create',
        ]);
        $this->get('/admin/clients/client/'.$first.'/contacts/create')->assertForbidden();
        $this->post('/admin/clients/client/'.$first.'/contacts', [
            'firstname' => 'Still', 'lastname' => 'Denied', 'email' => 'denied@example.test',
            'password' => 'LongPassword123!',
        ])->assertForbidden();
    }

    public function test_contact_write_gate_is_off_by_default(): void
    {
        $admin = $this->staff(admin: true);
        $customerId = $this->customer('Example Co', 'first@example.test');
        $this->actingAs($admin, 'staff')->post('/admin/clients/client/'.$customerId.'/contacts', [
            'firstname' => 'New', 'lastname' => 'Person', 'email' => 'new@example.test',
            'password' => 'LongPassword123!',
        ])->assertStatus(503);
        $this->assertDatabaseCount('contacts', 1, 'legacy');
    }

    public function test_contact_custom_fields_are_validated_and_saved_with_contact_transaction(): void
    {
        config(['legacy.customers.contact_writes_enabled' => true]);
        $admin = $this->staff(admin: true);
        $customerId = $this->customer('Example Co', 'first@example.test');
        $fieldId = DB::connection('legacy')->table('customfields')->insertGetId([
            'fieldto' => 'contacts', 'name' => 'Contact category', 'type' => 'select',
            'options' => 'Buyer, Supplier', 'required' => 1, 'active' => 1,
        ]);
        $endpoint = '/admin/clients/client/'.$customerId.'/contacts';

        $this->actingAs($admin, 'staff')->get($endpoint.'/create')
            ->assertOk()->assertSee('Contact category')->assertSee('custom_fields[contacts]['.$fieldId.']');
        $this->post($endpoint, [
            'firstname' => 'Second', 'lastname' => 'Person', 'email' => 'second@example.test',
            'password' => 'LongPassword123!', 'custom_fields' => ['contacts' => [$fieldId => 'Invalid']],
        ])->assertSessionHasErrors('custom_fields.contacts.'.$fieldId);
        $this->assertDatabaseCount('contacts', 1, 'legacy');

        $this->post($endpoint, [
            'firstname' => 'Second', 'lastname' => 'Person', 'email' => 'second@example.test',
            'password' => 'LongPassword123!', 'custom_fields' => ['contacts' => [$fieldId => 'Buyer']],
        ])->assertRedirect('/admin/clients/client/'.$customerId);
        $contactId = (int) DB::connection('legacy')->table('contacts')->where('email', 'second@example.test')->value('id');
        $this->assertDatabaseHas('customfieldsvalues', [
            'relid' => $contactId, 'fieldid' => $fieldId, 'fieldto' => 'contacts', 'value' => 'Buyer',
        ], 'legacy');
        $this->get('/admin/clients/client/'.$customerId)->assertOk()->assertSee('Contact category: Buyer');
        $this->get($endpoint.'/'.$contactId.'/edit')->assertOk()->assertSee('Buyer');

        $this->put($endpoint.'/'.$contactId, [
            'firstname' => 'Second', 'lastname' => 'Person', 'email' => 'second@example.test',
            'custom_fields' => ['contacts' => [$fieldId => 'Supplier']],
        ])->assertRedirect('/admin/clients/client/'.$customerId);
        $this->assertDatabaseHas('customfieldsvalues', [
            'relid' => $contactId, 'fieldid' => $fieldId, 'fieldto' => 'contacts', 'value' => 'Supplier',
        ], 'legacy');

        $this->put($endpoint.'/'.$contactId, [
            'firstname' => 'Second', 'lastname' => 'Person', 'email' => 'second@example.test',
            'custom_fields' => ['customers' => [$fieldId => 'Buyer']],
        ])->assertSessionHasErrors('custom_fields');
        $this->assertDatabaseHas('customfieldsvalues', [
            'relid' => $contactId, 'fieldid' => $fieldId, 'fieldto' => 'contacts', 'value' => 'Supplier',
        ], 'legacy');
    }

    public function test_contact_custom_fields_hide_admin_only_values_and_reject_spoofed_ids(): void
    {
        config(['legacy.customers.contact_writes_enabled' => true]);
        $staff = $this->staff();
        $customerId = $this->customer('Example Co', 'first@example.test');
        DB::connection('legacy')->table('customer_admins')->insert([
            'staff_id' => $staff->getKey(), 'customer_id' => $customerId,
        ]);
        $fieldId = DB::connection('legacy')->table('customfields')->insertGetId([
            'fieldto' => 'contacts', 'name' => 'Private key', 'type' => 'input',
            'only_admin' => 1, 'active' => 1,
        ]);
        $firstContactId = DB::connection('legacy')->table('contacts')->where('userid', $customerId)->value('id');
        DB::connection('legacy')->table('customfieldsvalues')->insert([
            'relid' => $firstContactId, 'fieldid' => $fieldId,
            'fieldto' => 'contacts', 'value' => '<script>private</script>',
        ]);
        $endpoint = '/admin/clients/client/'.$customerId.'/contacts';

        $this->actingAs($staff, 'staff')->get($endpoint.'/create')
            ->assertOk()->assertDontSee('Private key');
        $this->get('/admin/clients/client/'.$customerId)->assertOk()
            ->assertDontSee('Private key')->assertDontSee('private');
        $this->post($endpoint, [
            'firstname' => 'Second', 'lastname' => 'Person', 'email' => 'second@example.test',
            'password' => 'LongPassword123!', 'custom_fields' => ['contacts' => [$fieldId => 'stolen']],
        ])->assertSessionHasErrors('custom_fields.contacts');
        $this->assertDatabaseCount('contacts', 1, 'legacy');
        $this->assertDatabaseCount('customfieldsvalues', 1, 'legacy');
    }

    public function test_administrator_can_update_addresses_without_rewriting_existing_sales_documents(): void
    {
        config(['legacy.customers.address_writes_enabled' => true]);
        $admin = $this->staff(admin: true);
        $customerId = $this->customer('Example Co', 'first@example.test');
        DB::connection('legacy')->table('countries')->insert(['country_id' => 42, 'short_name' => 'Malaysia']);
        DB::connection('legacy')->table('invoices')->insert([
            'clientid' => $customerId, 'status' => 1, 'billing_city' => 'Old city',
        ]);

        $this->actingAs($admin, 'staff')->get('/admin/clients/client/'.$customerId.'/addresses/edit')
            ->assertOk()->assertSee('Billing and shipping addresses');
        $this->put('/admin/clients/client/'.$customerId.'/addresses', [
            'billing_street' => "Line 1\n<script>alert(1)</script>",
            'billing_city' => 'Kuala Lumpur', 'billing_country' => 42,
            'shipping_street' => 'Shipping Road', 'shipping_country' => 0,
        ])->assertRedirect('/admin/clients/client/'.$customerId);

        $this->assertDatabaseHas('clients', [
            'userid' => $customerId, 'billing_city' => 'Kuala Lumpur',
            'billing_country' => 42, 'shipping_street' => 'Shipping Road',
        ], 'legacy');
        $stored = DB::connection('legacy')->table('clients')->where('userid', $customerId)->value('billing_street');
        $this->assertStringContainsString('&lt;script&gt;', $stored);
        $this->assertStringNotContainsString('<script>', $stored);
        $this->assertDatabaseHas('invoices', ['clientid' => $customerId, 'billing_city' => 'Old city'], 'legacy');
        $this->get('/admin/clients/client/'.$customerId)->assertOk()
            ->assertSee('Kuala Lumpur')->assertDontSee('<script>alert(1)</script>', escape: false);
        $this->assertDatabaseHas('activity_log', ['description' => 'Customer Info Updated [ID: '.$customerId.']'], 'legacy');
    }

    public function test_address_propagation_matches_legacy_document_status_rules_when_explicitly_enabled(): void
    {
        config(['legacy.customers.address_writes_enabled' => true, 'legacy.customers.address_propagation_enabled' => true]);
        $admin = $this->staff(admin: true);
        $customerId = $this->customer('Example Co', 'first@example.test');
        $otherCustomerId = $this->customer('Other Co', 'other@example.test');
        foreach (['invoices', 'estimates', 'creditnotes'] as $table) {
            foreach ([1, 2] as $status) {
                DB::connection('legacy')->table($table)->insert([
                    'clientid' => $customerId, 'status' => $status, 'billing_city' => 'Old',
                ]);
            }
            DB::connection('legacy')->table($table)->insert([
                'clientid' => $otherCustomerId, 'status' => 1, 'billing_city' => 'Other',
            ]);
        }

        $this->actingAs($admin, 'staff')->put('/admin/clients/client/'.$customerId.'/addresses', [
            'billing_city' => 'New', 'billing_country' => 0, 'shipping_country' => 0,
            'update_all_other_transactions' => '1', 'update_credit_notes' => '1',
        ])->assertRedirect();

        foreach (['invoices', 'creditnotes'] as $table) {
            $this->assertDatabaseHas($table, ['clientid' => $customerId, 'status' => 1, 'billing_city' => 'New'], 'legacy');
            $this->assertDatabaseHas($table, ['clientid' => $customerId, 'status' => 2, 'billing_city' => 'Old'], 'legacy');
            $this->assertDatabaseHas($table, ['clientid' => $otherCustomerId, 'billing_city' => 'Other'], 'legacy');
        }
        $this->assertDatabaseHas('estimates', ['clientid' => $customerId, 'status' => 1, 'billing_city' => 'New'], 'legacy');
        $this->assertDatabaseHas('estimates', ['clientid' => $customerId, 'status' => 2, 'billing_city' => 'New'], 'legacy');
    }

    public function test_address_write_rejects_unauthorized_staff_unknown_country_and_disabled_cutover(): void
    {
        $admin = $this->staff(admin: true);
        $customerId = $this->customer('Example Co', 'first@example.test');
        $payload = ['billing_city' => 'New', 'billing_country' => 0, 'shipping_country' => 0];

        $this->actingAs($admin, 'staff')->put('/admin/clients/client/'.$customerId.'/addresses', $payload)
            ->assertStatus(503);
        config(['legacy.customers.address_writes_enabled' => true]);
        $this->put('/admin/clients/client/'.$customerId.'/addresses', $payload + ['update_all_other_transactions' => '1'])
            ->assertSessionHasErrors('update_all_other_transactions');
        $this->put('/admin/clients/client/'.$customerId.'/addresses', [
            'billing_country' => 999, 'shipping_country' => 0,
        ])->assertSessionHasErrors('billing_country');
        $this->put('/admin/clients/client/'.$customerId.'/addresses', [
            'billing_street' => str_repeat('&', 70), 'billing_country' => 0, 'shipping_country' => 0,
        ])->assertSessionHasErrors('billing_street');

        $unauthorized = $this->staff();
        $this->actingAs($unauthorized, 'staff')->get('/admin/clients/client/'.$customerId.'/addresses/edit')->assertForbidden();
        $this->put('/admin/clients/client/'.$customerId.'/addresses', $payload)->assertForbidden();
        $this->assertDatabaseMissing('clients', ['userid' => $customerId, 'billing_city' => 'New'], 'legacy');
    }

    public function test_administrator_can_save_customer_custom_fields_with_legacy_values_and_safe_display(): void
    {
        config(['legacy.customers.custom_field_writes_enabled' => true]);
        $admin = $this->staff(admin: true);
        $customerId = $this->customer('Example Co', 'first@example.test');
        $textId = $this->field('Reference', 'input', required: true);
        $notesId = $this->field('Notes', 'textarea');
        $choiceId = $this->field('Tier', 'select', options: 'Bronze, Gold');
        $multiId = $this->field('Regions', 'multiselect', options: 'North, South');
        $linkId = $this->field('Website link', 'link');

        $this->actingAs($admin, 'staff')->get('/admin/clients/client/'.$customerId.'/custom-fields/edit')
            ->assertOk()->assertSee('Reference')->assertSee('Tier');
        $this->put('/admin/clients/client/'.$customerId.'/custom-fields', [
            'custom_fields' => ['customers' => [
                $textId => '<script>alert(1)</script>',
                $notesId => "First line\n<script>alert(2)</script>",
                $choiceId => 'Gold', $multiId => ['North', 'South'],
                $linkId => ['url' => 'https://example.test/?a=1&b=2', 'title' => 'Example'],
            ]],
        ])->assertRedirect('/admin/clients/client/'.$customerId);

        $this->assertDatabaseHas('customfieldsvalues', [
            'relid' => $customerId, 'fieldid' => $multiId, 'fieldto' => 'customers', 'value' => 'North, South',
        ], 'legacy');
        $notes = DB::connection('legacy')->table('customfieldsvalues')->where('fieldid', $notesId)->value('value');
        $this->assertStringContainsString('&lt;script&gt;', $notes);
        $this->assertStringNotContainsString('<script>', $notes);
        $this->assertDatabaseHas('activity_log', ['description' => 'Customer Info Updated [ID: '.$customerId.']'], 'legacy');
        $this->get('/admin/clients/client/'.$customerId)->assertOk()
            ->assertSee('alert(1)')
            ->assertDontSee('<script>alert(1)</script>', escape: false);

        $this->put('/admin/clients/client/'.$customerId.'/custom-fields', [
            'custom_fields' => ['customers' => [$textId => 'Safe', $choiceId => 'Bronze']],
        ])->assertRedirect();
        $this->assertDatabaseHas('customfieldsvalues', [
            'relid' => $customerId, 'fieldid' => $multiId, 'value' => '',
        ], 'legacy');
    }

    public function test_customer_custom_fields_reject_unknown_fields_invalid_choices_and_missing_required(): void
    {
        config(['legacy.customers.custom_field_writes_enabled' => true]);
        $admin = $this->staff(admin: true);
        $customerId = $this->customer('Example Co', 'first@example.test');
        $requiredId = $this->field('Reference', 'input', required: true);
        $choiceId = $this->field('Tier', 'select', options: 'Bronze, Gold');
        $linkId = $this->field('Website link', 'link');

        $this->actingAs($admin, 'staff')->put('/admin/clients/client/'.$customerId.'/custom-fields', [
            'custom_fields' => ['customers' => [$requiredId => 'Known', 999 => 'Injected']],
        ])->assertSessionHasErrors('custom_fields.customers');
        $this->put('/admin/clients/client/'.$customerId.'/custom-fields', [
            'custom_fields' => ['customers' => [$requiredId => 'Known', $choiceId => 'Platinum']],
        ])->assertSessionHasErrors('custom_fields.customers.'.$choiceId);
        $this->put('/admin/clients/client/'.$customerId.'/custom-fields', [
            'custom_fields' => ['customers' => [$choiceId => 'Gold']],
        ])->assertSessionHasErrors('custom_fields.customers.'.$requiredId);
        $this->put('/admin/clients/client/'.$customerId.'/custom-fields', [
            'custom_fields' => ['customers' => [
                $requiredId => 'Known', $linkId => ['url' => 'javascript:alert(1)', 'title' => 'Unsafe'],
            ]],
        ])->assertSessionHasErrors('custom_fields.customers.'.$linkId.'.url');
        $this->assertDatabaseCount('customfieldsvalues', 0, 'legacy');
    }

    public function test_customer_custom_fields_respect_admin_only_scope_permissions_and_disabled_gate(): void
    {
        $admin = $this->staff(admin: true);
        $staff = $this->staff();
        $customerId = $this->customer('Example Co', 'first@example.test');
        $publicId = $this->field('Public reference', 'input');
        $adminId = $this->field('Secret reference', 'input', onlyAdmin: true);
        DB::connection('legacy')->table('customfieldsvalues')->insert([
            ['relid' => $customerId, 'fieldid' => $publicId, 'fieldto' => 'customers', 'value' => 'Visible'],
            ['relid' => $customerId, 'fieldid' => $adminId, 'fieldto' => 'customers', 'value' => 'Hidden'],
        ]);

        $this->actingAs($admin, 'staff')->put('/admin/clients/client/'.$customerId.'/custom-fields', [
            'custom_fields' => ['customers' => [$publicId => 'Changed']],
        ])->assertStatus(503);

        config(['legacy.customers.custom_field_writes_enabled' => true]);
        $this->actingAs($staff, 'staff')->get('/admin/clients/client/'.$customerId.'/custom-fields/edit')->assertForbidden();
        DB::connection('legacy')->table('customer_admins')->insert([
            'customer_id' => $customerId, 'staff_id' => $staff->getKey(),
        ]);
        $this->get('/admin/clients/client/'.$customerId)->assertOk()
            ->assertSee('Public reference')->assertDontSee('Secret reference');
        $this->get('/admin/clients/client/'.$customerId.'/custom-fields/edit')->assertOk()
            ->assertSee('Public reference')->assertDontSee('Secret reference');
        $this->put('/admin/clients/client/'.$customerId.'/custom-fields', [
            'custom_fields' => ['customers' => [$adminId => 'Injected']],
        ])->assertSessionHasErrors('custom_fields.customers');
        $this->assertDatabaseHas('customfieldsvalues', ['fieldid' => $adminId, 'value' => 'Hidden'], 'legacy');
    }

    public function test_unsupported_customer_custom_field_type_fails_closed(): void
    {
        config(['legacy.customers.custom_field_writes_enabled' => true]);
        $admin = $this->staff(admin: true);
        $customerId = $this->customer('Example Co', 'first@example.test');
        $this->field('Module widget', 'module_widget');

        $this->actingAs($admin, 'staff')
            ->get('/admin/clients/client/'.$customerId.'/custom-fields/edit')->assertStatus(503);
        $this->put('/admin/clients/client/'.$customerId.'/custom-fields', [
            'custom_fields' => ['customers' => []],
        ])->assertStatus(503);
        $this->assertDatabaseCount('customfieldsvalues', 0, 'legacy');
    }

    private function staff(bool $admin = false): Staff
    {
        $id = DB::connection('legacy')->table('staff')->insertGetId([
            'firstname' => 'Team',
            'lastname' => 'Member',
            'email' => 'team@example.test',
            'password' => 'unused',
            'admin' => $admin,
        ]);

        return Staff::query()->findOrFail($id);
    }

    private function customer(string $company, string $email): int
    {
        $id = DB::connection('legacy')->table('clients')->insertGetId([
            'company' => $company,
            'phonenumber' => '0123456789',
        ]);
        DB::connection('legacy')->table('contacts')->insert([
            'userid' => $id,
            'firstname' => 'Primary',
            'lastname' => 'Contact',
            'email' => $email,
        ]);

        return $id;
    }

    private function field(string $name, string $type, ?string $options = null, bool $required = false, bool $onlyAdmin = false): int
    {
        return DB::connection('legacy')->table('customfields')->insertGetId([
            'fieldto' => 'customers', 'name' => $name, 'type' => $type,
            'options' => $options, 'required' => $required, 'only_admin' => $onlyAdmin,
        ]);
    }
}
