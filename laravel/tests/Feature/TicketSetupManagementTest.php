<?php

namespace Tests\Feature;

use App\Models\PredefinedReply;
use App\Models\Staff;
use App\Models\TicketPriority;
use App\Models\TicketService;
use App\Models\TicketStatus;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class TicketSetupManagementTest extends TestCase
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
        Schema::connection('legacy')->create('tickets_priorities', function (Blueprint $table): void {
            $table->increments('priorityid');
            $table->string('name', 50);
        });
        Schema::connection('legacy')->create('tickets_status', function (Blueprint $table): void {
            $table->increments('ticketstatusid');
            $table->string('name', 50);
            $table->integer('isdefault')->default(0);
            $table->string('statuscolor', 7)->nullable();
            $table->integer('statusorder')->nullable();
        });
        Schema::connection('legacy')->create('services', function (Blueprint $table): void {
            $table->increments('serviceid');
            $table->string('name', 50);
        });
        Schema::connection('legacy')->create('tickets', function (Blueprint $table): void {
            $table->increments('ticketid');
            $table->integer('priority');
            $table->integer('status');
            $table->integer('service')->nullable();
        });
        Schema::connection('legacy')->create('tickets_predefined_replies', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('name', 300);
            $table->text('message');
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

    public function test_support_setup_pages_require_an_administrator(): void
    {
        $this->get('/admin/tickets/priorities')->assertRedirect(route('staff.login'));
        $staff = $this->staff(false);
        foreach (['priorities', 'statuses', 'services'] as $page) {
            $this->actingAs($staff, 'staff')->get('/admin/tickets/'.$page)->assertForbidden();
        }
    }

    public function test_priority_crud_preserves_logs_reference_guard_and_default_option_cleanup(): void
    {
        $staff = $this->staff();
        $this->actingAs($staff, 'staff')->post('/admin/tickets/priority', ['name' => 'Urgent'])->assertSessionHas('status');
        $priority = TicketPriority::query()->firstOrFail();
        $this->assertDatabaseHas('activity_log', ['description' => 'New Ticket Priority Added [ID: 1, Name: Urgent]'], 'legacy');

        $this->post('/admin/tickets/priority', ['id' => $priority->getKey(), 'name' => 'Critical'])->assertSessionHas('status');
        $this->assertDatabaseHas('activity_log', ['description' => 'Ticket Priority Updated [ID: 1 Name: Critical]'], 'legacy');

        DB::connection('legacy')->table('tickets')->insert(['priority' => 1, 'status' => 1]);
        $this->delete(route('staff.ticket-priorities.destroy', $priority))->assertSessionHasErrors('priority');
        DB::connection('legacy')->table('tickets')->delete();
        DB::connection('legacy')->table('options')->insert(['name' => 'email_piping_default_priority', 'value' => '1']);
        $this->delete(route('staff.ticket-priorities.destroy', $priority))->assertSessionHas('status', 'Ticket priority deleted.');
        $this->assertDatabaseHas('options', ['name' => 'email_piping_default_priority', 'value' => ''], 'legacy');
        $this->assertDatabaseHas('activity_log', ['description' => 'Ticket Priority Deleted [ID: 1]'], 'legacy');
    }

    public function test_status_crud_validates_color_and_protects_default_or_referenced_statuses(): void
    {
        $staff = $this->staff();
        $this->actingAs($staff, 'staff')->post('/admin/tickets/status', ['name' => 'Waiting', 'statuscolor' => '#123abc', 'statusorder' => 7])->assertSessionHas('status');
        $status = TicketStatus::query()->firstOrFail();
        $this->assertDatabaseHas('tickets_status', ['name' => 'Waiting', 'statuscolor' => '#123abc', 'statusorder' => 7, 'isdefault' => 0], 'legacy');
        $this->assertDatabaseHas('activity_log', ['description' => 'New Ticket Status Added [ID: 1, Waiting]'], 'legacy');

        $this->from('/admin/tickets/statuses')->post('/admin/tickets/status', ['name' => 'Bad', 'statuscolor' => 'red'])->assertSessionHasErrors('statuscolor');
        $status->forceFill(['isdefault' => true])->save();
        $this->delete(route('staff.ticket-statuses.destroy', $status))->assertSessionHasErrors('status');
        $status->forceFill(['isdefault' => false])->save();
        DB::connection('legacy')->table('tickets')->insert(['priority' => 1, 'status' => 1]);
        $this->delete(route('staff.ticket-statuses.destroy', $status))->assertSessionHasErrors('status');
    }

    public function test_unused_nondefault_status_can_be_deleted(): void
    {
        $staff = $this->staff();
        $status = $this->createStatus();
        $this->actingAs($staff, 'staff')->delete(route('staff.ticket-statuses.destroy', $status))->assertSessionHas('status', 'Ticket status deleted.');
        $this->assertDatabaseMissing('tickets_status', ['ticketstatusid' => 1], 'legacy');
        $this->assertDatabaseHas('activity_log', ['description' => 'Ticket Status Deleted [ID: 1]'], 'legacy');
    }

    public function test_service_crud_supports_inline_staff_creation_and_reference_protection(): void
    {
        DB::connection('legacy')->table('options')->insert(['name' => 'staff_members_save_tickets_predefined_replies', 'value' => '1']);
        $this->actingAs($this->staff(false), 'staff')->postJson('/admin/tickets/service', ['name' => 'Hosting', 'ticket_area' => 1])
            ->assertOk()->assertJson(['success' => true, 'id' => 1, 'name' => 'Hosting']);
        $service = TicketService::query()->firstOrFail();
        $this->assertDatabaseHas('activity_log', ['description' => 'New Ticket Service Added [ID: 1.Hosting]'], 'legacy');

        DB::connection('legacy')->table('tickets')->insert(['priority' => 1, 'status' => 1, 'service' => 1]);
        $this->actingAs($this->staff(), 'staff')->delete(route('staff.ticket-services.destroy', $service))->assertSessionHasErrors('service');
    }

    public function test_inline_service_creation_is_forbidden_when_option_is_disabled(): void
    {
        DB::connection('legacy')->table('options')->insert(['name' => 'staff_members_save_tickets_predefined_replies', 'value' => '0']);
        $this->actingAs($this->staff(false), 'staff')->postJson('/admin/tickets/service', ['name' => 'Hosting'])->assertForbidden();
    }

    public function test_support_pages_escape_legacy_names(): void
    {
        $priority = new TicketPriority;
        $priority->forceFill(['name' => '<script>x</script>'])->save();
        $this->actingAs($this->staff(), 'staff')->get('/admin/tickets/priorities')
            ->assertOk()->assertSee('&lt;script&gt;', false)->assertDontSee($priority->name, false);
    }

    public function test_predefined_reply_crud_purifies_html_and_preserves_activity_logs(): void
    {
        $staff = $this->staff();
        $this->actingAs($staff, 'staff')->post('/admin/tickets/predefined_reply', [
            'name' => 'Welcome',
            'message' => '<p>Hello <strong>customer</strong></p><script>alert(1)</script>',
        ])->assertRedirect('/admin/tickets/predefined_reply/1');
        $reply = PredefinedReply::query()->firstOrFail();
        $this->assertStringContainsString('<strong>customer</strong>', $reply->message);
        $this->assertStringNotContainsString('<script', $reply->message);
        $this->assertDatabaseHas('activity_log', ['description' => 'New Predefined Reply Added [ID: 1, Welcome]'], 'legacy');

        $this->get(route('staff.predefined-replies.json', $reply))->assertOk()->assertJsonPath('name', 'Welcome');
        $this->post(route('staff.predefined-replies.manage', $reply), ['name' => 'Greeting', 'message' => '<p>Hi</p>'])->assertSessionHas('status');
        $this->assertDatabaseHas('activity_log', ['description' => 'Predefined Reply Updated [ID: 1, Greeting]'], 'legacy');

        $this->delete(route('staff.predefined-replies.destroy', $reply))->assertSessionHas('status', 'Predefined reply deleted.');
        $this->assertDatabaseHas('activity_log', ['description' => 'Predefined Reply Deleted [1]'], 'legacy');
    }

    public function test_nonadmin_can_create_inline_reply_only_when_legacy_option_is_enabled(): void
    {
        $staff = $this->staff(false);
        DB::connection('legacy')->table('options')->insert(['name' => 'staff_members_save_tickets_predefined_replies', 'value' => '0']);
        $this->actingAs($staff, 'staff')->postJson('/admin/tickets/predefined_reply', ['name' => 'No', 'message' => 'Denied'])->assertForbidden();
        DB::connection('legacy')->table('options')->where('name', 'staff_members_save_tickets_predefined_replies')->update(['value' => '1']);
        $this->postJson('/admin/tickets/predefined_reply', ['name' => 'Quick', 'message' => '<p>Reply</p>', 'ticket_area' => 1])
            ->assertOk()->assertJson(['success' => true, 'id' => 1]);
    }

    private function createStatus(): TicketStatus
    {
        $status = new TicketStatus;
        $status->forceFill(['name' => 'Open', 'isdefault' => false, 'statuscolor' => '#00ff00', 'statusorder' => 1])->save();

        return $status;
    }

    private function staff(bool $admin = true): Staff
    {
        $staff = new Staff;
        $staff->forceFill(['firstname' => 'Staff', 'lastname' => 'User', 'email' => uniqid('staff-', true).'@example.com', 'password' => Hash::make('password'), 'active' => true, 'admin' => $admin, 'two_factor_auth_enabled' => false])->save();

        return $staff;
    }
}
