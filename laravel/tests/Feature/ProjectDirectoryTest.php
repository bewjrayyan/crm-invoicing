<?php

namespace Tests\Feature;

use App\Models\Contact;
use App\Models\Staff;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

final class ProjectDirectoryTest extends TestCase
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
            $table->boolean('active')->default(true);
            $table->boolean('is_not_staff')->default(false);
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
        Schema::connection('legacy')->create('clients', function (Blueprint $table): void {
            $table->increments('userid');
            $table->string('company');
            $table->unsignedInteger('leadid')->nullable();
        });
        Schema::connection('legacy')->create('projects', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('name');
            $table->text('description')->nullable();
            $table->unsignedInteger('clientid');
            $table->unsignedInteger('status');
            $table->unsignedInteger('billing_type')->default(1);
            $table->date('start_date');
            $table->date('project_created');
            $table->date('deadline')->nullable();
            $table->dateTime('date_finished')->nullable();
            $table->unsignedInteger('progress')->default(0);
            $table->boolean('progress_from_tasks')->default(true);
            $table->decimal('project_cost', 11, 2)->nullable();
            $table->decimal('project_rate_per_hour', 11, 2)->nullable();
            $table->decimal('estimated_hours', 11, 2)->nullable();
            $table->unsignedInteger('addedfrom')->default(0);
            $table->unsignedInteger('contact_notification')->default(1);
            $table->text('notify_contacts')->nullable();
        });
        Schema::connection('legacy')->create('project_members', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('project_id');
            $table->unsignedInteger('staff_id');
        });
        Schema::connection('legacy')->create('project_settings', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('project_id');
            $table->string('name');
            $table->text('value');
        });
        Schema::connection('legacy')->create('currencies', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('name');
            $table->string('symbol')->nullable();
            $table->string('decimal_separator')->default('.');
            $table->string('thousand_separator')->default(',');
            $table->string('placement')->default('before');
            $table->boolean('isdefault')->default(false);
        });
        Schema::connection('legacy')->create('invoices', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('clientid');
            $table->unsignedInteger('project_id');
            $table->unsignedInteger('currency');
            $table->unsignedInteger('number');
            $table->string('prefix');
            $table->unsignedInteger('number_format')->default(1);
            $table->date('date');
            $table->decimal('total', 11, 2);
            $table->unsignedInteger('status');
        });
        Schema::connection('legacy')->create('estimates', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('clientid');
            $table->unsignedInteger('project_id');
            $table->unsignedInteger('currency');
            $table->unsignedInteger('number');
            $table->string('prefix');
            $table->unsignedInteger('number_format')->default(1);
            $table->date('date');
            $table->decimal('total', 11, 2);
            $table->unsignedInteger('status');
        });
        Schema::connection('legacy')->create('contracts', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('subject');
            $table->unsignedInteger('client');
            $table->unsignedInteger('project_id');
            $table->date('datestart')->nullable();
            $table->dateTime('dateadded');
            $table->boolean('not_visible_to_client')->default(false);
            $table->boolean('trash')->default(false);
            $table->boolean('signed')->default(false);
            $table->boolean('marked_as_signed')->default(false);
        });
        Schema::connection('legacy')->create('proposals', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('subject')->nullable();
            $table->string('rel_type');
            $table->unsignedInteger('rel_id');
            $table->unsignedInteger('project_id');
            $table->unsignedInteger('currency');
            $table->date('date');
            $table->decimal('total', 11, 2);
            $table->unsignedInteger('status');
        });
        Schema::connection('legacy')->create('tickets_status', function (Blueprint $table): void {
            $table->increments('ticketstatusid');
            $table->string('name');
        });
        Schema::connection('legacy')->create('tickets', function (Blueprint $table): void {
            $table->increments('ticketid');
            $table->unsignedInteger('userid');
            $table->unsignedInteger('contactid');
            $table->unsignedInteger('project_id');
            $table->unsignedInteger('merged_ticket_id')->nullable();
            $table->string('subject');
            $table->unsignedInteger('status');
            $table->dateTime('date');
            $table->dateTime('lastreply')->nullable();
        });
        Schema::connection('legacy')->create('milestones', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('project_id');
            $table->string('name');
            $table->text('description')->nullable();
            $table->boolean('description_visible_to_customer')->default(false);
            $table->boolean('hide_from_customer')->default(false);
            $table->unsignedInteger('milestone_order')->default(0);
            $table->date('start_date')->nullable();
            $table->date('due_date')->nullable();
        });
        Schema::connection('legacy')->create('tasks', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('name');
            $table->text('description')->nullable();
            $table->string('rel_type');
            $table->unsignedInteger('rel_id');
            $table->unsignedInteger('milestone')->default(0);
            $table->boolean('visible_to_client')->default(false);
            $table->unsignedInteger('status')->default(1);
            $table->unsignedInteger('priority')->default(2);
            $table->date('startdate')->nullable();
            $table->date('duedate')->nullable();
            $table->dateTime('datefinished')->nullable();
        });
        Schema::connection('legacy')->create('task_checklist_items', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('taskid');
            $table->text('description');
            $table->boolean('finished')->default(false);
            $table->unsignedInteger('list_order')->default(0);
        });
        Schema::connection('legacy')->create('task_comments', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('taskid');
            $table->text('content');
            $table->dateTime('dateadded');
        });
        Schema::connection('legacy')->create('project_notes', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('project_id');
            $table->unsignedInteger('staff_id');
            $table->string('title')->nullable();
            $table->text('content');
            $table->dateTime('dateadded');
        });
        Schema::connection('legacy')->create('projectdiscussions', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('project_id');
            $table->string('subject', 500);
            $table->text('description');
            $table->boolean('show_to_customer')->default(false);
            $table->dateTime('datecreated');
            $table->dateTime('last_activity')->nullable();
            $table->unsignedInteger('staff_id')->default(0);
            $table->unsignedInteger('contact_id')->default(0);
        });
        Schema::connection('legacy')->create('projectdiscussioncomments', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('discussion_id');
            $table->string('discussion_type', 10);
            $table->unsignedInteger('parent')->nullable();
            $table->dateTime('created');
            $table->dateTime('modified')->nullable();
            $table->text('content');
            $table->unsignedInteger('staff_id');
            $table->unsignedInteger('contact_id')->default(0);
            $table->string('fullname', 300)->nullable();
            $table->string('file_name', 300)->nullable();
            $table->string('file_mime_type', 70)->nullable();
        });
        Schema::connection('legacy')->create('project_activity', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('project_id');
            $table->unsignedInteger('staff_id');
            $table->unsignedInteger('contact_id');
            $table->string('fullname', 100)->nullable();
            $table->boolean('visible_to_customer')->default(false);
            $table->string('description_key', 500);
            $table->text('additional_data')->nullable();
            $table->dateTime('dateadded');
        });
        Schema::connection('legacy')->create('activity_log', function (Blueprint $table): void {
            $table->increments('id');
            $table->text('description');
            $table->dateTime('date');
            $table->string('staffid')->nullable();
        });
        Schema::connection('legacy')->create('project_files', function (Blueprint $table): void {
            $table->increments('id');
            $table->text('file_name');
            $table->text('original_file_name')->nullable();
            $table->string('subject')->nullable();
            $table->text('description')->nullable();
            $table->string('filetype')->nullable();
            $table->dateTime('dateadded');
            $table->dateTime('last_activity')->nullable();
            $table->unsignedInteger('project_id');
            $table->boolean('visible_to_customer')->default(false);
            $table->unsignedInteger('staffid');
            $table->unsignedInteger('contact_id')->default(0);
            $table->string('external')->nullable();
            $table->text('external_link')->nullable();
            $table->text('thumbnail_link')->nullable();
        });
    }

    public function test_internal_project_creation_is_gated_validated_and_initializes_legacy_tables(): void
    {
        $admin = $this->staff(admin: true);
        $teammate = $this->staff();
        $customer = DB::connection('legacy')->table('clients')->insertGetId(['company' => 'Project Customer']);
        $url = '/admin/projects/project';
        $this->actingAs($admin, 'staff')->get($url)->assertServiceUnavailable();
        config([
            'legacy.projects.record_writes_enabled' => true,
            'legacy.database.writes_enabled' => true,
            'legacy.database.read_only' => false,
        ]);
        $this->get($url)->assertOk()->assertSee('Create internal project');
        $data = [
            'name' => 'New internal project', 'clientid' => $customer,
            'status' => 2, 'billing_type' => 1, 'start_date' => '2026-09-29',
            'deadline' => '2026-10-30', 'project_cost' => '1250.00',
            'members' => [$teammate->getKey()], 'description' => '<script>alert(1)</script>Scope',
        ];
        $this->post($url, array_replace($data, ['clientid' => 999]))->assertSessionHasErrors('clientid');
        $this->post($url, array_replace($data, ['deadline' => '2026-09-01']))->assertSessionHasErrors('deadline');
        $this->post($url, $data)->assertRedirect();
        $project = DB::connection('legacy')->table('projects')->where('name', 'New internal project')->first();
        $this->assertNotNull($project);
        $this->assertSame('alert(1)Scope', $project->description);
        $this->assertSame(2, DB::connection('legacy')->table('project_members')->where('project_id', $project->id)->count());
        $this->assertSame(19, DB::connection('legacy')->table('project_settings')->where('project_id', $project->id)->count());
        $this->assertDatabaseHas('project_settings', ['project_id' => $project->id, 'name' => 'view_tasks', 'value' => '0'], 'legacy');
        $this->assertDatabaseHas('project_activity', ['project_id' => $project->id, 'description_key' => 'project_activity_created'], 'legacy');
        $this->assertDatabaseHas('activity_log', ['description' => 'New Project Created [ID: '.$project->id.']'], 'legacy');
        $this->get('/admin/projects/view/'.$project->id)->assertOk();
    }

    public function test_non_creator_cannot_create_project_even_with_write_switch_enabled(): void
    {
        $staff = $this->staff();
        config([
            'legacy.projects.record_writes_enabled' => true,
            'legacy.database.writes_enabled' => true,
            'legacy.database.read_only' => false,
        ]);
        $this->actingAs($staff, 'staff')->get('/admin/projects/project')->assertForbidden();
        $this->post('/admin/projects/project', [])->assertForbidden();
    }

    public function test_administrator_can_list_and_view_projects_with_escaped_description(): void
    {
        $staff = $this->staff(admin: true);
        $project = $this->project('<script>Project</script>');

        $this->actingAs($staff, 'staff')->get('/admin/projects')->assertOk()->assertSee('Project', false);
        $this->get('/admin/projects/view/'.$project)->assertOk()
            ->assertSee('&lt;script&gt;Project&lt;/script&gt;', false)
            ->assertDontSee('<script>Project</script>', false);
    }

    public function test_customer_project_list_and_detail_require_permission_and_ownership(): void
    {
        $active = $this->project('Customer project');
        $customerId = (int) DB::connection('legacy')->table('projects')->where('id', $active)->value('clientid');
        $finished = $this->project('Finished project');
        DB::connection('legacy')->table('projects')->where('id', $finished)
            ->update(['clientid' => $customerId, 'status' => 4]);
        $other = $this->project('Other company project');
        $contact = $this->customerContact($customerId);
        DB::connection('legacy')->table('project_notes')->insert([
            'project_id' => $active, 'staff_id' => 1, 'content' => 'Internal project note',
            'dateadded' => '2026-01-01 00:00:00',
        ]);

        $this->get('/clients/projects')->assertRedirect();
        $this->actingAs($contact, 'client')->get('/clients/projects')->assertForbidden();
        $this->grantContactProjects($contact);
        $this->get('/clients/projects')->assertOk()->assertSee('Customer project')
            ->assertDontSee('Finished project')->assertDontSee('Other company project');
        $this->get('/clients/projects/4')->assertOk()->assertSee('Finished project');
        $this->get('/clients/project/'.$active)->assertOk()->assertDontSee('Internal project note');
        $this->get('/clients/project/'.$finished)->assertOk();
        $this->get('/clients/project/'.$other)->assertNotFound();
        DB::connection('legacy')->table('contacts')->where('id', $contact->getKey())->update(['active' => 0]);
        $contact->refresh();
        $this->get('/clients/projects')->assertForbidden();
    }

    public function test_customer_tasks_enforce_project_settings_row_visibility_and_hidden_milestones(): void
    {
        $project = $this->project('Task project');
        $otherProject = $this->project('Other customer project');
        $customerId = (int) DB::connection('legacy')->table('projects')->where('id', $project)->value('clientid');
        $contact = $this->customerContact($customerId);
        $this->grantContactProjects($contact);
        DB::connection('legacy')->table('project_settings')->insert([
            ['project_id' => $project, 'name' => 'available_features', 'value' => serialize(['project_tasks' => 1])],
            ['project_id' => $project, 'name' => 'view_tasks', 'value' => '0'],
            ['project_id' => $project, 'name' => 'view_task_checklist_items', 'value' => '0'],
            ['project_id' => $project, 'name' => 'view_task_comments', 'value' => '0'],
        ]);
        $hiddenMilestone = DB::connection('legacy')->table('milestones')->insertGetId([
            'project_id' => $project, 'name' => 'Private milestone', 'hide_from_customer' => 1,
        ]);
        $shownMilestone = DB::connection('legacy')->table('milestones')->insertGetId([
            'project_id' => $project, 'name' => 'Public milestone', 'hide_from_customer' => 0,
        ]);
        $visible = DB::connection('legacy')->table('tasks')->insertGetId([
            'name' => 'Shared task', 'description' => '<p>Safe detail</p><script>alert(1)</script>',
            'rel_type' => 'project', 'rel_id' => $project, 'visible_to_client' => 1,
            'milestone' => 0, 'startdate' => '2026-01-01',
        ]);
        $listed = DB::connection('legacy')->table('tasks')->insertGetId([
            'name' => 'Milestone task', 'rel_type' => 'project', 'rel_id' => $project,
            'visible_to_client' => 1, 'milestone' => $shownMilestone,
        ]);
        $hidden = DB::connection('legacy')->table('tasks')->insertGetId([
            'name' => 'Hidden milestone task', 'rel_type' => 'project', 'rel_id' => $project,
            'visible_to_client' => 1, 'milestone' => $hiddenMilestone,
        ]);
        $internal = DB::connection('legacy')->table('tasks')->insertGetId([
            'name' => 'Internal task', 'rel_type' => 'project', 'rel_id' => $project,
            'visible_to_client' => 0,
        ]);
        $foreign = DB::connection('legacy')->table('tasks')->insertGetId([
            'name' => 'Foreign task', 'rel_type' => 'project', 'rel_id' => $otherProject,
            'visible_to_client' => 1,
        ]);
        DB::connection('legacy')->table('task_checklist_items')->insert([
            'taskid' => $visible, 'description' => 'Shared checklist', 'finished' => 0,
        ]);
        DB::connection('legacy')->table('task_comments')->insert([
            'taskid' => $visible, 'content' => '<script>Unsafe comment</script>',
            'dateadded' => '2026-01-01 00:00:00',
        ]);
        $base = '/clients/project/'.$project;

        $this->get($base.'/tasks')->assertRedirect();
        $this->actingAs($contact, 'client')->get($base.'/tasks')->assertNotFound();
        DB::connection('legacy')->table('project_settings')->where('project_id', $project)
            ->where('name', 'view_tasks')->update(['value' => '1']);
        $this->get($base)->assertOk()->assertSee('Tasks');
        $this->get($base.'/tasks')->assertOk()->assertSee('Shared task')->assertSee('Milestone task')
            ->assertDontSee('Hidden milestone task')->assertDontSee('Internal task')->assertDontSee('Foreign task');
        $this->get($base.'/tasks/'.$visible)->assertOk()->assertSee('Safe detail')
            ->assertDontSee('<script>', false)->assertDontSee('Shared checklist')->assertDontSee('Unsafe comment');
        $this->get($base.'/tasks/'.$listed)->assertOk()->assertSee('Public milestone');
        foreach ([$hidden, $internal, $foreign] as $taskId) {
            $this->get($base.'/tasks/'.$taskId)->assertNotFound();
        }
        $this->get('/clients/project/'.$otherProject.'/tasks')->assertNotFound();
        DB::connection('legacy')->table('project_settings')->where('project_id', $project)
            ->where('name', 'view_task_checklist_items')->update(['value' => '1']);
        DB::connection('legacy')->table('project_settings')->where('project_id', $project)
            ->where('name', 'view_task_comments')->update(['value' => '1']);
        $this->get($base.'/tasks/'.$visible)->assertOk()->assertSee('Shared checklist')
            ->assertSee('&lt;script&gt;Unsafe comment&lt;/script&gt;', false)
            ->assertDontSee('<script>Unsafe comment</script>', false);
        DB::connection('legacy')->table('project_settings')->where('project_id', $project)
            ->where('name', 'available_features')->update(['value' => serialize(['project_tasks' => 0])]);
        $this->get($base.'/tasks')->assertNotFound();
        $this->get($base.'/tasks/'.$visible)->assertNotFound();
    }

    public function test_customer_project_finance_tabs_are_scoped_to_project_company_feature_and_permissions(): void
    {
        $project = $this->project('Sales project');
        $otherProject = $this->project('Another project');
        $customerId = (int) DB::connection('legacy')->table('projects')->where('id', $project)->value('clientid');
        $contact = $this->customerContact($customerId);
        $this->grantContactProjects($contact);
        DB::connection('legacy')->table('contact_permissions')->insert([
            ['userid' => $contact->getKey(), 'permission_id' => 1],
            ['userid' => $contact->getKey(), 'permission_id' => 2],
            ['userid' => $contact->getKey(), 'permission_id' => 3],
        ]);
        DB::connection('legacy')->table('project_settings')->insert([
            'project_id' => $project, 'name' => 'available_features',
            'value' => serialize(['project_invoices' => 1, 'project_estimates' => 1, 'project_contracts' => 1]),
        ]);
        $currency = DB::connection('legacy')->table('currencies')->insertGetId([
            'name' => 'MYR', 'symbol' => 'RM', 'decimal_separator' => '.',
            'thousand_separator' => ',', 'placement' => 'before',
        ]);
        foreach (['invoices' => 6, 'estimates' => 1] as $table => $draftStatus) {
            $base = ['clientid' => $customerId, 'project_id' => $project, 'currency' => $currency,
                'number' => 101, 'prefix' => $table === 'invoices' ? 'INV-' : 'EST-',
                'date' => '2026-01-01', 'total' => 100.00, 'status' => 2];
            DB::connection('legacy')->table($table)->insert($base);
            DB::connection('legacy')->table($table)->insert([...$base, 'number' => 102, 'status' => $draftStatus]);
            DB::connection('legacy')->table($table)->insert([...$base, 'number' => 999, 'project_id' => $otherProject]);
            DB::connection('legacy')->table($table)->insert([...$base, 'number' => 888, 'clientid' => 999]);
        }
        DB::connection('legacy')->table('contracts')->insert([
            ['subject' => 'Shared contract', 'client' => $customerId, 'project_id' => $project, 'dateadded' => '2026-01-01 00:00:00', 'not_visible_to_client' => 0, 'trash' => 0],
            ['subject' => 'Hidden contract', 'client' => $customerId, 'project_id' => $project, 'dateadded' => '2026-01-01 00:00:00', 'not_visible_to_client' => 1, 'trash' => 0],
            ['subject' => 'Trashed contract', 'client' => $customerId, 'project_id' => $project, 'dateadded' => '2026-01-01 00:00:00', 'not_visible_to_client' => 0, 'trash' => 1],
            ['subject' => 'Other project contract', 'client' => $customerId, 'project_id' => $otherProject, 'dateadded' => '2026-01-01 00:00:00', 'not_visible_to_client' => 0, 'trash' => 0],
            ['subject' => 'Other customer contract', 'client' => 999, 'project_id' => $project, 'dateadded' => '2026-01-01 00:00:00', 'not_visible_to_client' => 0, 'trash' => 0],
        ]);
        DB::connection('legacy')->table('options')->insert([
            ['name' => 'exclude_invoice_from_client_area_with_draft_status', 'value' => '1'],
            ['name' => 'exclude_estimate_from_client_area_with_draft_status', 'value' => '1'],
        ]);
        $base = '/clients/project/'.$project;

        $this->get($base.'/invoices')->assertRedirect();
        $this->actingAs($contact, 'client')->get($base)->assertOk()
            ->assertSee($base.'/invoices', false)->assertSee($base.'/estimates', false)
            ->assertSee($base.'/contracts', false);
        $this->get($base.'/invoices')->assertOk()->assertSee('INV-0101')
            ->assertDontSee('INV-0102')->assertDontSee('INV-0999')->assertDontSee('INV-0888');
        $this->get($base.'/estimates')->assertOk()->assertSee('EST-0101')
            ->assertDontSee('EST-0102')->assertDontSee('EST-0999')->assertDontSee('EST-0888');
        $this->get($base.'/contracts')->assertOk()->assertSee('Shared contract')
            ->assertDontSee('Hidden contract')->assertDontSee('Trashed contract')
            ->assertDontSee('Other project contract')->assertDontSee('Other customer contract');
        $this->get('/clients/project/'.$otherProject.'/invoices')->assertNotFound();
        DB::connection('legacy')->table('contact_permissions')->where('userid', $contact->getKey())
            ->where('permission_id', 1)->delete();
        $this->get($base.'/invoices')->assertForbidden();
        $this->get($base)->assertOk()->assertDontSee($base.'/invoices', false);
        DB::connection('legacy')->table('project_settings')->where('project_id', $project)
            ->where('name', 'available_features')->update(['value' => serialize(['project_invoices' => 1])]);
        $this->get($base.'/estimates')->assertNotFound();
        $this->get($base.'/contracts')->assertNotFound();
    }

    public function test_customer_project_proposals_and_tickets_follow_legacy_contact_visibility(): void
    {
        $project = $this->project('Support project');
        $otherProject = $this->project('Other project');
        $customerId = (int) DB::connection('legacy')->table('projects')->where('id', $project)->value('clientid');
        DB::connection('legacy')->table('projects')->where('id', $otherProject)->update(['clientid' => $customerId]);
        DB::connection('legacy')->table('clients')->where('userid', $customerId)->update(['leadid' => 88]);
        $contact = $this->customerContact($customerId);
        $this->grantContactProjects($contact);
        DB::connection('legacy')->table('contact_permissions')->insert([
            ['userid' => $contact->getKey(), 'permission_id' => 4],
            ['userid' => $contact->getKey(), 'permission_id' => 5],
        ]);
        DB::connection('legacy')->table('project_settings')->insert([
            'project_id' => $project, 'name' => 'available_features',
            'value' => serialize(['project_proposals' => 1, 'project_tickets' => 1]),
        ]);
        $currency = DB::connection('legacy')->table('currencies')->insertGetId([
            'name' => 'MYR', 'symbol' => 'RM', 'isdefault' => 1,
        ]);
        $proposal = ['project_id' => $project, 'currency' => $currency, 'date' => '2026-01-01',
            'total' => 100.00, 'status' => 1, 'rel_type' => 'customer', 'rel_id' => $customerId];
        foreach ([
            [...$proposal, 'subject' => 'Customer proposal'],
            [...$proposal, 'subject' => 'Lead proposal', 'rel_type' => 'lead', 'rel_id' => 88],
            [...$proposal, 'subject' => 'Foreign lead proposal', 'rel_type' => 'lead', 'rel_id' => 99],
            [...$proposal, 'subject' => 'Other project proposal', 'project_id' => $otherProject],
            [...$proposal, 'subject' => 'Draft proposal', 'status' => 6],
        ] as $row) {
            DB::connection('legacy')->table('proposals')->insert($row);
        }
        $ticket = ['userid' => $customerId, 'contactid' => $contact->getKey(),
            'project_id' => $project, 'status' => 1, 'date' => '2026-01-01 00:00:00'];
        foreach ([
            [...$ticket, 'subject' => 'Own ticket'],
            [...$ticket, 'subject' => 'Other contact ticket', 'contactid' => 999],
            [...$ticket, 'subject' => 'Merged ticket', 'merged_ticket_id' => 1],
            [...$ticket, 'subject' => 'Other project ticket', 'project_id' => $otherProject],
            [...$ticket, 'subject' => 'Other customer ticket', 'userid' => 999],
        ] as $row) {
            DB::connection('legacy')->table('tickets')->insert($row);
        }
        DB::connection('legacy')->table('options')->insert([
            ['name' => 'only_show_contact_tickets', 'value' => '1'],
            ['name' => 'exclude_proposal_from_client_area_with_draft_status', 'value' => '1'],
        ]);
        $base = '/clients/project/'.$project;

        $this->get($base.'/proposals')->assertRedirect();
        $this->actingAs($contact, 'client')->get($base)->assertOk()
            ->assertSee($base.'/proposals', false)->assertSee($base.'/tickets', false);
        $this->get($base.'/proposals')->assertOk()->assertSee('Customer proposal')
            ->assertSee('Lead proposal')->assertDontSee('Foreign lead proposal')
            ->assertDontSee('Other project proposal')->assertDontSee('Draft proposal');
        $this->get($base.'/tickets')->assertOk()->assertSee('Own ticket')
            ->assertDontSee('Other contact ticket')->assertDontSee('Merged ticket')
            ->assertDontSee('Other project ticket')->assertDontSee('Other customer ticket');
        DB::connection('legacy')->table('contacts')->where('id', $contact->getKey())->update(['is_primary' => 1]);
        $contact->refresh();
        $this->get($base.'/tickets')->assertOk()->assertSee('Other contact ticket');
        DB::connection('legacy')->table('contact_permissions')->where('userid', $contact->getKey())
            ->where('permission_id', 5)->delete();
        $this->get($base.'/tickets')->assertForbidden();
        $this->get($base)->assertOk()->assertDontSee($base.'/tickets', false);
        DB::connection('legacy')->table('project_settings')->where('project_id', $project)
            ->where('name', 'available_features')->update(['value' => serialize(['project_tickets' => 1])]);
        $this->get($base.'/proposals')->assertNotFound();
    }

    public function test_customer_project_files_require_feature_and_customer_visibility(): void
    {
        $project = $this->project('Shared files project');
        $customerId = (int) DB::connection('legacy')->table('projects')->where('id', $project)->value('clientid');
        $contact = $this->customerContact($customerId);
        $this->grantContactProjects($contact);
        $publicFile = DB::connection('legacy')->table('project_files')->insertGetId([
            'project_id' => $project, 'file_name' => 'shared.txt', 'original_file_name' => 'shared.txt',
            'dateadded' => '2026-01-01 00:00:00', 'staffid' => 1, 'visible_to_customer' => 1,
        ]);
        $privateFile = DB::connection('legacy')->table('project_files')->insertGetId([
            'project_id' => $project, 'file_name' => 'private.txt', 'original_file_name' => 'private.txt',
            'dateadded' => '2026-01-01 00:00:00', 'staffid' => 1, 'visible_to_customer' => 0,
        ]);
        $externalFile = DB::connection('legacy')->table('project_files')->insertGetId([
            'project_id' => $project, 'file_name' => 'remote.txt', 'external' => 'dropbox',
            'dateadded' => '2026-01-01 00:00:00', 'staffid' => 1, 'visible_to_customer' => 1,
        ]);
        Storage::fake('local');
        Storage::disk('local')->put('attachments/projects/'.$project.'/shared.txt', 'Shared data');
        Storage::disk('local')->put('attachments/projects/'.$project.'/private.txt', 'Private data');
        Storage::disk('local')->put('attachments/projects/'.$project.'/remote.txt', 'Not a local download');
        $base = '/clients/project/'.$project.'/files';

        $this->actingAs($contact, 'client')->get($base)->assertNotFound();
        DB::connection('legacy')->table('project_settings')->insert([
            'project_id' => $project, 'name' => 'available_features',
            'value' => serialize(['project_files' => 1]),
        ]);
        $this->get('/clients/project/'.$project)->assertOk()->assertSee('Shared files');
        $this->get($base)->assertOk()->assertSee('shared.txt')->assertDontSee('private.txt');
        $this->get($base.'/'.$publicFile.'/download')->assertOk()->assertDownload('shared.txt')
            ->assertHeader('Cache-Control', 'no-store, private');
        $this->get($base.'/'.$privateFile.'/download')->assertNotFound();
        $this->get($base.'/'.$externalFile.'/download')->assertNotFound();
        $otherProject = $this->project('Different customer');
        $this->get('/clients/project/'.$otherProject.'/files')->assertNotFound();
        $this->get('/clients/project/'.$otherProject.'/files/'.$publicFile.'/download')->assertNotFound();
        DB::connection('legacy')->table('project_settings')->where('project_id', $project)
            ->update(['value' => serialize(['project_files' => 0])]);
        $this->get($base)->assertNotFound();
        $this->get($base.'/'.$publicFile.'/download')->assertNotFound();
    }

    public function test_customer_milestones_obey_both_feature_settings_and_row_visibility(): void
    {
        $project = $this->project('Milestone project');
        $customerId = (int) DB::connection('legacy')->table('projects')->where('id', $project)->value('clientid');
        $contact = $this->customerContact($customerId);
        $this->grantContactProjects($contact);
        DB::connection('legacy')->table('milestones')->insert([
            ['project_id' => $project, 'name' => 'Visible milestone', 'description' => 'Public description', 'description_visible_to_customer' => 1, 'hide_from_customer' => 0],
            ['project_id' => $project, 'name' => 'Hidden detail milestone', 'description' => 'Internal description', 'description_visible_to_customer' => 0, 'hide_from_customer' => 0],
            ['project_id' => $project, 'name' => 'Private milestone', 'description' => 'Private', 'description_visible_to_customer' => 1, 'hide_from_customer' => 1],
        ]);
        DB::connection('legacy')->table('project_settings')->insert([
            ['project_id' => $project, 'name' => 'available_features', 'value' => serialize(['project_milestones' => 1])],
            ['project_id' => $project, 'name' => 'view_milestones', 'value' => '0'],
        ]);

        $url = '/clients/project/'.$project.'/milestones';
        $this->actingAs($contact, 'client')->get($url)->assertNotFound();
        DB::connection('legacy')->table('project_settings')->where('project_id', $project)
            ->where('name', 'view_milestones')->update(['value' => '1']);
        $this->get($url)->assertOk()->assertSee('Visible milestone')->assertSee('Public description')
            ->assertSee('Hidden detail milestone')->assertDontSee('Internal description')
            ->assertDontSee('Private milestone');
    }

    public function test_customer_activity_and_discussions_do_not_expose_internal_rows(): void
    {
        $project = $this->project('Discussion project');
        $customerId = (int) DB::connection('legacy')->table('projects')->where('id', $project)->value('clientid');
        $contact = $this->customerContact($customerId);
        $this->grantContactProjects($contact);
        DB::connection('legacy')->table('project_settings')->insert([
            ['project_id' => $project, 'name' => 'available_features', 'value' => serialize(['project_activity' => 1, 'project_discussions' => 1])],
            ['project_id' => $project, 'name' => 'view_activity_log', 'value' => '1'],
        ]);
        DB::connection('legacy')->table('project_activity')->insert([
            ['project_id' => $project, 'staff_id' => 1, 'contact_id' => 0, 'description_key' => 'public_update', 'additional_data' => 'Shared update', 'dateadded' => '2026-01-01 00:00:00', 'visible_to_customer' => 1],
            ['project_id' => $project, 'staff_id' => 1, 'contact_id' => 0, 'description_key' => 'secret_update', 'additional_data' => 'Internal activity', 'dateadded' => '2026-01-01 00:00:00', 'visible_to_customer' => 0],
        ]);
        $shared = DB::connection('legacy')->table('projectdiscussions')->insertGetId([
            'project_id' => $project, 'subject' => 'Shared discussion',
            'description' => '<p>Safe topic</p><script>alert(1)</script>',
            'show_to_customer' => 1, 'datecreated' => '2026-01-01 00:00:00',
        ]);
        $private = DB::connection('legacy')->table('projectdiscussions')->insertGetId([
            'project_id' => $project, 'subject' => 'Internal discussion',
            'description' => 'Secret', 'show_to_customer' => 0, 'datecreated' => '2026-01-01 00:00:00',
        ]);
        DB::connection('legacy')->table('projectdiscussioncomments')->insert([
            'discussion_id' => $shared, 'discussion_type' => 'regular',
            'content' => '<p>Safe reply</p><img src=x onerror=alert(1)>',
            'created' => '2026-01-01 00:00:00', 'staff_id' => 1,
        ]);

        $base = '/clients/project/'.$project;
        $this->actingAs($contact, 'client')->get($base.'/activity')->assertOk()
            ->assertSee('Shared update')->assertDontSee('Internal activity');
        $this->get($base.'/discussions')->assertOk()->assertSee('Shared discussion')
            ->assertDontSee('Internal discussion');
        $this->get($base.'/discussions/'.$shared)->assertOk()
            ->assertSee('Safe topic')->assertSee('Safe reply')
            ->assertDontSee('<script>', false)->assertDontSee('onerror=', false);
        $this->get($base.'/discussions/'.$private)->assertNotFound();
        DB::connection('legacy')->table('project_settings')->where('project_id', $project)
            ->where('name', 'view_activity_log')->update(['value' => '0']);
        $this->get($base.'/activity')->assertNotFound();
        DB::connection('legacy')->table('project_settings')->where('project_id', $project)
            ->where('name', 'available_features')->update(['value' => serialize(['project_activity' => 1])]);
        $this->get($base.'/discussions')->assertNotFound();
        $this->get($base.'/discussions/'.$shared)->assertNotFound();
    }

    public function test_project_member_sees_only_assigned_projects(): void
    {
        $staff = $this->staff();
        $assigned = $this->project('Assigned');
        $other = $this->project('Other');
        DB::connection('legacy')->table('project_members')->insert(['project_id' => $assigned, 'staff_id' => $staff->getKey()]);

        $this->actingAs($staff, 'staff')->get('/admin/projects')
            ->assertOk()->assertSee('Assigned')->assertDontSee('Other');
        $this->get('/admin/projects/view/'.$assigned)->assertOk();
        $this->get('/admin/projects/view/'.$other)->assertForbidden();
    }

    public function test_non_member_without_view_permission_is_denied(): void
    {
        $staff = $this->staff();
        $project = $this->project('Private');

        $this->actingAs($staff, 'staff')->get('/admin/projects')->assertForbidden();
        $this->get('/admin/projects/view/'.$project)->assertForbidden();
    }

    public function test_staff_with_global_project_view_permission_can_see_unassigned_projects(): void
    {
        $staff = $this->staff();
        $project = $this->project('Shared Project');
        DB::connection('legacy')->table('staff_permissions')->insert([
            'staff_id' => $staff->getKey(), 'feature' => 'projects', 'capability' => 'view',
        ]);

        $this->actingAs($staff, 'staff')->get('/admin/projects')->assertOk()->assertSee('Shared Project');
        $this->get('/admin/projects/view/'.$project)->assertOk();
    }

    public function test_project_notes_are_private_to_staff_and_writes_are_gated(): void
    {
        $owner = $this->staff(admin: true);
        $other = $this->staff();
        $project = $this->project('Private notes');
        DB::connection('legacy')->table('project_members')->insert(['project_id' => $project, 'staff_id' => $other->getKey()]);

        $this->actingAs($owner, 'staff')->post('/admin/projects/view/'.$project.'/notes', [
            'title' => 'Secret', 'content' => 'Internal only',
        ])->assertStatus(503);
        config(['legacy.database.writes_enabled' => true, 'legacy.database.read_only' => false,
            'legacy.projects.notes_writes_enabled' => true]);
        $this->post('/admin/projects/view/'.$project.'/notes', [
            'title' => 'Secret', 'content' => '<script>unsafe()</script> Internal only',
        ])->assertRedirect('/admin/projects/view/'.$project);
        $note = DB::connection('legacy')->table('project_notes')->where('project_id', $project)->first();
        $this->assertSame($owner->getKey(), (int) $note->staff_id);
        $this->get('/admin/projects/view/'.$project)->assertSee('&lt;script&gt;unsafe()&lt;/script&gt;', false);
        $this->actingAs($other, 'staff')->get('/admin/projects/view/'.$project)
            ->assertOk()->assertDontSee('Internal only');
        $this->put('/admin/projects/view/'.$project.'/notes/'.$note->id, [
            'title' => 'Stolen', 'content' => 'Changed',
        ])->assertNotFound();
        $this->delete('/admin/projects/view/'.$project.'/notes/'.$note->id)->assertNotFound();
        $this->assertDatabaseHas('project_notes', ['id' => $note->id, 'title' => 'Secret'], 'legacy');
        $this->actingAs($owner, 'staff')->put('/admin/projects/view/'.$project.'/notes/'.$note->id, [
            'title' => 'Updated', 'content' => 'Owner changed',
        ])->assertRedirect('/admin/projects/view/'.$project);
        $this->assertDatabaseHas('project_notes', ['id' => $note->id, 'title' => 'Updated'], 'legacy');
        $this->delete('/admin/projects/view/'.$project.'/notes/'.$note->id)
            ->assertRedirect('/admin/projects/view/'.$project);
        $this->assertDatabaseMissing('project_notes', ['id' => $note->id], 'legacy');
    }

    public function test_member_can_read_discussions_but_cross_project_and_outsider_access_are_denied(): void
    {
        $member = $this->staff();
        $outsider = $this->staff();
        $project = $this->project('Assigned');
        $other = $this->project('Other');
        DB::connection('legacy')->table('project_members')->insert(['project_id' => $project, 'staff_id' => $member->getKey()]);
        $discussion = DB::connection('legacy')->table('projectdiscussions')->insertGetId([
            'project_id' => $project, 'subject' => 'Internal thread', 'description' => '<script>unsafe()</script>',
            'datecreated' => '2026-01-01 00:00:00',
        ]);

        $this->actingAs($member, 'staff')->get('/admin/projects/view/'.$project.'/discussions')
            ->assertOk()->assertSee('Internal thread');
        $this->get('/admin/projects/view/'.$project.'/discussions/'.$discussion)
            ->assertOk()->assertSee('unsafe()')
            ->assertDontSee('<script>unsafe()</script>', false);
        $this->get('/admin/projects/view/'.$other.'/discussions/'.$discussion)->assertForbidden();
        $this->actingAs($outsider, 'staff')->get('/admin/projects/view/'.$project.'/discussions')->assertForbidden();
    }

    public function test_internal_discussion_create_and_reply_are_gated_scoped_and_logged(): void
    {
        $member = $this->staff();
        $project = $this->project('Project');
        $other = $this->project('Other');
        DB::connection('legacy')->table('project_members')->insert(['project_id' => $project, 'staff_id' => $member->getKey()]);
        $url = '/admin/projects/view/'.$project.'/discussions';
        config(['legacy.database.writes_enabled' => true, 'legacy.database.read_only' => false,
            'legacy.projects.discussions_writes_enabled' => false]);
        $this->actingAs($member, 'staff')->post($url, [
            'subject' => 'Kickoff', 'description' => 'Start work', 'notification_ack' => 1,
        ])->assertStatus(503);
        config(['legacy.projects.discussions_writes_enabled' => true]);
        $this->post($url, ['subject' => 'Kickoff', 'description' => 'Start work'])
            ->assertSessionHasErrors('notification_ack');
        $this->post($url, [
            'subject' => 'Kickoff', 'description' => "Start\nwork", 'notification_ack' => 1,
            'show_to_customer' => 1,
        ])->assertRedirect();
        $discussion = DB::connection('legacy')->table('projectdiscussions')->where('project_id', $project)->first();
        $this->assertSame(0, (int) $discussion->show_to_customer);
        $this->assertDatabaseHas('project_activity', [
            'project_id' => $project, 'description_key' => 'project_activity_created_discussion',
            'visible_to_customer' => 0,
        ], 'legacy');

        $this->post($url.'/'.$discussion->id.'/comments', [
            'content' => 'Hello <script>alert(1)</script>', 'notification_ack' => 1,
        ])->assertRedirect();
        $this->assertDatabaseHas('projectdiscussioncomments', [
            'discussion_id' => $discussion->id, 'discussion_type' => 'regular', 'staff_id' => $member->getKey(),
        ], 'legacy');
        $this->assertNotNull(DB::connection('legacy')->table('projectdiscussions')
            ->where('id', $discussion->id)->value('last_activity'));
        $this->get($url.'/'.$discussion->id)->assertOk()->assertSee('Hello')
            ->assertDontSee('<script>', false);
        $this->post('/admin/projects/view/'.$other.'/discussions/'.$discussion->id.'/comments', [
            'content' => 'Cross project', 'notification_ack' => 1,
        ])->assertForbidden();
        $admin = $this->staff(admin: true);
        $this->actingAs($admin, 'staff')->get('/admin/projects/view/'.$other.'/discussions/'.$discussion->id)
            ->assertNotFound();
        $this->post('/admin/projects/view/'.$other.'/discussions/'.$discussion->id.'/comments', [
            'content' => 'Cross project', 'notification_ack' => 1,
        ])->assertNotFound();
        $this->assertDatabaseHas('project_activity', [
            'project_id' => $project, 'description_key' => 'project_activity_commented_on_discussion',
            'visible_to_customer' => 0,
        ], 'legacy');
    }

    public function test_customer_visible_discussion_cannot_be_replied_to_from_laravel(): void
    {
        $staff = $this->staff(admin: true);
        $project = $this->project('Customer-visible');
        $discussion = DB::connection('legacy')->table('projectdiscussions')->insertGetId([
            'project_id' => $project, 'subject' => 'Customer thread', 'description' => 'Existing thread',
            'show_to_customer' => 1, 'datecreated' => '2026-01-01 00:00:00',
        ]);
        config(['legacy.database.writes_enabled' => true, 'legacy.database.read_only' => false,
            'legacy.projects.discussions_writes_enabled' => true]);
        $this->actingAs($staff, 'staff')->get('/admin/projects/view/'.$project.'/discussions/'.$discussion)
            ->assertOk()->assertDontSee('Add staff reply');
        $this->post('/admin/projects/view/'.$project.'/discussions/'.$discussion.'/comments', [
            'content' => 'No reply', 'notification_ack' => 1,
        ])->assertStatus(409);
        $this->assertDatabaseMissing('projectdiscussioncomments', ['discussion_id' => $discussion], 'legacy');
    }

    public function test_project_files_are_scoped_and_downloaded_only_from_clone_directory(): void
    {
        $member = $this->staff();
        $outsider = $this->staff();
        $project = $this->project('Files project');
        $other = $this->project('Other project');
        DB::connection('legacy')->table('project_members')->insert(['project_id' => $project, 'staff_id' => $member->getKey()]);
        $fileId = DB::connection('legacy')->table('project_files')->insertGetId([
            'project_id' => $project, 'file_name' => 'report.txt', 'original_file_name' => 'report.txt',
            'subject' => 'Project report', 'dateadded' => '2026-01-01 00:00:00', 'staffid' => $member->getKey(),
        ]);
        $unsafeId = DB::connection('legacy')->table('project_files')->insertGetId([
            'project_id' => $project, 'file_name' => '../outside.txt', 'subject' => 'Unsafe file',
            'dateadded' => '2026-01-01 00:00:00', 'staffid' => $member->getKey(),
        ]);
        $externalId = DB::connection('legacy')->table('project_files')->insertGetId([
            'project_id' => $project, 'file_name' => 'report.txt', 'external' => 'dropbox',
            'dateadded' => '2026-01-01 00:00:00', 'staffid' => $member->getKey(),
        ]);
        $linkedId = DB::connection('legacy')->table('project_files')->insertGetId([
            'project_id' => $project, 'file_name' => 'linked.txt',
            'dateadded' => '2026-01-01 00:00:00', 'staffid' => $member->getKey(),
        ]);
        $base = storage_path('framework/testing/mc-project-files-'.bin2hex(random_bytes(8)));
        $directory = $base.'/attachments/projects/'.$project;
        mkdir($directory, 0770, true);
        file_put_contents($directory.'/report.txt', 'Test report');
        file_put_contents($base.'/outside.txt', 'Private outside project');
        symlink($base.'/outside.txt', $directory.'/linked.txt');
        config(['filesystems.disks.local.root' => $base]);
        Storage::forgetDisk('local');

        try {
            $url = '/admin/projects/view/'.$project.'/files';
            $this->actingAs($member, 'staff')->get($url)->assertOk()
                ->assertSee('Project report')->assertSee('Download report.txt')
                ->assertSee('File unavailable in Laravel storage.');
            $this->get($url.'/'.$fileId.'/download')->assertOk()
                ->assertHeader('x-content-type-options', 'nosniff');
            $this->get($url.'/'.$unsafeId.'/download')->assertNotFound();
            $this->get($url.'/'.$externalId.'/download')->assertNotFound();
            $this->get($url.'/'.$linkedId.'/download')->assertNotFound();
            $this->get('/admin/projects/view/'.$other.'/files/'.$fileId.'/download')->assertForbidden();
            $this->actingAs($outsider, 'staff')->get($url)->assertForbidden();
        } finally {
            unlink($directory.'/linked.txt');
            unlink($directory.'/report.txt');
            unlink($base.'/outside.txt');
            rmdir($directory);
            rmdir($base.'/attachments/projects');
            rmdir($base.'/attachments');
            rmdir($base);
        }
    }

    public function test_member_can_upload_and_delete_private_project_file_without_customer_visibility(): void
    {
        $member = $this->staff();
        $outsider = $this->staff();
        $project = $this->project('Upload project');
        DB::connection('legacy')->table('project_members')->insert(['project_id' => $project, 'staff_id' => $member->getKey()]);
        DB::connection('legacy')->table('options')->insert(['name' => 'allowed_files', 'value' => '.txt,.pdf']);
        $root = storage_path('framework/testing/mc-project-write-'.bin2hex(random_bytes(8)));
        File::ensureDirectoryExists($root);
        config(['filesystems.disks.local.root' => $root, 'legacy.database.writes_enabled' => true,
            'legacy.database.read_only' => false, 'legacy.projects.file_writes_enabled' => true]);
        Storage::forgetDisk('local');

        try {
            $url = '/admin/projects/view/'.$project.'/files';
            $this->actingAs($outsider, 'staff')->post($url, [
                'file' => UploadedFile::fake()->createWithContent('blocked.txt', 'No'), 'notification_ack' => '1',
            ])->assertForbidden();
            $this->actingAs($member, 'staff')->get($url)->assertOk()->assertSee('Upload project file');
            $this->post($url, [
                'file' => UploadedFile::fake()->createWithContent('report.txt', 'Project report'), 'notification_ack' => '1',
            ])->assertRedirect();
            $record = DB::connection('legacy')->table('project_files')->first();
            $this->assertSame($project, $record->project_id);
            $this->assertSame($member->getKey(), $record->staffid);
            $this->assertSame(0, $record->visible_to_customer);
            $this->assertSame('Project report', File::get($root.'/attachments/projects/'.$project.'/'.$record->file_name));
            $this->get($url.'/'.$record->id.'/download')->assertOk()->assertDownload('report.txt');
            $this->assertDatabaseHas('project_activity', ['project_id' => $project, 'description_key' => 'project_activity_uploaded_file'], 'legacy');

            $this->delete($url.'/'.$record->id)->assertRedirect();
            $this->assertDatabaseMissing('project_files', ['id' => $record->id], 'legacy');
            $this->assertCount(1, File::allFiles($root.'/attachment-trash/projects/'.$project));
        } finally {
            File::deleteDirectory($root);
        }
    }

    public function test_project_file_write_flag_and_extension_policy_block_upload(): void
    {
        $staff = $this->staff(admin: true);
        $project = $this->project('Protected project');
        DB::connection('legacy')->table('options')->insert(['name' => 'allowed_files', 'value' => '.pdf']);
        config(['legacy.database.writes_enabled' => true, 'legacy.database.read_only' => false]);
        $url = '/admin/projects/view/'.$project.'/files';

        $this->actingAs($staff, 'staff')->post($url, [
            'file' => UploadedFile::fake()->createWithContent('blocked.txt', 'No'), 'notification_ack' => '1',
        ])->assertServiceUnavailable();
        config(['legacy.projects.file_writes_enabled' => true]);
        $this->post($url, [
            'file' => UploadedFile::fake()->createWithContent('blocked.txt', 'No'), 'notification_ack' => '1',
        ])->assertSessionHasErrors('file');
        $this->assertDatabaseCount('project_files', 0, 'legacy');
    }

    public function test_project_file_database_failure_removes_stored_binary(): void
    {
        $staff = $this->staff(admin: true);
        $project = $this->project('Rollback project');
        DB::connection('legacy')->table('options')->insert(['name' => 'allowed_files', 'value' => '.txt']);
        $root = storage_path('framework/testing/mc-project-rollback-'.bin2hex(random_bytes(8)));
        File::ensureDirectoryExists($root);
        config(['filesystems.disks.local.root' => $root, 'legacy.database.writes_enabled' => true,
            'legacy.database.read_only' => false, 'legacy.projects.file_writes_enabled' => true]);
        Storage::forgetDisk('local');
        Schema::connection('legacy')->drop('project_activity');

        try {
            $this->actingAs($staff, 'staff')->post('/admin/projects/view/'.$project.'/files', [
                'file' => UploadedFile::fake()->createWithContent('report.txt', 'Temporary'),
                'notification_ack' => '1',
            ])->assertInternalServerError();
            $this->assertDatabaseCount('project_files', 0, 'legacy');
            $this->assertSame([], Storage::disk('local')->allFiles('attachments/projects/'.$project));
        } finally {
            File::deleteDirectory($root);
        }
    }

    private function staff(bool $admin = false): Staff
    {
        $id = DB::connection('legacy')->table('staff')->insertGetId([
            'firstname' => 'Staff', 'lastname' => 'Member', 'email' => 'staff@example.test',
            'password' => 'unused', 'admin' => $admin,
        ]);

        return Staff::query()->findOrFail($id);
    }

    private function customerContact(int $customerId): Contact
    {
        Schema::connection('legacy')->create('contacts', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('userid');
            $table->string('firstname');
            $table->string('lastname');
            $table->string('email');
            $table->boolean('active')->default(true);
            $table->boolean('is_primary')->default(false);
        });
        Schema::connection('legacy')->create('contact_permissions', function (Blueprint $table): void {
            $table->unsignedInteger('userid');
            $table->unsignedInteger('permission_id');
        });
        $id = DB::connection('legacy')->table('contacts')->insertGetId([
            'userid' => $customerId, 'firstname' => 'Client', 'lastname' => 'Contact',
            'email' => uniqid('project-client', true).'@example.test', 'active' => 1,
        ]);

        return Contact::query()->findOrFail($id);
    }

    private function grantContactProjects(Contact $contact): void
    {
        DB::connection('legacy')->table('contact_permissions')->insert([
            'userid' => $contact->getKey(), 'permission_id' => 6,
        ]);
    }

    private function project(string $name): int
    {
        $customer = DB::connection('legacy')->table('clients')->insertGetId(['company' => 'Customer']);

        return DB::connection('legacy')->table('projects')->insertGetId([
            'name' => $name, 'description' => $name, 'clientid' => $customer,
            'status' => 2, 'start_date' => '2026-01-01', 'project_created' => '2026-01-01',
        ]);
    }
}
