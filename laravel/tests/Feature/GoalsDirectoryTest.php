<?php

namespace Tests\Feature;

use App\Models\Staff;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

final class GoalsDirectoryTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.connections.legacy' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => 'tbl'],
            'legacy.enabled' => true,
            'legacy.database.connection' => 'legacy',
            'legacy.database.read_only' => false,
            'legacy.database.writes_enabled' => false,
        ]);
        DB::purge('legacy');

        Schema::connection('legacy')->create('goals', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('subject');
            $table->text('description');
            $table->date('start_date');
            $table->date('end_date');
            $table->unsignedInteger('goal_type');
            $table->unsignedInteger('contract_type')->default(0);
            $table->unsignedInteger('achievement');
            $table->boolean('notify_when_fail')->default(true);
            $table->boolean('notify_when_achieve')->default(true);
            $table->boolean('notified')->default(false);
            $table->unsignedInteger('staff_id')->default(0);
        });
        Schema::connection('legacy')->create('options', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('name');
            $table->text('value')->nullable();
        });
        Schema::connection('legacy')->create('invoices', function (Blueprint $table): void {
            $table->increments('id');
            $table->decimal('total', 11, 2)->default(0);
            $table->date('date');
            $table->unsignedInteger('sale_agent')->default(0);
            $table->unsignedInteger('status')->default(0);
        });
        Schema::connection('legacy')->create('invoicepaymentrecords', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('invoiceid');
            $table->decimal('amount', 11, 2);
            $table->date('date');
        });
        Schema::connection('legacy')->create('leads', function (Blueprint $table): void {
            $table->increments('id');
            $table->dateTime('date_converted')->nullable();
            $table->unsignedInteger('status')->default(0);
            $table->unsignedInteger('assigned')->default(0);
            $table->unsignedInteger('addedfrom')->default(0);
        });
        Schema::connection('legacy')->create('clients', function (Blueprint $table): void {
            $table->increments('userid');
            $table->dateTime('datecreated');
            $table->unsignedInteger('leadid')->nullable();
            $table->unsignedInteger('addedfrom')->default(0);
        });
        Schema::connection('legacy')->create('contracts', function (Blueprint $table): void {
            $table->increments('id');
            $table->dateTime('dateadded');
            $table->date('datestart');
            $table->unsignedInteger('contract_type')->default(0);
            $table->boolean('trash')->default(false);
            $table->unsignedInteger('addedfrom')->default(0);
        });
        Schema::connection('legacy')->create('estimates', function (Blueprint $table): void {
            $table->increments('id');
            $table->dateTime('invoiced_date')->nullable();
            $table->unsignedInteger('invoiceid')->nullable();
            $table->unsignedInteger('addedfrom')->default(0);
            $table->unsignedInteger('sale_agent')->default(0);
        });
        Schema::connection('legacy')->create('staff', function (Blueprint $table): void {
            $table->increments('staffid');
            $table->string('firstname')->default('Goal');
            $table->string('lastname')->default('Staff');
            $table->string('email')->default('goals@example.test');
            $table->string('password')->default('unused');
            $table->boolean('admin')->default(false);
            $table->boolean('active')->default(true);
            $table->boolean('is_not_staff')->default(false);
        });
        Schema::connection('legacy')->create('staff_permissions', function (Blueprint $table): void {
            $table->unsignedInteger('staff_id');
            $table->string('feature');
            $table->string('capability');
        });
        Schema::connection('legacy')->create('contracts_types', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('name');
        });
        Schema::connection('legacy')->create('activity_log', function (Blueprint $table): void {
            $table->increments('id');
            $table->text('description');
            $table->string('staffid');
            $table->dateTime('date');
        });
        config(['legacy.goals.record_writes_enabled' => false]);
    }

    public function test_directory_requires_staff_authentication_and_exact_view_capability(): void
    {
        $id = $this->goal();
        $this->get('/admin/goals')->assertRedirect(route('staff.login'));
        $staff = $this->staff();
        $this->actingAs($staff, 'staff')->get('/admin/goals')->assertForbidden();
        $this->get('/admin/goals/goal/'.$id)->assertForbidden();
        $this->permission($staff, 'view_own');
        $this->get('/admin/goals')->assertForbidden();
        $this->permission($staff, 'view');
        $this->get('/admin/goals')->assertOk()->assertSee('Quarterly goal');
    }

    public function test_list_filters_and_pagination_and_detail_are_read_only(): void
    {
        $id = $this->goal(['subject' => '<script>alert(1)</script>', 'notified' => true]);
        for ($i = 0; $i < 26; $i++) {
            $this->goal(['subject' => 'Target '.$i]);
        }
        $staff = $this->staff(true);
        $this->actingAs($staff, 'staff')->get('/admin/goals')->assertOk()->assertSee('page=2', false)->assertDontSee('New goal');
        $this->get('/admin/goals?q=Target&type=4&notified=0')->assertOk()->assertDontSee('&lt;script&gt;', false);
        $this->get('/admin/goals?q=absent')->assertOk()->assertSee('No goals found.');
        DB::connection('legacy')->table('clients')->insert(['datecreated' => '2026-12-04 10:00:00', 'addedfrom' => 0]);
        $this->get('/admin/goals/goal/'.$id)->assertOk()->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false)
            ->assertDontSee('<script>alert(1)</script>', false)->assertSee('1.00%')->assertDontSee('Edit goal');
        $this->assertSame(1, DB::connection('legacy')->table('goals')->where('notified', 1)->count());
        $this->assertSame(0, DB::connection('legacy')->table('activity_log')->count());
        $this->get('/admin/goals/goal/999')->assertNotFound();
        $this->get('/admin/goals?q[]=invalid')->assertSessionHasErrors('q');
    }

    public function test_writes_require_both_cutover_gates_and_specific_capabilities(): void
    {
        $staff = $this->staff();
        $this->permission($staff, 'view');
        $this->actingAs($staff, 'staff')->get('/admin/goals/goal')->assertForbidden();
        $this->permission($staff, 'create');
        $this->get('/admin/goals/goal')->assertStatus(503);
        $this->enableWrites();
        config(['legacy.database.read_only' => true]);
        $this->post('/admin/goals/goal', $this->data())->assertStatus(503);
        config(['legacy.database.read_only' => false]);
        $this->get('/admin/goals/goal')->assertOk()->assertSee('Save goal');
        $this->post('/admin/goals/goal', $this->data())->assertRedirect();
        $this->post('/admin/goals/goal/1', $this->data())->assertForbidden();
        $this->delete('/admin/goals/delete/1', ['confirm_delete' => 1])->assertForbidden();
        $this->assertSame(1, DB::connection('legacy')->table('goals')->count());
    }

    public function test_goal_crud_preserves_legacy_fields_and_logs_and_resets_extended_deadline(): void
    {
        $this->enableWrites();
        $staff = $this->staff(true);
        $this->travelTo(Carbon::parse('2026-12-08 12:00:00'));
        $this->actingAs($staff, 'staff')->post('/admin/goals/goal', $this->data())
            ->assertSessionHasNoErrors()->assertRedirect(route('staff.goals.show', 1));
        $this->assertDatabaseHas('goals', ['id' => 1, 'notified' => 0, 'contract_type' => 0, 'notify_when_fail' => 0], 'legacy');
        DB::connection('legacy')->table('goals')->where('id', 1)->update(['notified' => 1]);
        $this->get('/admin/goals/goal/1/edit')->assertOk();
        $this->post('/admin/goals/goal/1', $this->data(['end_date' => '2026-12-07', 'start_date' => '2026-12-01']))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('goals', ['id' => 1, 'notified' => 1], 'legacy');
        $this->post('/admin/goals/goal/1', $this->data(['subject' => 'Updated', 'notified' => 1]))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('goals', ['id' => 1, 'subject' => 'Updated', 'notified' => 0], 'legacy');
        $this->get('/admin/goals/delete/1')->assertMethodNotAllowed();
        $this->delete('/admin/goals/delete/1')->assertSessionHasErrors('confirm_delete');
        $this->delete('/admin/goals/delete/1', ['confirm_delete' => 1])->assertRedirect(route('staff.goals.index'));
        $this->assertSame(0, DB::connection('legacy')->table('goals')->count());
        $this->assertDatabaseHas('activity_log', ['description' => 'Goal Deleted [ID:1]'], 'legacy');
    }

    public function test_invalid_input_and_unknown_module_types_fail_without_mutations(): void
    {
        $this->enableWrites();
        $this->actingAs($this->staff(true), 'staff');
        foreach ([['achievement' => 0], ['goal_type' => 99], ['staff_id' => 999], ['start_date' => '2027-01-01'],
            ['goal_type' => 5, 'contract_type' => 999], ['acknowledge_notifications' => 0]] as $invalid) {
            $this->post('/admin/goals/goal', $this->data($invalid))->assertSessionHasErrors();
        }
        $id = $this->goal(['goal_type' => 99]);
        $this->get('/admin/goals/goal/'.$id)->assertOk()->assertSee('Unavailable for this module type');
        $this->get('/admin/goals/goal/'.$id.'/edit')->assertStatus(409);
        $this->post('/admin/goals/goal/'.$id, $this->data())->assertStatus(409);
        $this->delete('/admin/goals/delete/'.$id, ['confirm_delete' => 1])->assertStatus(409);
        $this->assertSame(1, DB::connection('legacy')->table('goals')->count());
        $this->assertSame(0, DB::connection('legacy')->table('activity_log')->count());
    }

    public function test_contract_goals_require_existing_type_and_active_staff(): void
    {
        $this->enableWrites();
        $staff = $this->staff(true);
        DB::connection('legacy')->table('contracts_types')->insert(['id' => 3, 'name' => 'Service']);
        $this->actingAs($staff, 'staff')->post('/admin/goals/goal', $this->data([
            'goal_type' => 5, 'contract_type' => 3, 'staff_id' => $staff->getKey(),
        ]))->assertSessionHasNoErrors()->assertRedirect();
        $this->assertDatabaseHas('goals', ['goal_type' => 5, 'contract_type' => 3, 'staff_id' => $staff->getKey()], 'legacy');
        DB::connection('legacy')->table('staff')->where('staffid', $staff->getKey())->update(['active' => 0]);
        $this->post('/admin/goals/goal', $this->data(['staff_id' => $staff->getKey()]))->assertSessionHasErrors('staff_id');
    }

    public function test_audit_failure_rolls_back_creation_update_and_deletion(): void
    {
        $id = $this->goal();
        $this->enableWrites();
        $this->actingAs($this->staff(true), 'staff');
        Schema::connection('legacy')->drop('activity_log');
        $this->post('/admin/goals/goal', $this->data())->assertStatus(500);
        $this->post('/admin/goals/goal/'.$id, $this->data(['subject' => 'Changed']))->assertStatus(500);
        $this->delete('/admin/goals/delete/'.$id, ['confirm_delete' => 1])->assertStatus(500);
        $this->assertSame(1, DB::connection('legacy')->table('goals')->count());
        $this->assertDatabaseHas('goals', ['id' => $id, 'subject' => 'Quarterly goal'], 'legacy');
    }

    private function enableWrites(): void
    {
        config(['legacy.goals.record_writes_enabled' => true, 'legacy.database.writes_enabled' => true, 'legacy.database.read_only' => false]);
    }

    private function staff(bool $admin = false): Staff
    {
        $id = DB::connection('legacy')->table('staff')->insertGetId(['admin' => $admin]);

        return Staff::query()->findOrFail($id);
    }

    private function permission(Staff $staff, string $capability): void
    {
        DB::connection('legacy')->table('staff_permissions')->insert(['staff_id' => $staff->getKey(), 'feature' => 'goals', 'capability' => $capability]);
    }

    /** @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    private function data(array $overrides = []): array
    {
        return array_replace(['subject' => 'Quarterly goal', 'description' => '', 'start_date' => '2026-12-01', 'end_date' => '2026-12-31',
            'goal_type' => 4, 'achievement' => 100, 'staff_id' => 0, 'acknowledge_notifications' => 1], $overrides);
    }

    /** @param array<string, mixed> $overrides */
    private function goal(array $overrides = []): int
    {
        $data = $this->data($overrides);
        unset($data['acknowledge_notifications']);

        return DB::connection('legacy')->table('goals')->insertGetId($data);
    }
}
