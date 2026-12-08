<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\Staff;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class RoleManagementTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config([
            'database.connections.legacy' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => 'tbl'],
            'legacy.enabled' => true,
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
            $table->integer('role')->nullable();
            $table->boolean('is_not_staff')->default(false);
            $table->boolean('two_factor_auth_enabled')->default(false);
        });
        Schema::connection('legacy')->create('roles', function (Blueprint $table): void {
            $table->increments('roleid');
            $table->string('name', 150);
            $table->text('permissions')->nullable();
        });
        Schema::connection('legacy')->create('staff_permissions', function (Blueprint $table): void {
            $table->integer('staff_id');
            $table->string('feature', 40);
            $table->string('capability', 100);
        });
        Schema::connection('legacy')->create('modules', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('module_name', 55);
            $table->string('installed_version', 11);
            $table->boolean('active');
        });
        Schema::connection('legacy')->create('activity_log', function (Blueprint $table): void {
            $table->increments('id');
            $table->text('description');
            $table->dateTime('date');
            $table->string('staffid')->nullable();
        });
    }

    public function test_role_pages_require_authentication_and_view_capability(): void
    {
        $this->get('/admin/roles')->assertRedirect(route('staff.login'));

        $staff = $this->staff(false);
        $this->actingAs($staff, 'staff')->get('/admin/roles')->assertForbidden();
        $this->permission($staff, 'roles', 'view');

        $this->get('/admin/roles')->assertOk()->assertSee('Staff roles');
        $this->get('/admin/roles/role')->assertOk()->assertSee('New role');
    }

    public function test_capability_specific_create_and_edit_authorization_is_enforced(): void
    {
        $staff = $this->staff(false);
        $this->permission($staff, 'roles', 'view');
        $this->actingAs($staff, 'staff')->post('/admin/roles/role', ['name' => 'Denied'])->assertForbidden();

        $this->permission($staff, 'roles', 'create');
        $this->post('/admin/roles/role', ['name' => 'Support'])->assertRedirect('/admin/roles/role/1');
        $role = Role::query()->firstOrFail();

        $this->post('/admin/roles/role/'.$role->getKey(), ['name' => 'Denied edit'])->assertForbidden();
        $this->permission($staff, 'roles', 'edit');
        $this->post('/admin/roles/role/'.$role->getKey(), ['name' => 'Support team'])->assertSessionHas('status', 'Role updated successfully.');
    }

    public function test_administrator_can_create_role_with_filtered_php_serialized_permissions(): void
    {
        $admin = $this->staff();
        DB::connection('legacy')->table('modules')->insert([
            'module_name' => 'goals', 'installed_version' => '2.3.0', 'active' => 1,
        ]);

        $this->actingAs($admin, 'staff')->post('/admin/roles/role', [
            'name' => 'Manager',
            'permissions' => [
                'roles' => ['view', 'create', 'view', 'not-real'],
                'customers' => ['view_own', 'view'],
                'goals' => ['view'],
                'invented_feature' => ['delete'],
            ],
        ])->assertRedirect('/admin/roles/role/1');

        $role = Role::query()->firstOrFail();
        $this->assertSame([
            'roles' => ['view', 'create'],
            'customers' => ['view'],
            'goals' => ['view'],
        ], $role->permissions);
        $raw = DB::connection('legacy')->table('roles')->value('permissions');
        $this->assertSame(serialize($role->permissions), $raw);
        $this->assertDatabaseHas('activity_log', [
            'description' => 'New Role Added [ID: 1.Manager]',
            'staffid' => (string) $admin->getKey(),
        ], 'legacy');
    }

    public function test_updating_role_can_replace_permissions_for_assigned_staff(): void
    {
        $admin = $this->staff();
        $role = $this->role('Sales', ['roles' => ['view']]);
        $member = $this->staff(false, $role->getKey());
        $this->permission($member, 'invoices', 'delete');
        $this->permission($member, 'roles', 'view');

        $this->actingAs($admin, 'staff')->post('/admin/roles/role/'.$role->getKey(), [
            'name' => 'Sales lead',
            'permissions' => ['roles' => ['view', 'edit'], 'invoices' => ['view']],
            'update_staff_permissions' => '1',
        ])->assertSessionHas('status', 'Role updated successfully.');

        $this->assertDatabaseMissing('staff_permissions', ['staff_id' => $member->getKey(), 'feature' => 'invoices', 'capability' => 'delete'], 'legacy');
        $this->assertDatabaseHas('staff_permissions', ['staff_id' => $member->getKey(), 'feature' => 'roles', 'capability' => 'edit'], 'legacy');
        $this->assertDatabaseHas('staff_permissions', ['staff_id' => $member->getKey(), 'feature' => 'invoices', 'capability' => 'view'], 'legacy');
        $this->assertCount(3, DB::connection('legacy')->table('staff_permissions')->where('staff_id', $member->getKey())->get());
    }

    public function test_lead_permissions_are_not_copied_to_non_staff_members(): void
    {
        $admin = $this->staff();
        $role = $this->role('External', ['leads' => ['view'], 'roles' => ['view']]);
        $member = $this->staff(false, $role->getKey(), true);

        $this->actingAs($admin, 'staff')->post('/admin/roles/role/'.$role->getKey(), [
            'name' => 'External',
            'permissions' => ['leads' => ['view'], 'roles' => ['view']],
            'update_staff_permissions' => '1',
        ])->assertSessionHas('status', 'Role updated successfully.');

        $this->assertDatabaseMissing('staff_permissions', ['staff_id' => $member->getKey(), 'feature' => 'leads'], 'legacy');
        $this->assertDatabaseHas('staff_permissions', ['staff_id' => $member->getKey(), 'feature' => 'roles', 'capability' => 'view'], 'legacy');
    }

    public function test_delete_requires_capability_and_blocks_referenced_roles(): void
    {
        $role = $this->role('Used');
        $member = $this->staff(false, $role->getKey());
        $this->permission($member, 'roles', 'delete');

        $this->actingAs($member, 'staff')->delete('/admin/roles/delete/'.$role->getKey())
            ->assertSessionHas('warning', 'This role is referenced by staff and cannot be deleted.');
        $this->assertDatabaseHas('roles', ['roleid' => $role->getKey()], 'legacy');

        $role->staff()->update(['role' => null]);
        $this->delete('/admin/roles/delete/'.$role->getKey())->assertSessionHas('status', 'Role deleted.');
        $this->assertDatabaseMissing('roles', ['roleid' => $role->getKey()], 'legacy');
        $this->assertDatabaseHas('activity_log', ['description' => 'Role Deleted [ID: '.$role->getKey()], 'legacy');
    }

    public function test_role_views_escape_legacy_values_and_write_gate_blocks_mutations(): void
    {
        $role = $this->role('<script>alert(1)</script>');
        $admin = $this->staff();
        $this->actingAs($admin, 'staff')->get('/admin/roles')
            ->assertOk()->assertSee('&lt;script&gt;', false)->assertDontSee($role->name, false);

        config(['legacy.database.writes_enabled' => false]);
        $this->post('/admin/roles/role', ['name' => 'Blocked'])->assertStatus(503);
        $this->delete('/admin/roles/delete/'.$role->getKey())->assertStatus(503);
    }

    /** @param array<string, array<int, string>> $permissions */
    private function role(string $name, array $permissions = []): Role
    {
        $role = new Role;
        $role->forceFill(compact('name', 'permissions'))->save();

        return $role;
    }

    private function staff(bool $admin = true, ?int $role = null, bool $isNotStaff = false): Staff
    {
        $staff = new Staff;
        $staff->forceFill([
            'firstname' => 'Staff',
            'lastname' => 'User',
            'email' => uniqid('staff-', true).'@example.com',
            'password' => Hash::make('password'),
            'active' => true,
            'admin' => $admin,
            'role' => $role,
            'is_not_staff' => $isNotStaff,
            'two_factor_auth_enabled' => false,
        ])->save();

        return $staff;
    }

    private function permission(Staff $staff, string $feature, string $capability): void
    {
        DB::connection('legacy')->table('staff_permissions')->insert([
            'staff_id' => $staff->getKey(), 'feature' => $feature, 'capability' => $capability,
        ]);
    }
}
