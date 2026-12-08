<?php

namespace Tests\Feature;

use App\Models\Staff;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

final class TaskDirectoryTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.connections.legacy' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => 'tbl']]);
        DB::purge('legacy');

        Schema::connection('legacy')->create('staff', function (Blueprint $table): void {
            $table->increments('staffid');
            $table->string('firstname');
            $table->string('lastname');
            $table->string('email');
            $table->string('password');
            $table->boolean('admin')->default(false);
        });
        Schema::connection('legacy')->create('staff_permissions', function (Blueprint $table): void {
            $table->unsignedInteger('staff_id');
            $table->string('feature');
            $table->string('capability');
        });
        Schema::connection('legacy')->create('options', function (Blueprint $table): void {
            $table->string('name')->primary();
            $table->string('value')->nullable();
        });
        Schema::connection('legacy')->create('tasks', function (Blueprint $table): void {
            $table->increments('id');
            $table->text('name')->nullable();
            $table->text('description')->nullable();
            $table->unsignedInteger('addedfrom');
            $table->boolean('is_added_from_contact')->default(false);
            $table->boolean('is_public')->default(false);
            $table->unsignedInteger('status')->default(1);
            $table->unsignedInteger('priority')->default(2);
            $table->string('rel_type')->nullable();
            $table->unsignedInteger('rel_id')->nullable();
            $table->date('startdate');
            $table->date('duedate')->nullable();
            $table->dateTime('dateadded');
            $table->dateTime('datefinished')->nullable();
            $table->boolean('visible_to_client')->default(false);
        });
        Schema::connection('legacy')->create('task_assigned', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('staffid');
            $table->unsignedInteger('taskid');
        });
        Schema::connection('legacy')->create('task_followers', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('staffid');
            $table->unsignedInteger('taskid');
        });
        Schema::connection('legacy')->create('task_checklist_items', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('taskid');
            $table->text('description');
            $table->boolean('finished')->default(false);
            $table->unsignedInteger('list_order')->default(0);
            $table->dateTime('dateadded');
            $table->unsignedInteger('addedfrom')->default(0);
            $table->unsignedInteger('finished_from')->default(0);
        });
        Schema::connection('legacy')->create('task_comments', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('taskid');
            $table->unsignedInteger('staffid');
            $table->unsignedInteger('contact_id')->default(0);
            $table->text('content');
            $table->unsignedInteger('file_id')->default(0);
            $table->dateTime('dateadded');
        });
        Schema::connection('legacy')->create('taskstimers', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('task_id');
            $table->string('start_time');
            $table->string('end_time')->nullable();
            $table->unsignedInteger('staff_id');
        });
        Schema::connection('legacy')->create('project_activity', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('project_id');
            $table->unsignedInteger('staff_id');
            $table->unsignedInteger('contact_id');
            $table->string('fullname');
            $table->boolean('visible_to_customer');
            $table->string('description_key');
            $table->text('additional_data')->nullable();
            $table->dateTime('dateadded');
        });
        Schema::connection('legacy')->create('project_members', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('staff_id');
            $table->unsignedInteger('project_id');
        });
        Schema::connection('legacy')->create('projects', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('name');
        });
    }

    public function test_guest_is_redirected_to_staff_login(): void
    {
        $this->get('/admin/tasks')->assertRedirect();
    }

    public function test_admin_can_filter_and_view_tasks_with_escaped_description(): void
    {
        $admin = $this->staff(true);
        $task = $this->task('Migration task', description: '<script>alert(1)</script>', status: 4);
        $this->task('Another task', status: 1);

        $this->actingAs($admin, 'staff')->get('/admin/tasks?status=4&q=Migration')
            ->assertOk()->assertSee('Migration task')->assertDontSee('Another task');
        $this->get('/admin/tasks/task/'.$task)->assertOk()
            ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false)
            ->assertDontSee('<script>alert(1)</script>', false);
        $this->get('/admin/tasks?status=8')->assertSessionHasErrors('status');
    }

    public function test_staff_sees_assigned_followed_created_and_public_tasks_but_not_private_ones(): void
    {
        $staff = $this->staff();
        $other = $this->staff();
        $assigned = $this->task('Assigned', creator: $other->getKey());
        $followed = $this->task('Followed', creator: $other->getKey());
        $this->task('Created', creator: $staff->getKey());
        $this->task('Public', creator: $other->getKey(), public: true);
        $private = $this->task('Private', creator: $other->getKey());
        DB::connection('legacy')->table('task_assigned')->insert(['staffid' => $staff->getKey(), 'taskid' => $assigned]);
        DB::connection('legacy')->table('task_followers')->insert(['staffid' => $staff->getKey(), 'taskid' => $followed]);

        $this->actingAs($staff, 'staff')->get('/admin/tasks')->assertOk()
            ->assertSee('Assigned')->assertSee('Followed')->assertSee('Created')->assertSee('Public')->assertDontSee('Private');
        $this->get('/admin/tasks/task/'.$assigned)->assertOk();
        $this->get('/admin/tasks/task/'.$private)->assertForbidden();
    }

    public function test_project_membership_visibility_requires_legacy_option(): void
    {
        $staff = $this->staff();
        $other = $this->staff();
        $project = DB::connection('legacy')->table('projects')->insertGetId(['name' => 'Client Project']);
        $task = $this->task('Project-only', creator: $other->getKey(), project: $project);
        DB::connection('legacy')->table('project_members')->insert(['staff_id' => $staff->getKey(), 'project_id' => $project]);

        $this->actingAs($staff, 'staff')->get('/admin/tasks')->assertDontSee('Project-only');
        $this->get('/admin/tasks/task/'.$task)->assertForbidden();
        DB::connection('legacy')->table('options')->insert(['name' => 'show_all_tasks_for_project_member', 'value' => '1']);
        $this->get('/admin/tasks?project_id='.$project)->assertOk()->assertSee('Project-only');
        $this->get('/admin/tasks/task/'.$task)->assertOk()->assertSee('Client Project');
    }

    public function test_global_task_view_permission_overrides_assignment_filter(): void
    {
        $staff = $this->staff();
        $other = $this->staff();
        $task = $this->task('Global task', creator: $other->getKey());
        DB::connection('legacy')->table('staff_permissions')->insert([
            'staff_id' => $staff->getKey(), 'feature' => 'tasks', 'capability' => 'view',
        ]);

        $this->actingAs($staff, 'staff')->get('/admin/tasks')->assertOk()->assertSee('Global task');
        $this->get('/admin/tasks/task/'.$task)->assertOk();
    }

    public function test_task_detail_lists_checklist_and_comments_without_rendering_untrusted_html(): void
    {
        $staff = $this->staff(true);
        $task = $this->task('Checklist task');
        DB::connection('legacy')->table('task_checklist_items')->insert([
            'taskid' => $task, 'description' => '<b>Confirm invoice</b>', 'finished' => 1,
            'list_order' => 1, 'dateadded' => '2026-01-01 00:00:00',
        ]);
        DB::connection('legacy')->table('task_comments')->insert([
            'taskid' => $task, 'staffid' => $staff->getKey(), 'content' => '<script>unsafe()</script>',
            'dateadded' => '2026-01-02 00:00:00',
        ]);

        $this->actingAs($staff, 'staff')->get('/admin/tasks/task/'.$task)->assertOk()
            ->assertSee('&lt;b&gt;Confirm invoice&lt;/b&gt;', false)
            ->assertSee('&lt;script&gt;unsafe()&lt;/script&gt;', false)
            ->assertDontSee('<script>unsafe()</script>', false)
            ->assertSee('Completed');
    }

    public function test_task_activity_is_disabled_by_default_and_unauthorized_staff_cannot_change_status(): void
    {
        $staff = $this->staff();
        $other = $this->staff();
        $task = $this->task('Private task', creator: $other->getKey(), public: true);
        $this->actingAs($staff, 'staff')->post('/admin/tasks/task/'.$task.'/status', [
            'status' => 5, 'notification_ack' => 1,
        ])->assertStatus(503);
        config(['legacy.database.writes_enabled' => true, 'legacy.database.read_only' => false,
            'legacy.tasks.activity_writes_enabled' => true]);
        $this->post('/admin/tasks/task/'.$task.'/status', [
            'status' => 5, 'notification_ack' => 1,
        ])->assertForbidden();
        $this->assertDatabaseHas('tasks', ['id' => $task, 'status' => 1], 'legacy');
    }

    public function test_assignee_can_complete_and_reopen_task_with_timer_and_project_activity(): void
    {
        $staff = $this->staff();
        $other = $this->staff();
        $project = DB::connection('legacy')->table('projects')->insertGetId(['name' => 'Client Project']);
        $task = $this->task('Complete me', creator: $other->getKey(), project: $project);
        DB::connection('legacy')->table('task_assigned')->insert(['staffid' => $staff->getKey(), 'taskid' => $task]);
        DB::connection('legacy')->table('taskstimers')->insert([
            'task_id' => $task, 'start_time' => '1000', 'staff_id' => $staff->getKey(),
        ]);
        config(['legacy.database.writes_enabled' => true, 'legacy.database.read_only' => false,
            'legacy.tasks.activity_writes_enabled' => true]);

        $this->actingAs($staff, 'staff')->post('/admin/tasks/task/'.$task.'/status', ['status' => 5])
            ->assertSessionHasErrors('notification_ack');
        $this->post('/admin/tasks/task/'.$task.'/status', ['status' => 5, 'notification_ack' => 1])
            ->assertRedirect('/admin/tasks/task/'.$task);
        $this->assertDatabaseHas('tasks', ['id' => $task, 'status' => 5], 'legacy');
        $this->assertNotNull(DB::connection('legacy')->table('tasks')->where('id', $task)->value('datefinished'));
        $this->assertNotNull(DB::connection('legacy')->table('taskstimers')->where('task_id', $task)->value('end_time'));
        $this->assertDatabaseHas('project_activity', ['project_id' => $project,
            'description_key' => 'project_activity_task_marked_complete'], 'legacy');

        $this->post('/admin/tasks/task/'.$task.'/status', ['status' => 4, 'notification_ack' => 1])
            ->assertRedirect('/admin/tasks/task/'.$task);
        $this->assertDatabaseHas('tasks', ['id' => $task, 'status' => 4, 'datefinished' => null], 'legacy');
    }

    public function test_visible_staff_can_comment_and_manage_checklist_without_cross_task_toggle(): void
    {
        $staff = $this->staff();
        $task = $this->task('My task', creator: $staff->getKey());
        $otherTask = $this->task('Other task', creator: $staff->getKey());
        config(['legacy.database.writes_enabled' => true, 'legacy.database.read_only' => false,
            'legacy.tasks.activity_writes_enabled' => true]);

        $this->actingAs($staff, 'staff')->post('/admin/tasks/task/'.$task.'/comments', [
            'content' => 'Hello <script>alert(1)</script>', 'notification_ack' => 1,
        ])->assertRedirect('/admin/tasks/task/'.$task);
        $this->assertDatabaseHas('task_comments', ['taskid' => $task, 'staffid' => $staff->getKey()], 'legacy');
        $storedContent = DB::connection('legacy')->table('task_comments')->where('taskid', $task)->value('content');
        $this->assertStringNotContainsString('<script>', $storedContent);
        $this->assertStringContainsString('Hello', $storedContent);
        $this->get('/admin/tasks/task/'.$task)->assertOk()
            ->assertSee('Hello')->assertDontSee('<script>alert(1)</script>', false);

        $this->post('/admin/tasks/task/'.$task.'/checklist', ['description' => 'Verify handover'])
            ->assertRedirect('/admin/tasks/task/'.$task);
        $item = DB::connection('legacy')->table('task_checklist_items')->where('taskid', $task)->first();
        $this->assertSame($staff->getKey(), (int) $item->addedfrom);
        $this->post('/admin/tasks/task/'.$otherTask.'/checklist/'.$item->id.'/toggle')->assertNotFound();
        $this->post('/admin/tasks/task/'.$task.'/checklist/'.$item->id.'/toggle')
            ->assertRedirect('/admin/tasks/task/'.$task);
        $this->assertDatabaseHas('task_checklist_items', ['id' => $item->id, 'finished' => 1,
            'finished_from' => $staff->getKey()], 'legacy');
    }

    public function test_private_task_comment_is_forbidden_and_legacy_read_only_gate_wins(): void
    {
        $staff = $this->staff();
        $other = $this->staff();
        $task = $this->task('Private task', creator: $other->getKey());
        config(['legacy.database.writes_enabled' => true, 'legacy.tasks.activity_writes_enabled' => true]);

        $this->actingAs($staff, 'staff')->post('/admin/tasks/task/'.$task.'/comments', [
            'content' => 'Blocked', 'notification_ack' => 1,
        ])->assertStatus(503);
        config(['legacy.database.read_only' => false]);
        $this->post('/admin/tasks/task/'.$task.'/comments', [
            'content' => 'Blocked', 'notification_ack' => 1,
        ])->assertForbidden();
        $this->assertDatabaseMissing('task_comments', ['taskid' => $task], 'legacy');
    }

    private function staff(bool $admin = false): Staff
    {
        $id = DB::connection('legacy')->table('staff')->insertGetId([
            'firstname' => 'Staff', 'lastname' => 'Member', 'email' => uniqid('staff', true).'@example.test',
            'password' => 'unused', 'admin' => $admin,
        ]);

        return Staff::query()->findOrFail($id);
    }

    private function task(string $name, ?int $creator = null, bool $public = false, ?int $project = null, string $description = '', int $status = 1): int
    {
        return DB::connection('legacy')->table('tasks')->insertGetId([
            'name' => $name, 'description' => $description, 'addedfrom' => $creator ?? 1,
            'is_public' => $public, 'rel_type' => $project ? 'project' : null, 'rel_id' => $project,
            'status' => $status, 'startdate' => '2026-01-01', 'dateadded' => '2026-01-01 00:00:00',
        ]);
    }
}
