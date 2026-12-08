<?php

namespace Tests\Feature;

use App\Application\Customers\SyncCustomerGroups;
use App\Events\CustomerGroupDeleted;
use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\Staff;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class CustomerGroupManagementTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config([
            'database.connections.legacy' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => 'tbl'],
            'legacy.enabled' => true, 'legacy.database.connection' => 'legacy',
            'legacy.database.read_only' => false, 'legacy.database.writes_enabled' => true,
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
            $table->boolean('two_factor_auth_enabled')->default(false);
        });
        Schema::connection('legacy')->create('clients', function (Blueprint $table): void {
            $table->increments('userid');
            $table->string('company')->nullable();
            $table->boolean('active')->default(true);
        });
        Schema::connection('legacy')->create('customers_groups', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('name', 255);
        });
        Schema::connection('legacy')->create('customer_groups', function (Blueprint $table): void {
            $table->increments('id');
            $table->integer('groupid');
            $table->integer('customer_id');
        });
        Schema::connection('legacy')->create('options', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('name');
            $table->text('value');
            $table->boolean('autoload')->default(true);
        });
        Schema::connection('legacy')->create('activity_log', function (Blueprint $table): void {
            $table->increments('id');
            $table->text('description');
            $table->dateTime('date');
            $table->string('staffid')->nullable();
        });
    }

    public function test_group_index_requires_an_administrator(): void
    {
        $this->get('/admin/clients/groups')->assertRedirect(route('staff.login'));
        $this->actingAs($this->staff(false), 'staff')->get('/admin/clients/groups')->assertForbidden();
    }

    public function test_administrator_can_create_and_update_a_group_with_legacy_logs(): void
    {
        $staff = $this->staff();
        $this->actingAs($staff, 'staff')->post('/admin/clients/group', ['name' => 'VIP'])->assertSessionHas('status', 'Customer group added successfully.');
        $group = CustomerGroup::query()->firstOrFail();
        $this->assertDatabaseHas('activity_log', ['description' => 'New Customer Group Created [ID:1, Name:VIP]'], 'legacy');

        $this->post('/admin/clients/group', ['id' => $group->getKey(), 'name' => 'Priority'])->assertSessionHas('status', 'Customer group updated successfully.');
        $this->assertDatabaseHas('customers_groups', ['id' => 1, 'name' => 'Priority'], 'legacy');
        $this->assertDatabaseHas('activity_log', ['description' => 'Customer Group Updated [ID:1]'], 'legacy');
    }

    public function test_nonadmin_inline_group_creation_preserves_option_and_json_contract(): void
    {
        $staff = $this->staff(false);
        DB::connection('legacy')->table('options')->insert(['name' => 'staff_members_create_inline_customer_groups', 'value' => '0']);
        $this->actingAs($staff, 'staff')->postJson('/admin/clients/group', ['name' => 'Denied'])->assertForbidden();
        DB::connection('legacy')->table('options')->where('name', 'staff_members_create_inline_customer_groups')->update(['value' => '1']);
        $this->postJson('/admin/clients/group', ['name' => 'Retail'])->assertOk()->assertJson([
            'success' => true, 'message' => 'Customer group added successfully.', 'id' => 1, 'name' => 'Retail',
        ]);
    }

    public function test_deleting_group_removes_memberships_logs_and_dispatches_replacement_event(): void
    {
        Event::fake([CustomerGroupDeleted::class]);
        $staff = $this->staff();
        $group = $this->group('VIP');
        DB::connection('legacy')->table('customer_groups')->insert(['groupid' => $group->getKey(), 'customer_id' => 9]);

        $this->actingAs($staff, 'staff')->delete(route('staff.customer-groups.destroy', $group))->assertSessionHas('status', 'Customer group deleted.');
        $this->assertDatabaseMissing('customers_groups', ['id' => 1], 'legacy');
        $this->assertDatabaseMissing('customer_groups', ['groupid' => 1], 'legacy');
        $this->assertDatabaseHas('activity_log', ['description' => 'Customer Group Deleted [ID:1]'], 'legacy');
        Event::assertDispatched(CustomerGroupDeleted::class, fn ($event): bool => $event->groupId === 1);
    }

    public function test_customer_group_sync_adds_and_removes_only_membership_differences(): void
    {
        DB::connection('legacy')->table('clients')->insert(['userid' => 1, 'company' => 'Acme']);
        $customer = Customer::query()->findOrFail(1);
        $first = $this->group('First');
        $second = $this->group('Second');
        $third = $this->group('Third');
        DB::connection('legacy')->table('customer_groups')->insert([
            ['customer_id' => 1, 'groupid' => $first->getKey()],
            ['customer_id' => 1, 'groupid' => $second->getKey()],
        ]);

        $this->assertTrue(app(SyncCustomerGroups::class)->handle($customer, [$second->getKey(), $third->getKey(), $third->getKey()]));
        $this->assertDatabaseMissing('customer_groups', ['customer_id' => 1, 'groupid' => $first->getKey()], 'legacy');
        $this->assertDatabaseHas('customer_groups', ['customer_id' => 1, 'groupid' => $second->getKey()], 'legacy');
        $this->assertDatabaseHas('customer_groups', ['customer_id' => 1, 'groupid' => $third->getKey()], 'legacy');
        $this->assertCount(2, DB::connection('legacy')->table('customer_groups')->where('customer_id', 1)->get());
    }

    public function test_group_page_escapes_legacy_names(): void
    {
        $group = $this->group('<script>x</script>');
        $this->actingAs($this->staff(), 'staff')->get('/admin/clients/groups')
            ->assertOk()->assertSee('&lt;script&gt;', false)->assertDontSee($group->name, false);
    }

    private function group(string $name): CustomerGroup
    {
        $group = new CustomerGroup;
        $group->forceFill(['name' => $name])->save();

        return $group;
    }

    private function staff(bool $admin = true): Staff
    {
        $staff = new Staff;
        $staff->forceFill(['firstname' => 'Staff', 'lastname' => 'User', 'email' => uniqid('staff-', true).'@example.com', 'password' => Hash::make('password'), 'active' => true, 'admin' => $admin, 'two_factor_auth_enabled' => false])->save();

        return $staff;
    }
}
