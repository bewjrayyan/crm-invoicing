<?php

namespace Tests\Feature;

use App\Models\Staff;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

final class LeadDirectoryTest extends TestCase
{
    private ?string $attachmentRoot = null;

    protected function tearDown(): void
    {
        if ($this->attachmentRoot !== null) {
            File::deleteDirectory($this->attachmentRoot);
        }

        parent::tearDown();
    }

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.connections.legacy' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => 'tbl']]);
        config([
            'legacy.leads.notes_writes_enabled' => false,
            'legacy.leads.reminder_writes_enabled' => false,
            'legacy.leads.attachment_writes_enabled' => false,
            'legacy.leads.conversion_writes_enabled' => false,
        ]);
        $this->attachmentRoot = storage_path('framework/testing/lead-'.uniqid());
        config(['filesystems.disks.local.root' => $this->attachmentRoot]);
        Storage::forgetDisk('local');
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
            $table->string('value');
        });
        Schema::connection('legacy')->create('leads', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('hash')->nullable();
            $table->string('name');
            $table->string('title')->nullable();
            $table->string('company')->nullable();
            $table->string('email')->nullable();
            $table->string('website')->nullable();
            $table->string('phonenumber')->nullable();
            $table->text('description')->nullable();
            $table->string('address')->nullable();
            $table->string('city')->nullable();
            $table->string('state')->nullable();
            $table->string('zip')->nullable();
            $table->unsignedInteger('country')->default(0);
            $table->unsignedInteger('status');
            $table->unsignedInteger('source');
            $table->unsignedInteger('assigned')->default(0);
            $table->date('dateassigned')->nullable();
            $table->dateTime('last_status_change')->nullable();
            $table->boolean('lost')->default(false);
            $table->boolean('junk')->default(false);
            $table->unsignedInteger('addedfrom');
            $table->boolean('is_public')->default(false);
            $table->dateTime('dateadded');
            $table->dateTime('lastcontact')->nullable();
            $table->decimal('lead_value', 15, 2)->nullable();
            $table->string('default_language')->nullable();
            $table->dateTime('date_converted')->nullable();
            $table->unsignedInteger('client_id')->default(0);
        });
        Schema::connection('legacy')->create('leads_status', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('name');
            $table->unsignedInteger('statusorder')->default(1);
            $table->boolean('isdefault')->default(false);
        });
        Schema::connection('legacy')->create('leads_sources', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('name');
        });
        Schema::connection('legacy')->create('countries', function (Blueprint $table): void {
            $table->increments('country_id');
            $table->string('short_name');
        });
        Schema::connection('legacy')->create('customfields', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('fieldto');
            $table->string('name')->default('');
            $table->string('slug')->default('');
            $table->string('type')->default('input');
            $table->text('options')->nullable();
            $table->text('default_value')->nullable();
            $table->boolean('only_admin')->default(false);
            $table->integer('field_order')->default(0);
            $table->boolean('active')->default(true);
            $table->boolean('required')->default(false);
            $table->boolean('display_inline')->default(false);
            $table->boolean('show_on_table')->default(false);
            $table->boolean('show_on_pdf')->default(false);
            $table->boolean('show_on_ticket_form')->default(false);
            $table->boolean('show_on_client_portal')->default(false);
            $table->boolean('disalow_client_to_edit')->default(false);
            $table->unsignedInteger('bs_column')->default(12);
        });
        Schema::connection('legacy')->create('customfieldsvalues', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('relid');
            $table->unsignedInteger('fieldid');
            $table->string('fieldto');
            $table->text('value');
        });
        Schema::connection('legacy')->create('tags', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('name', 100);
        });
        Schema::connection('legacy')->create('taggables', function (Blueprint $table): void {
            $table->unsignedInteger('rel_id');
            $table->string('rel_type');
            $table->unsignedInteger('tag_id');
            $table->unsignedInteger('tag_order')->default(0);
        });
        Schema::connection('legacy')->create('notes', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('rel_id');
            $table->string('rel_type');
            $table->text('description');
            $table->dateTime('date_contacted')->nullable();
            $table->unsignedInteger('addedfrom');
            $table->dateTime('dateadded');
        });
        Schema::connection('legacy')->create('files', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('rel_id');
            $table->string('rel_type');
            $table->string('file_name');
            $table->string('filetype')->nullable();
            $table->boolean('visible_to_customer')->default(false);
            $table->string('attachment_key')->nullable();
            $table->string('external')->nullable();
            $table->unsignedInteger('staffid')->default(0);
            $table->unsignedInteger('contact_id')->default(0);
            $table->unsignedInteger('task_comment_id')->default(0);
            $table->dateTime('dateadded');
        });
        Schema::connection('legacy')->create('notifications', function (Blueprint $table): void {
            $table->increments('id');
            $table->dateTime('date');
            $table->string('description');
            $table->unsignedInteger('fromuserid');
            $table->unsignedInteger('fromclientid')->default(0);
            $table->string('from_fullname');
            $table->unsignedInteger('touserid');
            $table->string('link')->nullable();
            $table->text('additional_data')->nullable();
        });
        Schema::connection('legacy')->create('reminders', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('rel_id');
            $table->string('rel_type');
            $table->text('description')->nullable();
            $table->dateTime('date');
            $table->unsignedInteger('staff');
            $table->boolean('isnotified')->default(false);
            $table->boolean('notify_by_email')->default(false);
            $table->unsignedInteger('creator')->default(0);
        });
        Schema::connection('legacy')->create('activity_log', function (Blueprint $table): void {
            $table->increments('id');
            $table->text('description');
            $table->dateTime('date');
            $table->string('staffid')->nullable();
        });
        Schema::connection('legacy')->create('clients', function (Blueprint $table): void {
            $table->increments('userid');
            $table->string('company');
            $table->string('vat')->nullable();
            $table->string('phonenumber')->nullable();
            $table->string('website')->nullable();
            $table->string('address')->nullable();
            $table->string('city')->nullable();
            $table->string('state')->nullable();
            $table->string('zip')->nullable();
            $table->unsignedInteger('country')->default(0);
            $table->string('billing_street')->nullable();
            $table->string('billing_city')->nullable();
            $table->string('billing_state')->nullable();
            $table->string('billing_zip')->nullable();
            $table->unsignedInteger('billing_country')->default(0);
            $table->string('default_language')->nullable();
            $table->unsignedInteger('leadid')->nullable();
            $table->dateTime('datecreated');
            $table->unsignedInteger('addedfrom');
        });
        Schema::connection('legacy')->create('contacts', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('userid');
            $table->boolean('is_primary')->default(false);
            $table->string('firstname');
            $table->string('lastname');
            $table->string('email');
            $table->string('phonenumber')->default('');
            $table->string('title')->default('');
            $table->string('password');
            $table->dateTime('datecreated');
            $table->dateTime('email_verified_at')->nullable();
            $table->dateTime('last_password_change')->nullable();
            $table->boolean('active')->default(true);
            foreach (['invoice_emails', 'credit_note_emails', 'estimate_emails', 'contract_emails', 'ticket_emails', 'project_emails', 'task_emails'] as $flag) {
                $table->boolean($flag)->default(false);
            }
        });
        Schema::connection('legacy')->create('contact_permissions', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('userid');
            $table->unsignedInteger('permission_id');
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
        Schema::connection('legacy')->create('consents', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('lead_id')->default(0);
            $table->unsignedInteger('contact_id')->default(0);
            $table->string('action');
            $table->dateTime('date');
            $table->string('ip');
            $table->unsignedInteger('purpose_id');
        });
        Schema::connection('legacy')->create('customer_admins', function (Blueprint $table): void {
            $table->unsignedInteger('customer_id');
            $table->unsignedInteger('staff_id');
            $table->dateTime('date_assigned')->nullable();
        });
        Schema::connection('legacy')->create('lead_activity_log', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('leadid');
            $table->text('description');
            $table->text('additional_data')->nullable();
            $table->dateTime('date');
            $table->unsignedInteger('staffid');
            $table->string('full_name')->nullable();
            $table->boolean('custom_activity')->default(false);
        });
        DB::connection('legacy')->table('leads_status')->insert(['id' => 1, 'name' => 'New', 'statusorder' => 1, 'isdefault' => 1]);
        DB::connection('legacy')->table('leads_sources')->insert(['id' => 1, 'name' => 'Website']);
    }

    public function test_staff_sees_only_assigned_created_or_public_leads(): void
    {
        $staff = $this->staff();
        $own = $this->lead('Assigned', assigned: $staff->getKey());
        $this->lead('Private');
        $this->lead('Public', public: true);

        $this->actingAs($staff, 'staff')->get('/admin/leads')
            ->assertOk()->assertSee('Assigned')->assertSee('Public')->assertDontSee('Private');
        $this->get('/admin/leads/index/2')->assertForbidden();
        $this->get('/admin/leads/index/'.$own)->assertOk()->assertSee('Assigned');
    }

    public function test_admin_can_filter_and_view_escaped_lead_content(): void
    {
        $admin = $this->staff(admin: true);
        $leadId = $this->lead('<script>Demo</script>');
        DB::connection('legacy')->table('notes')->insert([
            'rel_id' => $leadId, 'rel_type' => 'lead', 'description' => '<script>alert(1)</script>Note',
            'addedfrom' => $admin->getKey(), 'dateadded' => '2026-09-27 12:00:00',
        ]);
        DB::connection('legacy')->table('lead_activity_log')->insert([
            'leadid' => $leadId, 'description' => '<img src=x onerror=alert(1)>Changed',
            'date' => '2026-09-27 12:00:00', 'staffid' => $admin->getKey(),
        ]);

        $this->actingAs($admin, 'staff')->get('/admin/leads?status=1&q=Demo')
            ->assertOk()->assertSee('Demo')->assertDontSee('<script>Demo</script>', false);
        $this->get('/admin/leads/index/'.$leadId)->assertOk()
            ->assertSee('Note')->assertDontSee('<script>', false)
            ->assertDontSee('<img src=x', false);
    }

    public function test_non_staff_member_cannot_access_leads(): void
    {
        $staff = $this->staff();
        DB::connection('legacy')->table('staff')->where('staffid', $staff->getKey())->update(['is_not_staff' => 1]);
        $staff->refresh();
        $this->lead('Public', public: true);

        $this->actingAs($staff, 'staff')->get('/admin/leads')->assertForbidden();
    }

    public function test_creator_and_staff_with_view_permission_can_open_leads(): void
    {
        $creator = $this->staff();
        $leadId = $this->lead('Created');
        DB::connection('legacy')->table('leads')->where('id', $leadId)->update(['addedfrom' => $creator->getKey()]);
        $this->actingAs($creator, 'staff')->get('/admin/leads/index/'.$leadId)->assertOk();

        $viewer = $this->staff();
        DB::connection('legacy')->table('staff_permissions')->insert([
            'staff_id' => $viewer->getKey(), 'feature' => 'leads', 'capability' => 'view',
        ]);
        $this->actingAs($viewer, 'staff')->get('/admin/leads/index/'.$leadId)->assertOk();
    }

    public function test_filters_are_validated_before_querying(): void
    {
        $staff = $this->staff(admin: true);

        $this->actingAs($staff, 'staff')->get('/admin/leads?status=not-a-number')->assertSessionHasErrors('status');
    }

    public function test_lead_note_writes_are_disabled_by_default(): void
    {
        $staff = $this->staff(admin: true);
        $lead = $this->lead('No writes');

        $this->actingAs($staff, 'staff')->post('/admin/leads/index/'.$lead.'/notes', [
            'description' => 'Blocked',
        ])->assertServiceUnavailable();
        $this->assertDatabaseCount('notes', 0, 'legacy');
    }

    public function test_contacted_note_updates_lead_and_activity_atomically(): void
    {
        config([
            'legacy.leads.notes_writes_enabled' => true,
            'legacy.database.writes_enabled' => true,
            'legacy.database.read_only' => false,
        ]);
        $staff = $this->staff();
        $lead = $this->lead('Assigned', assigned: $staff->getKey());
        $contactedAt = now()->subDay()->format('Y-m-d\TH:i');

        $this->actingAs($staff, 'staff')->post('/admin/leads/index/'.$lead.'/notes', [
            'description' => "Called\nCustomer", 'contacted_at' => $contactedAt,
        ])->assertRedirectContains('#lead-notes');
        $this->assertDatabaseHas('notes', [
            'rel_type' => 'lead', 'rel_id' => $lead, 'addedfrom' => $staff->getKey(),
            'description' => 'Called<br />'."\n".'Customer',
            'date_contacted' => str_replace('T', ' ', $contactedAt).':00',
        ], 'legacy');
        $this->assertDatabaseHas('leads', [
            'id' => $lead, 'lastcontact' => str_replace('T', ' ', $contactedAt).':00',
        ], 'legacy');
        $this->assertDatabaseHas('lead_activity_log', [
            'leadid' => $lead, 'description' => 'not_lead_activity_contacted', 'staffid' => $staff->getKey(),
        ], 'legacy');
    }

    public function test_lead_note_author_and_visibility_are_rechecked_for_edits(): void
    {
        config([
            'legacy.leads.notes_writes_enabled' => true,
            'legacy.database.writes_enabled' => true,
            'legacy.database.read_only' => false,
        ]);
        $owner = $this->staff();
        $other = $this->staff();
        $lead = $this->lead('Assigned', assigned: $owner->getKey());
        $note = DB::connection('legacy')->table('notes')->insertGetId([
            'rel_type' => 'lead', 'rel_id' => $lead, 'description' => 'Original',
            'addedfrom' => $other->getKey(), 'dateadded' => now()->toDateTimeString(),
        ]);

        $this->actingAs($other, 'staff')->put('/admin/leads/index/'.$lead.'/notes/'.$note, [
            'description' => 'No access',
        ])->assertForbidden();
        $this->actingAs($owner, 'staff')->put('/admin/leads/index/'.$lead.'/notes/'.$note, [
            'description' => 'Not my note',
        ])->assertNotFound();
        $this->delete('/admin/leads/index/'.$lead.'/notes/'.$note)->assertNotFound();
        $this->assertDatabaseHas('notes', ['id' => $note, 'description' => 'Original'], 'legacy');

        $admin = $this->staff(admin: true);
        $this->actingAs($admin, 'staff')->delete('/admin/leads/index/'.$lead.'/notes/'.$note)
            ->assertRedirectContains('#lead-notes');
        $this->assertDatabaseMissing('notes', ['id' => $note], 'legacy');
    }

    public function test_future_contacted_time_is_rejected_without_writing(): void
    {
        config([
            'legacy.leads.notes_writes_enabled' => true,
            'legacy.database.writes_enabled' => true,
            'legacy.database.read_only' => false,
        ]);
        $staff = $this->staff(admin: true);
        $lead = $this->lead('Future');

        $this->actingAs($staff, 'staff')->post('/admin/leads/index/'.$lead.'/notes', [
            'description' => 'Call', 'contacted_at' => now()->addDay()->format('Y-m-d\TH:i'),
        ])->assertSessionHasErrors('contacted_at');
        $this->assertDatabaseCount('notes', 0, 'legacy');
        $this->assertDatabaseCount('lead_activity_log', 0, 'legacy');
    }

    public function test_lead_note_uses_legacy_timezone_for_display_and_storage(): void
    {
        config([
            'legacy.leads.notes_writes_enabled' => true,
            'legacy.database.writes_enabled' => true,
            'legacy.database.read_only' => false,
        ]);
        DB::connection('legacy')->table('options')->insert([
            'name' => 'default_timezone', 'value' => 'Asia/Kuala_Lumpur',
        ]);
        $staff = $this->staff(admin: true);
        $lead = $this->lead('Timezone');
        Carbon::setTestNow(Carbon::parse('2026-09-27 04:00:00', 'UTC'));

        try {
            $this->actingAs($staff, 'staff')->get('/admin/leads/index/'.$lead)
                ->assertOk()->assertSee('max="2026-09-27T12:00"', false);
            $this->post('/admin/leads/index/'.$lead.'/notes', [
                'description' => 'Called', 'contacted_at' => '2026-09-27T11:50',
            ])->assertRedirectContains('#lead-notes');
            $this->assertDatabaseHas('notes', [
                'rel_id' => $lead, 'dateadded' => '2026-09-27 12:00:00',
                'date_contacted' => '2026-09-27 11:50:00',
            ], 'legacy');
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_lead_attachments_and_reminders_are_scoped_to_visible_lead(): void
    {
        $staff = $this->staff();
        $visible = $this->lead('Visible', assigned: $staff->getKey());
        $private = $this->lead('Private');
        File::ensureDirectoryExists($this->attachmentRoot.'/attachments/leads/'.$visible);
        File::put($this->attachmentRoot.'/attachments/leads/'.$visible.'/quote.pdf', 'lead document');
        $file = DB::connection('legacy')->table('files')->insertGetId([
            'rel_id' => $visible, 'rel_type' => 'lead', 'file_name' => 'quote.pdf',
            'dateadded' => '2026-09-27 12:00:00',
        ]);
        DB::connection('legacy')->table('reminders')->insert([
            ['rel_id' => $visible, 'rel_type' => 'lead', 'description' => '<b>Call customer</b>',
                'date' => '2026-09-28 12:00:00', 'staff' => $staff->getKey()],
            ['rel_id' => $private, 'rel_type' => 'lead', 'description' => 'Private reminder',
                'date' => '2026-09-28 12:00:00', 'staff' => $staff->getKey()],
        ]);

        $this->actingAs($staff, 'staff')->get('/admin/leads/index/'.$visible)->assertOk()
            ->assertSee('quote.pdf')->assertSee('Call customer')->assertDontSee('Private reminder')
            ->assertDontSee('<b>Call customer</b>', false);
        $this->get('/admin/leads/index/'.$visible.'/attachments/'.$file.'/download')->assertOk()
            ->assertHeader('x-content-type-options', 'nosniff');
        $this->get('/admin/leads/index/'.$private.'/attachments/'.$file.'/download')->assertForbidden();
        $this->get('/admin/leads/index/'.$visible.'/attachments/999/download')->assertNotFound();
    }

    public function test_lead_attachment_rejects_external_and_unsafe_file_paths(): void
    {
        $staff = $this->staff(admin: true);
        $lead = $this->lead('Files');
        File::ensureDirectoryExists($this->attachmentRoot.'/attachments/leads/'.$lead);
        File::put($this->attachmentRoot.'/attachments/leads/'.$lead.'/safe.pdf', 'safe');
        File::put($this->attachmentRoot.'/outside.pdf', 'outside');
        symlink($this->attachmentRoot.'/outside.pdf', $this->attachmentRoot.'/attachments/leads/'.$lead.'/linked.pdf');
        $ids = [];
        foreach (['../outside.pdf', 'linked.pdf', 'external.pdf'] as $name) {
            $ids[] = DB::connection('legacy')->table('files')->insertGetId([
                'rel_id' => $lead, 'rel_type' => 'lead', 'file_name' => $name,
                'external' => $name === 'external.pdf' ? 'dropbox' : null,
                'dateadded' => '2026-09-27 12:00:00',
            ]);
        }
        $wrongType = DB::connection('legacy')->table('files')->insertGetId([
            'rel_id' => $lead, 'rel_type' => 'contract', 'file_name' => 'safe.pdf',
            'dateadded' => '2026-09-27 12:00:00',
        ]);

        $this->actingAs($staff, 'staff');
        foreach (array_merge($ids, [$wrongType]) as $id) {
            $this->get('/admin/leads/index/'.$lead.'/attachments/'.$id.'/download')->assertNotFound();
        }
        config([
            'legacy.leads.attachment_writes_enabled' => true,
            'legacy.database.writes_enabled' => true,
            'legacy.database.read_only' => false,
        ]);
        foreach (array_merge($ids, [$wrongType]) as $id) {
            $this->delete('/admin/leads/index/'.$lead.'/attachments/'.$id)->assertNotFound();
        }
        $this->get('/admin/leads/index/'.$lead)->assertOk()->assertSee('File unavailable in Laravel storage');
    }

    public function test_lead_attachment_writes_are_disabled_by_default(): void
    {
        $staff = $this->staff(admin: true);
        $lead = $this->lead('Attachment');

        $this->actingAs($staff, 'staff')->post('/admin/leads/index/'.$lead.'/attachments', [
            'file' => UploadedFile::fake()->create('notes.txt', 1, 'text/plain'),
        ])->assertServiceUnavailable();
        $this->delete('/admin/leads/index/'.$lead.'/attachments/1')->assertServiceUnavailable();
        $this->assertDatabaseCount('files', 0, 'legacy');
    }

    public function test_authorized_lead_upload_preserves_metadata_and_notifies_other_staff(): void
    {
        config([
            'legacy.leads.attachment_writes_enabled' => true,
            'legacy.database.writes_enabled' => true,
            'legacy.database.read_only' => false,
        ]);
        $uploader = $this->staff(admin: true);
        $creator = $this->staff();
        $assignee = $this->staff();
        $lead = $this->lead('Attachment', assigned: $assignee->getKey());
        DB::connection('legacy')->table('leads')->where('id', $lead)->update(['addedfrom' => $creator->getKey()]);
        DB::connection('legacy')->table('options')->insert(['name' => 'allowed_files', 'value' => '.txt,.pdf']);

        $this->actingAs($uploader, 'staff')->post('/admin/leads/index/'.$lead.'/attachments', [
            'file' => UploadedFile::fake()->createWithContent('notes.txt', 'Customer notes'),
        ])->assertRedirectContains('#lead-attachments');
        $attachment = DB::connection('legacy')->table('files')->first();
        $this->assertSame('lead', $attachment->rel_type);
        $this->assertSame($lead, $attachment->rel_id);
        $this->assertSame($uploader->getKey(), $attachment->staffid);
        $this->assertSame(32, strlen($attachment->attachment_key));
        $this->assertStringEndsWith('-notes.txt', $attachment->file_name);
        $this->assertSame('Customer notes', File::get($this->attachmentRoot.'/attachments/leads/'.$lead.'/'.$attachment->file_name));
        $this->assertDatabaseHas('lead_activity_log', [
            'leadid' => $lead, 'description' => 'not_lead_activity_added_attachment',
        ], 'legacy');
        $this->assertDatabaseCount('notifications', 2, 'legacy');
        $this->get('/admin/leads/index/'.$lead.'/attachments/'.$attachment->id.'/download')->assertOk();
    }

    public function test_lead_upload_rejects_disallowed_types_and_inaccessible_leads(): void
    {
        config([
            'legacy.leads.attachment_writes_enabled' => true,
            'legacy.database.writes_enabled' => true,
            'legacy.database.read_only' => false,
        ]);
        $staff = $this->staff();
        $lead = $this->lead('Assigned', assigned: $staff->getKey());
        $private = $this->lead('Private');
        DB::connection('legacy')->table('options')->insert(['name' => 'allowed_files', 'value' => '.pdf']);

        $this->actingAs($staff, 'staff')->post('/admin/leads/index/'.$private.'/attachments', [
            'file' => UploadedFile::fake()->createWithContent('notes.txt', 'Private'),
        ])->assertForbidden();
        $this->post('/admin/leads/index/'.$lead.'/attachments', [
            'file' => UploadedFile::fake()->createWithContent('notes.txt', 'Disallowed'),
        ])->assertSessionHasErrors('file');
        $this->post('/admin/leads/index/'.$lead.'/attachments', [
            'file' => UploadedFile::fake()->createWithContent('shell.php', '<?php echo 1;'),
        ])->assertSessionHasErrors('file');
        $this->assertDatabaseCount('files', 0, 'legacy');
    }

    public function test_attachment_deletion_requires_ownership_and_keeps_recoverable_copy(): void
    {
        config([
            'legacy.leads.attachment_writes_enabled' => true,
            'legacy.database.writes_enabled' => true,
            'legacy.database.read_only' => false,
        ]);
        $owner = $this->staff();
        $other = $this->staff();
        $lead = $this->lead('Assigned', assigned: $owner->getKey(), public: true);
        File::ensureDirectoryExists($this->attachmentRoot.'/attachments/leads/'.$lead);
        File::put($this->attachmentRoot.'/attachments/leads/'.$lead.'/notes.txt', 'Recover me');
        $file = DB::connection('legacy')->table('files')->insertGetId([
            'rel_id' => $lead, 'rel_type' => 'lead', 'file_name' => 'notes.txt',
            'staffid' => $owner->getKey(), 'dateadded' => now()->toDateTimeString(),
        ]);

        $this->actingAs($other, 'staff')->delete('/admin/leads/index/'.$lead.'/attachments/'.$file)->assertNotFound();
        $this->actingAs($owner, 'staff')->delete('/admin/leads/index/'.$lead.'/attachments/'.$file)
            ->assertRedirectContains('#lead-attachments');
        $this->assertDatabaseMissing('files', ['id' => $file], 'legacy');
        $this->assertFileDoesNotExist($this->attachmentRoot.'/attachments/leads/'.$lead.'/notes.txt');
        $trashed = File::allFiles($this->attachmentRoot.'/attachment-trash/leads/'.$lead);
        $this->assertCount(1, $trashed);
        $this->assertSame('Recover me', File::get($trashed[0]->getPathname()));
        $this->assertDatabaseHas('activity_log', [
            'description' => 'Lead Attachment Deleted [ID: '.$lead.']',
        ], 'legacy');
    }

    public function test_failed_attachment_metadata_transaction_removes_new_file(): void
    {
        config([
            'legacy.leads.attachment_writes_enabled' => true,
            'legacy.database.writes_enabled' => true,
            'legacy.database.read_only' => false,
        ]);
        $staff = $this->staff(admin: true);
        $lead = $this->lead('Rollback');
        DB::connection('legacy')->table('options')->insert(['name' => 'allowed_files', 'value' => '.txt']);
        Schema::connection('legacy')->drop('lead_activity_log');

        $this->actingAs($staff, 'staff')->post('/admin/leads/index/'.$lead.'/attachments', [
            'file' => UploadedFile::fake()->createWithContent('notes.txt', 'Temporary'),
        ])->assertInternalServerError();
        $this->assertDatabaseCount('files', 0, 'legacy');
        $this->assertCount(0, File::allFiles($this->attachmentRoot.'/attachments/leads/'.$lead));
    }

    public function test_failed_attachment_delete_restores_file_and_metadata(): void
    {
        config([
            'legacy.leads.attachment_writes_enabled' => true,
            'legacy.database.writes_enabled' => true,
            'legacy.database.read_only' => false,
        ]);
        $staff = $this->staff(admin: true);
        $lead = $this->lead('Delete rollback');
        File::ensureDirectoryExists($this->attachmentRoot.'/attachments/leads/'.$lead);
        File::put($this->attachmentRoot.'/attachments/leads/'.$lead.'/notes.txt', 'Keep me');
        $file = DB::connection('legacy')->table('files')->insertGetId([
            'rel_id' => $lead, 'rel_type' => 'lead', 'file_name' => 'notes.txt',
            'staffid' => $staff->getKey(), 'dateadded' => now()->toDateTimeString(),
        ]);
        Schema::connection('legacy')->drop('activity_log');

        $this->actingAs($staff, 'staff')->delete('/admin/leads/index/'.$lead.'/attachments/'.$file)
            ->assertInternalServerError();
        $this->assertDatabaseHas('files', ['id' => $file], 'legacy');
        $this->assertSame('Keep me', File::get($this->attachmentRoot.'/attachments/leads/'.$lead.'/notes.txt'));
        $this->assertCount(0, File::allFiles($this->attachmentRoot.'/attachment-trash/leads/'.$lead));
    }

    public function test_lead_reminder_writes_are_disabled_by_default(): void
    {
        $staff = $this->staff(admin: true);
        $lead = $this->lead('Reminder');

        $this->actingAs($staff, 'staff')->post('/admin/leads/index/'.$lead.'/reminders', [
            'date' => now()->addDay()->format('Y-m-d\TH:i'),
            'staff' => $staff->getKey(),
            'description' => 'Call',
        ])->assertServiceUnavailable();
        $this->assertDatabaseCount('reminders', 0, 'legacy');
    }

    public function test_authorized_staff_can_create_edit_and_delete_a_lead_reminder(): void
    {
        config([
            'legacy.leads.reminder_writes_enabled' => true,
            'legacy.database.writes_enabled' => true,
            'legacy.database.read_only' => false,
        ]);
        $creator = $this->staff();
        $assignee = $this->staff();
        $lead = $this->lead('Assigned', assigned: $creator->getKey());
        $date = now()->addDay()->format('Y-m-d\TH:i');

        $this->actingAs($creator, 'staff')->post('/admin/leads/index/'.$lead.'/reminders', [
            'date' => $date, 'staff' => $assignee->getKey(),
            'description' => "Call\nCustomer", 'notify_by_email' => 1,
        ])->assertRedirectContains('#lead-reminders');
        $reminder = DB::connection('legacy')->table('reminders')->first();
        $this->assertDatabaseHas('reminders', [
            'id' => $reminder->id, 'rel_type' => 'lead', 'rel_id' => $lead,
            'creator' => $creator->getKey(), 'staff' => $assignee->getKey(),
            'description' => 'Call<br />'."\n".'Customer', 'notify_by_email' => 1,
            'date' => str_replace('T', ' ', $date).':00', 'isnotified' => 0,
        ], 'legacy');
        $this->assertDatabaseHas('lead_activity_log', [
            'leadid' => $lead, 'description' => 'not_activity_new_reminder_created',
        ], 'legacy');
        $this->get('/admin/leads/index/'.$lead)->assertOk()->assertSee('Edit reminder');

        $newDate = now()->addDays(2)->format('Y-m-d\TH:i');
        $this->put('/admin/leads/index/'.$lead.'/reminders/'.$reminder->id, [
            'date' => $newDate, 'staff' => $creator->getKey(), 'description' => 'Follow up',
        ])->assertRedirectContains('#lead-reminders');
        $this->assertDatabaseHas('reminders', [
            'id' => $reminder->id, 'description' => 'Follow up', 'staff' => $creator->getKey(),
            'notify_by_email' => 0,
        ], 'legacy');
        $this->delete('/admin/leads/index/'.$lead.'/reminders/'.$reminder->id)
            ->assertRedirectContains('#lead-reminders');
        $this->assertDatabaseMissing('reminders', ['id' => $reminder->id], 'legacy');
        $this->assertDatabaseCount('activity_log', 2, 'legacy');
    }

    public function test_reminder_authorization_and_notified_state_are_enforced_on_every_write(): void
    {
        config([
            'legacy.leads.reminder_writes_enabled' => true,
            'legacy.database.writes_enabled' => true,
            'legacy.database.read_only' => false,
        ]);
        $owner = $this->staff();
        $other = $this->staff();
        $lead = $this->lead('Assigned', assigned: $owner->getKey());
        $private = $this->lead('Private');
        $reminder = DB::connection('legacy')->table('reminders')->insertGetId([
            'rel_id' => $lead, 'rel_type' => 'lead', 'description' => 'Original',
            'date' => now()->addDay()->toDateTimeString(), 'staff' => $owner->getKey(),
            'creator' => $other->getKey(), 'isnotified' => 0,
        ]);
        $payload = [
            'date' => now()->addDays(2)->format('Y-m-d\TH:i'),
            'staff' => $owner->getKey(), 'description' => 'Changed',
        ];

        $this->actingAs($other, 'staff')->put('/admin/leads/index/'.$lead.'/reminders/'.$reminder, $payload)
            ->assertForbidden();
        $this->actingAs($owner, 'staff')->put('/admin/leads/index/'.$lead.'/reminders/'.$reminder, $payload)
            ->assertNotFound();
        $this->delete('/admin/leads/index/'.$lead.'/reminders/'.$reminder)->assertNotFound();
        $this->put('/admin/leads/index/'.$private.'/reminders/'.$reminder, $payload)->assertForbidden();
        $this->assertDatabaseHas('reminders', ['id' => $reminder, 'description' => 'Original'], 'legacy');

        $admin = $this->staff(admin: true);
        DB::connection('legacy')->table('reminders')->where('id', $reminder)->update(['isnotified' => 1]);
        $this->actingAs($admin, 'staff')->put('/admin/leads/index/'.$lead.'/reminders/'.$reminder, $payload)
            ->assertNotFound();
        $this->delete('/admin/leads/index/'.$lead.'/reminders/'.$reminder)
            ->assertRedirectContains('#lead-reminders');
    }

    public function test_reminder_requires_future_legacy_local_time_and_active_assignee(): void
    {
        config([
            'legacy.leads.reminder_writes_enabled' => true,
            'legacy.database.writes_enabled' => true,
            'legacy.database.read_only' => false,
        ]);
        DB::connection('legacy')->table('options')->insert([
            'name' => 'default_timezone', 'value' => 'Asia/Kuala_Lumpur',
        ]);
        $staff = $this->staff(admin: true);
        $inactive = $this->staff();
        DB::connection('legacy')->table('staff')->where('staffid', $inactive->getKey())->update(['active' => 0]);
        $lead = $this->lead('Timezone');
        Carbon::setTestNow(Carbon::parse('2026-09-27 04:00:00', 'UTC'));

        try {
            $this->actingAs($staff, 'staff')->post('/admin/leads/index/'.$lead.'/reminders', [
                'date' => '2026-09-27T11:50', 'staff' => $staff->getKey(), 'description' => 'Past',
            ])->assertSessionHasErrors('date');
            $this->post('/admin/leads/index/'.$lead.'/reminders', [
                'date' => '2026-09-27T12:30', 'staff' => $inactive->getKey(), 'description' => 'Inactive',
            ])->assertSessionHasErrors('staff');
            $this->assertDatabaseCount('reminders', 0, 'legacy');
            $this->post('/admin/leads/index/'.$lead.'/reminders', [
                'date' => '2026-09-27T12:30', 'staff' => $staff->getKey(), 'description' => 'Call',
            ])->assertRedirectContains('#lead-reminders');
            $this->assertDatabaseHas('reminders', [
                'rel_id' => $lead, 'date' => '2026-09-27 12:30:00',
            ], 'legacy');
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_lead_record_writes_are_disabled_by_default(): void
    {
        $staff = $this->staff(admin: true);
        $this->actingAs($staff, 'staff')->post('/admin/leads', [
            'name' => 'Blocked', 'status' => 1, 'source' => 1,
        ])->assertServiceUnavailable();
        $this->assertDatabaseCount('leads', 0, 'legacy');
    }

    public function test_staff_can_create_and_update_core_lead_fields_with_activity_logs(): void
    {
        config(['legacy.leads.record_writes_enabled' => true, 'legacy.database.writes_enabled' => true, 'legacy.database.read_only' => false]);
        $staff = $this->staff();
        DB::connection('legacy')->table('leads_status')->insert(['id' => 2, 'name' => 'Qualified']);
        $this->actingAs($staff, 'staff')->get('/admin/leads/create')->assertOk()->assertSee('Add lead');

        $this->post('/admin/leads', [
            'name' => 'New lead', 'email' => 'lead@example.test', 'status' => 1, 'source' => 1,
            'description' => '<script>alert(1)</script>', 'is_public' => 1,
        ])->assertRedirect();
        $lead = DB::connection('legacy')->table('leads')->where('email', 'lead@example.test')->first();
        $this->assertNotNull($lead);
        $this->assertSame($staff->getKey(), (int) $lead->addedfrom);
        $this->assertSame(32, strlen($lead->hash));
        $this->assertStringNotContainsString('<script>', $lead->description);
        $this->assertDatabaseHas('lead_activity_log', [
            'leadid' => $lead->id, 'description' => 'not_lead_activity_created',
        ], 'legacy');

        $this->put('/admin/leads/index/'.$lead->id, [
            'name' => 'Qualified lead', 'email' => 'lead@example.test', 'status' => 2, 'source' => 1,
        ])->assertRedirect('/admin/leads/index/'.$lead->id);
        $this->assertDatabaseHas('leads', ['id' => $lead->id, 'name' => 'Qualified lead', 'status' => 2], 'legacy');
        $this->assertNotNull(DB::connection('legacy')->table('leads')->where('id', $lead->id)->value('last_status_change'));
        $this->assertDatabaseHas('lead_activity_log', [
            'leadid' => $lead->id, 'description' => 'not_lead_activity_status_updated',
        ], 'legacy');
        $this->assertDatabaseHas('activity_log', ['description' => 'Lead Updated [ID: '.$lead->id.']'], 'legacy');
    }

    public function test_lead_creation_validates_custom_fields_and_assignment_acknowledgement(): void
    {
        config(['legacy.leads.record_writes_enabled' => true, 'legacy.database.writes_enabled' => true, 'legacy.database.read_only' => false]);
        $staff = $this->staff(admin: true);
        $assignee = $this->staff();
        $this->actingAs($staff, 'staff')->post('/admin/leads', [
            'name' => 'Assigned', 'status' => 1, 'source' => 1, 'assigned' => $assignee->getKey(),
        ])->assertSessionHasErrors('notification_gap_acknowledged');
        $this->assertDatabaseCount('leads', 0, 'legacy');

        $this->post('/admin/leads', [
            'name' => 'Assigned', 'status' => 1, 'source' => 999,
        ])->assertSessionHasErrors('source');
        $this->assertDatabaseCount('leads', 0, 'legacy');

        $this->post('/admin/leads', [
            'name' => 'Assigned', 'status' => 1, 'source' => 1,
            'assigned' => $assignee->getKey(), 'notification_gap_acknowledged' => 1,
        ])->assertRedirect();
        $this->assertDatabaseHas('leads', ['name' => 'Assigned', 'assigned' => $assignee->getKey()], 'legacy');
        $this->assertDatabaseHas('lead_activity_log', [
            'description' => 'not_lead_activity_assigned_to',
        ], 'legacy');
        $this->assertDatabaseCount('notifications', 0, 'legacy');

        $fieldId = DB::connection('legacy')->table('customfields')->insertGetId([
            'fieldto' => 'leads', 'name' => 'Segment', 'type' => 'select',
            'options' => 'Retail, Corporate', 'active' => 1, 'required' => 1,
        ]);
        $this->post('/admin/leads', [
            'name' => 'Needs segment', 'status' => 1, 'source' => 1,
        ])->assertSessionHasErrors('custom_fields.leads.'.$fieldId);
        $this->assertDatabaseCount('leads', 1, 'legacy');

        $this->post('/admin/leads', [
            'name' => 'Needs segment', 'status' => 1, 'source' => 1,
            'custom_fields' => ['leads' => [$fieldId => 'Invented']],
        ])->assertSessionHasErrors('custom_fields.leads.'.$fieldId);
        $this->assertDatabaseCount('leads', 1, 'legacy');

        $this->post('/admin/leads', [
            'name' => 'Needs segment', 'status' => 1, 'source' => 1,
            'custom_fields' => ['leads' => [$fieldId => 'Retail']], 'tags' => 'Priority, Partner',
        ])->assertRedirect();
        $leadId = (int) DB::connection('legacy')->table('leads')->where('name', 'Needs segment')->value('id');
        $this->assertDatabaseHas('customfieldsvalues', [
            'relid' => $leadId, 'fieldid' => $fieldId, 'fieldto' => 'leads', 'value' => 'Retail',
        ], 'legacy');
        $this->assertSame(['Priority', 'Partner'], DB::connection('legacy')->table('taggables')
            ->join('tags', 'tags.id', '=', 'taggables.tag_id')
            ->where('taggables.rel_type', 'lead')->where('taggables.rel_id', $leadId)
            ->orderBy('taggables.tag_order')->pluck('tags.name')->all());
        $this->get('/admin/leads/index/'.$leadId)->assertOk()->assertSee('Segment')->assertSee('Retail')->assertSee('Priority');

        $this->put('/admin/leads/index/'.$leadId, [
            'name' => 'Needs segment', 'status' => 1, 'source' => 1,
            'custom_fields' => ['leads' => [$fieldId => 'Retail']],
            'tags' => str_repeat('X', 101),
        ])->assertSessionHasErrors('tags');
        $this->assertSame(2, DB::connection('legacy')->table('taggables')
            ->where('rel_type', 'lead')->where('rel_id', $leadId)->count());
    }

    public function test_lead_record_update_requires_visibility_and_rolls_back_on_activity_failure(): void
    {
        config(['legacy.leads.record_writes_enabled' => true, 'legacy.database.writes_enabled' => true, 'legacy.database.read_only' => false]);
        $staff = $this->staff();
        $other = $this->lead('Private');
        $owned = $this->lead('Owned', assigned: $staff->getKey());
        $payload = ['name' => 'Changed', 'status' => 1, 'source' => 1];

        $this->actingAs($staff, 'staff')->get('/admin/leads/index/'.$other.'/edit')->assertForbidden();
        $this->put('/admin/leads/index/'.$other, $payload)->assertForbidden();
        $this->assertDatabaseHas('leads', ['id' => $other, 'name' => 'Private'], 'legacy');

        Schema::connection('legacy')->drop('activity_log');
        $this->put('/admin/leads/index/'.$owned, $payload)->assertInternalServerError();
        $this->assertDatabaseHas('leads', ['id' => $owned, 'name' => 'Owned'], 'legacy');
    }

    public function test_lead_edit_updates_custom_fields_and_reorders_tags_without_deleting_tag_definitions(): void
    {
        config(['legacy.leads.record_writes_enabled' => true, 'legacy.database.writes_enabled' => true, 'legacy.database.read_only' => false]);
        $staff = $this->staff(admin: true);
        $leadId = $this->lead('Tagged');
        $fieldId = DB::connection('legacy')->table('customfields')->insertGetId([
            'fieldto' => 'leads', 'name' => 'Segment', 'type' => 'select',
            'options' => 'Retail, Corporate', 'active' => 1, 'required' => 1,
        ]);
        DB::connection('legacy')->table('customfieldsvalues')->insert([
            'relid' => $leadId, 'fieldid' => $fieldId, 'fieldto' => 'leads', 'value' => 'Retail',
        ]);
        $oldTag = DB::connection('legacy')->table('tags')->insertGetId(['name' => 'Old']);
        DB::connection('legacy')->table('taggables')->insert([
            'rel_id' => $leadId, 'rel_type' => 'lead', 'tag_id' => $oldTag, 'tag_order' => 1,
        ]);

        $this->actingAs($staff, 'staff')->get('/admin/leads/index/'.$leadId.'/edit')
            ->assertOk()->assertSee('Segment')->assertSee('Old');
        $this->put('/admin/leads/index/'.$leadId, [
            'name' => 'Tagged', 'status' => 1, 'source' => 1,
            'custom_fields' => ['leads' => [$fieldId => 'Corporate']],
            'tags' => 'Partner, Priority, Partner',
        ])->assertRedirect();
        $this->assertDatabaseHas('customfieldsvalues', [
            'relid' => $leadId, 'fieldid' => $fieldId, 'fieldto' => 'leads', 'value' => 'Corporate',
        ], 'legacy');
        $this->assertDatabaseHas('tags', ['id' => $oldTag, 'name' => 'Old'], 'legacy');
        $this->assertSame(['Partner', 'Priority'], DB::connection('legacy')->table('taggables')
            ->join('tags', 'tags.id', '=', 'taggables.tag_id')
            ->where('taggables.rel_type', 'lead')->where('taggables.rel_id', $leadId)
            ->orderBy('taggables.tag_order')->pluck('tags.name')->all());
    }

    public function test_lead_custom_fields_reject_spoofed_ids_and_hide_admin_only_fields(): void
    {
        config(['legacy.leads.record_writes_enabled' => true, 'legacy.database.writes_enabled' => true, 'legacy.database.read_only' => false]);
        $staff = $this->staff();
        $leadId = $this->lead('Owned', assigned: $staff->getKey());
        $fieldId = DB::connection('legacy')->table('customfields')->insertGetId([
            'fieldto' => 'leads', 'name' => 'Private segment', 'type' => 'input',
            'only_admin' => 1, 'required' => 1, 'active' => 1,
        ]);
        DB::connection('legacy')->table('customfieldsvalues')->insert([
            'relid' => $leadId, 'fieldid' => $fieldId, 'fieldto' => 'leads', 'value' => 'Secret-value',
        ]);

        $this->actingAs($staff, 'staff')->get('/admin/leads/index/'.$leadId)->assertOk()
            ->assertDontSee('Private segment')->assertDontSee('Secret-value');
        $this->get('/admin/leads/index/'.$leadId.'/edit')->assertOk()->assertDontSee('Private segment');
        $this->post('/admin/leads', [
            'name' => 'Blocked', 'status' => 1, 'source' => 1,
        ])->assertServiceUnavailable();
        $this->put('/admin/leads/index/'.$leadId, [
            'name' => 'Owned', 'status' => 1, 'source' => 1,
            'custom_fields' => ['leads' => [$fieldId => 'Tampered']],
        ])->assertSessionHasErrors('custom_fields.leads');
        $this->assertDatabaseHas('customfieldsvalues', [
            'relid' => $leadId, 'fieldid' => $fieldId, 'value' => 'Secret-value',
        ], 'legacy');
    }

    public function test_lead_field_and_record_writes_roll_back_when_tag_sync_fails(): void
    {
        config(['legacy.leads.record_writes_enabled' => true, 'legacy.database.writes_enabled' => true, 'legacy.database.read_only' => false]);
        $staff = $this->staff(admin: true);
        $leadId = $this->lead('Before');
        $fieldId = DB::connection('legacy')->table('customfields')->insertGetId([
            'fieldto' => 'leads', 'name' => 'Code', 'type' => 'input', 'active' => 1,
        ]);
        Schema::connection('legacy')->drop('taggables');

        $this->actingAs($staff, 'staff')->put('/admin/leads/index/'.$leadId, [
            'name' => 'After', 'status' => 1, 'source' => 1,
            'custom_fields' => ['leads' => [$fieldId => 'New']], 'tags' => 'Priority',
        ])->assertInternalServerError();
        $this->assertDatabaseHas('leads', ['id' => $leadId, 'name' => 'Before'], 'legacy');
        $this->assertDatabaseCount('customfieldsvalues', 0, 'legacy');
    }

    public function test_lead_conversion_requires_its_own_write_gate_and_customer_create_permission(): void
    {
        config(['legacy.database.writes_enabled' => true, 'legacy.database.read_only' => false]);
        $admin = $this->staff(admin: true);
        $lead = $this->lead('Jane Example');

        $this->actingAs($admin, 'staff')->get('/admin/leads/index/'.$lead.'/convert')
            ->assertOk()->assertSee('conversion writes are disabled');
        $this->post('/admin/leads/index/'.$lead.'/convert', $this->conversionData())->assertServiceUnavailable();
        $this->assertDatabaseCount('clients', 0, 'legacy');

        config(['legacy.leads.conversion_writes_enabled' => true]);
        $staff = $this->staff();
        DB::connection('legacy')->table('leads')->where('id', $lead)->update(['assigned' => $staff->getKey()]);
        $this->actingAs($staff, 'staff')->get('/admin/leads/index/'.$lead.'/convert')->assertForbidden();
        $this->post('/admin/leads/index/'.$lead.'/convert', $this->conversionData())->assertForbidden();
        $this->assertDatabaseCount('clients', 0, 'legacy');

        DB::connection('legacy')->table('staff_permissions')->insert([
            'staff_id' => $staff->getKey(), 'feature' => 'customers', 'capability' => 'create',
        ]);
        $this->post('/admin/leads/index/'.$lead.'/convert', $this->conversionData())
            ->assertSessionHasErrors('lead');
        DB::connection('legacy')->table('options')->insert([
            'name' => 'auto_assign_customer_admin_after_lead_convert', 'value' => '1',
        ]);
        $this->post('/admin/leads/index/'.$lead.'/convert', $this->conversionData())
            ->assertRedirect('/admin/clients/client/1');
        $this->assertDatabaseHas('customer_admins', [
            'customer_id' => 1, 'staff_id' => $staff->getKey(),
        ], 'legacy');
    }

    public function test_lead_conversion_creates_primary_contact_and_copies_selected_notes_and_consents(): void
    {
        config([
            'legacy.leads.conversion_writes_enabled' => true,
            'legacy.database.writes_enabled' => true,
            'legacy.database.read_only' => false,
        ]);
        $admin = $this->staff(admin: true);
        $lead = $this->lead('Jane Example');
        DB::connection('legacy')->table('leads')->where('id', $lead)->update([
            'email' => 'jane@example.test', 'country' => 1, 'default_language' => 'english',
        ]);
        DB::connection('legacy')->table('countries')->insert(['country_id' => 1, 'short_name' => 'Malaysia']);
        DB::connection('legacy')->table('options')->insert([
            'name' => 'default_contact_permissions', 'value' => serialize([1, 6]),
        ]);
        DB::connection('legacy')->table('notes')->insert([
            'rel_id' => $lead, 'rel_type' => 'lead', 'description' => 'Follow up',
            'addedfrom' => $admin->getKey(), 'dateadded' => '2026-09-27 12:00:00',
        ]);
        DB::connection('legacy')->table('consents')->insert([
            'lead_id' => $lead, 'contact_id' => 0, 'action' => 'opt-in',
            'date' => '2026-09-27 12:00:00', 'ip' => '127.0.0.1', 'purpose_id' => 2,
        ]);

        $this->actingAs($admin, 'staff')->get('/admin/leads/index/'.$lead.'/convert')
            ->assertOk()->assertSee('Convert to customer')->assertSee('jane@example.test');
        $this->post('/admin/leads/index/'.$lead.'/convert', array_merge($this->conversionData(), [
            'country' => '1', 'transfer_notes' => '1', 'transfer_consent' => '1',
        ]))->assertRedirect('/admin/clients/client/1');

        $this->assertDatabaseHas('clients', [
            'userid' => 1, 'company' => 'Example Co', 'leadid' => $lead,
            'country' => 1, 'billing_country' => 1, 'default_language' => 'english',
        ], 'legacy');
        $contact = DB::connection('legacy')->table('contacts')->first();
        $this->assertSame('jane@example.test', $contact->email);
        $this->assertTrue(Hash::check('StrongPassword123!', $contact->password));
        $this->assertDatabaseHas('contacts', ['id' => $contact->id, 'userid' => 1, 'is_primary' => 1], 'legacy');
        $this->assertDatabaseHas('contact_permissions', ['userid' => $contact->id, 'permission_id' => 1], 'legacy');
        $this->assertDatabaseHas('contact_permissions', ['userid' => $contact->id, 'permission_id' => 6], 'legacy');
        $this->assertDatabaseHas('notes', ['rel_id' => 1, 'rel_type' => 'customer', 'description' => 'Follow up'], 'legacy');
        $this->assertDatabaseHas('consents', ['lead_id' => 0, 'contact_id' => $contact->id, 'purpose_id' => 2], 'legacy');
        $this->assertDatabaseHas('leads', ['id' => $lead, 'status' => 1, 'client_id' => 1], 'legacy');
        $this->assertNotNull(DB::connection('legacy')->table('leads')->where('id', $lead)->value('date_converted'));
        $this->assertDatabaseHas('lead_activity_log', ['leadid' => $lead, 'description' => 'not_lead_activity_converted'], 'legacy');

        $this->post('/admin/leads/index/'.$lead.'/convert', $this->conversionData())
            ->assertSessionHasErrors('email');
        $this->post('/admin/leads/index/'.$lead.'/convert', array_merge($this->conversionData(), [
            'email' => 'another@example.test',
        ]))->assertSessionHasErrors('lead');
        $this->assertDatabaseCount('clients', 1, 'legacy');
    }

    public function test_lead_conversion_transfers_only_matching_unowned_email_tickets_and_replies(): void
    {
        config([
            'legacy.leads.conversion_writes_enabled' => true,
            'legacy.database.writes_enabled' => true,
            'legacy.database.read_only' => false,
        ]);
        $admin = $this->staff(admin: true);
        $lead = $this->lead('Jane Example');
        foreach (['tickets', 'ticket_replies'] as $table) {
            foreach ([
                ['userid' => 0, 'contactid' => 0, 'admin' => null, 'email' => 'jane@example.test', 'name' => 'Jane'],
                ['userid' => 4, 'contactid' => 0, 'admin' => null, 'email' => 'jane@example.test', 'name' => 'Other customer'],
                ['userid' => 0, 'contactid' => 0, 'admin' => 2, 'email' => 'jane@example.test', 'name' => 'Staff'],
                ['userid' => 0, 'contactid' => 0, 'admin' => null, 'email' => 'other@example.test', 'name' => 'Other email'],
            ] as $row) {
                DB::connection('legacy')->table($table)->insert($row);
            }
        }

        $this->actingAs($admin, 'staff')->post('/admin/leads/index/'.$lead.'/convert', $this->conversionData())
            ->assertRedirect('/admin/clients/client/1');

        foreach (['tickets', 'ticket_replies'] as $table) {
            $this->assertDatabaseHas($table, ['userid' => 1, 'contactid' => 1, 'email' => null, 'name' => null], 'legacy');
            $this->assertDatabaseHas($table, ['userid' => 4, 'contactid' => 0, 'email' => 'jane@example.test'], 'legacy');
            $this->assertDatabaseHas($table, ['userid' => 0, 'contactid' => 0, 'admin' => 2, 'email' => 'jane@example.test'], 'legacy');
            $this->assertDatabaseHas($table, ['userid' => 0, 'contactid' => 0, 'email' => 'other@example.test'], 'legacy');
            $this->assertSame(1, DB::connection('legacy')->table($table)->where('userid', 1)->count());
        }
    }

    public function test_lead_conversion_rolls_back_ticket_transfer_if_later_write_fails(): void
    {
        config([
            'legacy.leads.conversion_writes_enabled' => true,
            'legacy.database.writes_enabled' => true,
            'legacy.database.read_only' => false,
        ]);
        $admin = $this->staff(admin: true);
        $lead = $this->lead('Jane Example');
        DB::connection('legacy')->table('tickets')->insert([
            'userid' => 0, 'contactid' => 0, 'email' => 'jane@example.test', 'name' => 'Jane',
        ]);
        Schema::connection('legacy')->drop('lead_activity_log');

        $this->actingAs($admin, 'staff')->post('/admin/leads/index/'.$lead.'/convert', $this->conversionData())
            ->assertInternalServerError();
        $this->assertDatabaseHas('tickets', [
            'userid' => 0, 'contactid' => 0, 'email' => 'jane@example.test', 'name' => 'Jane',
        ], 'legacy');
        $this->assertDatabaseCount('clients', 0, 'legacy');
    }

    public function test_lead_conversion_blocks_gdpr_delete_mode_and_missing_default_status(): void
    {
        config([
            'legacy.leads.conversion_writes_enabled' => true,
            'legacy.database.writes_enabled' => true,
            'legacy.database.read_only' => false,
        ]);
        $admin = $this->staff(admin: true);
        $lead = $this->lead('Jane Example');
        DB::connection('legacy')->table('options')->insert([
            'name' => 'gdpr_after_lead_converted_delete', 'value' => '1',
        ]);

        $this->actingAs($admin, 'staff')->post('/admin/leads/index/'.$lead.'/convert', $this->conversionData())
            ->assertSessionHasErrors('lead');
        DB::connection('legacy')->table('options')->where('name', 'gdpr_after_lead_converted_delete')->update(['value' => '0']);
        DB::connection('legacy')->table('leads_status')->where('id', 1)->update(['isdefault' => 0]);
        $this->post('/admin/leads/index/'.$lead.'/convert', $this->conversionData())
            ->assertSessionHasErrors('lead');
        $this->assertDatabaseCount('clients', 0, 'legacy');
        $this->assertDatabaseCount('contacts', 0, 'legacy');
    }

    public function test_lead_conversion_maps_custom_fields_to_both_profiles_and_safe_columns(): void
    {
        config([
            'legacy.leads.conversion_writes_enabled' => true,
            'legacy.database.writes_enabled' => true,
            'legacy.database.read_only' => false,
        ]);
        $admin = $this->staff(admin: true);
        $lead = $this->lead('Jane Example');
        $fields = [];
        foreach (['Segment' => 'Corporate', 'Contact code' => 'VIP-42', 'Customer VAT' => 'MY-123', 'Contact title' => 'Manager', 'Discard' => 'Ignore me'] as $name => $value) {
            $id = DB::connection('legacy')->table('customfields')->insertGetId([
                'fieldto' => 'leads', 'name' => $name, 'type' => 'input', 'active' => 1,
            ]);
            DB::connection('legacy')->table('customfieldsvalues')->insert([
                'relid' => $lead, 'fieldid' => $id, 'fieldto' => 'leads', 'value' => $value,
            ]);
            $fields[$name] = $id;
        }
        $this->actingAs($admin, 'staff')->get('/admin/leads/index/'.$lead.'/convert')
            ->assertOk()->assertSee('Copy to customer custom field')->assertSee('VIP-42');
        $existingCustomerFieldId = DB::connection('legacy')->table('customfields')->insertGetId([
            'fieldto' => 'customers', 'name' => 'Segment', 'type' => 'input', 'active' => 1,
        ]);
        $this->post('/admin/leads/index/'.$lead.'/convert', array_merge($this->conversionData(), [
            'field_mapping' => [
                $fields['Segment'] => ['mode' => 'customer_custom'],
                $fields['Contact code'] => ['mode' => 'contact_custom'],
                $fields['Customer VAT'] => ['mode' => 'customer_column', 'customer_column' => 'vat'],
                $fields['Contact title'] => ['mode' => 'contact_column', 'contact_column' => 'title'],
                $fields['Discard'] => ['mode' => 'skip'],
            ],
        ]))->assertRedirect('/admin/clients/client/1');

        $this->assertDatabaseHas('clients', ['userid' => 1, 'vat' => 'MY-123'], 'legacy');
        $this->assertDatabaseHas('contacts', ['userid' => 1, 'title' => 'Manager'], 'legacy');
        $customerField = DB::connection('legacy')->table('customfields')->where('fieldto', 'customers')->where('name', 'Segment')->first();
        $contactField = DB::connection('legacy')->table('customfields')->where('fieldto', 'contacts')->where('name', 'Contact code')->first();
        $this->assertNotNull($customerField);
        $this->assertNotNull($contactField);
        $this->assertSame($existingCustomerFieldId, $customerField->id);
        $this->assertDatabaseHas('customfieldsvalues', [
            'relid' => 1, 'fieldid' => $customerField->id, 'fieldto' => 'customers', 'value' => 'Corporate',
        ], 'legacy');
        $this->assertDatabaseHas('customfieldsvalues', [
            'relid' => 1, 'fieldid' => $contactField->id, 'fieldto' => 'contacts', 'value' => 'VIP-42',
        ], 'legacy');
        $this->assertDatabaseCount('customfieldsvalues', 7, 'legacy');
    }

    public function test_lead_conversion_fails_closed_for_custom_fields_and_rolls_back_on_write_error(): void
    {
        config([
            'legacy.leads.conversion_writes_enabled' => true,
            'legacy.database.writes_enabled' => true,
            'legacy.database.read_only' => false,
        ]);
        $admin = $this->staff(admin: true);
        $lead = $this->lead('Jane Example');
        DB::connection('legacy')->table('customfieldsvalues')->insert([
            'relid' => $lead, 'fieldid' => 9, 'fieldto' => 'leads', 'value' => 'Important',
        ]);
        $this->actingAs($admin, 'staff')->post('/admin/leads/index/'.$lead.'/convert', $this->conversionData())
            ->assertSessionHasErrors('field_mapping');
        $this->post('/admin/leads/index/'.$lead.'/convert', array_merge($this->conversionData(), [
            'field_mapping' => [9 => ['mode' => 'customer_custom']],
        ]))->assertSessionHasErrors('field_mapping');
        $this->assertDatabaseCount('clients', 0, 'legacy');

        DB::connection('legacy')->table('customfieldsvalues')->delete();
        Schema::connection('legacy')->drop('lead_activity_log');
        $this->post('/admin/leads/index/'.$lead.'/convert', $this->conversionData())
            ->assertInternalServerError();
        $this->assertDatabaseCount('clients', 0, 'legacy');
        $this->assertDatabaseCount('contacts', 0, 'legacy');
    }

    public function test_lead_conversion_rejects_hidden_fields_invalid_column_values_and_incompatible_destinations(): void
    {
        config([
            'legacy.leads.conversion_writes_enabled' => true,
            'legacy.database.writes_enabled' => true,
            'legacy.database.read_only' => false,
        ]);
        $staff = $this->staff();
        DB::connection('legacy')->table('staff_permissions')->insert([
            ['staff_id' => $staff->getKey(), 'feature' => 'customers', 'capability' => 'create'],
            ['staff_id' => $staff->getKey(), 'feature' => 'customers', 'capability' => 'view'],
        ]);
        $lead = $this->lead('Jane Example', assigned: $staff->getKey());
        $fieldId = DB::connection('legacy')->table('customfields')->insertGetId([
            'fieldto' => 'leads', 'name' => 'Private code', 'type' => 'input', 'active' => 1, 'only_admin' => 1,
        ]);
        DB::connection('legacy')->table('customfieldsvalues')->insert([
            'relid' => $lead, 'fieldid' => $fieldId, 'fieldto' => 'leads', 'value' => '<b>secret</b>',
        ]);
        $payload = array_merge($this->conversionData(), [
            'field_mapping' => [$fieldId => ['mode' => 'customer_column', 'customer_column' => 'company']],
        ]);
        $this->actingAs($staff, 'staff')->get('/admin/leads/index/'.$lead.'/convert')
            ->assertOk()->assertDontSee('secret');
        $this->post('/admin/leads/index/'.$lead.'/convert', $payload)
            ->assertSessionHasErrors('field_mapping');

        DB::connection('legacy')->table('customfields')->where('id', $fieldId)->update(['only_admin' => 0]);
        $this->post('/admin/leads/index/'.$lead.'/convert', $payload)
            ->assertSessionHasErrors('field_mapping');
        DB::connection('legacy')->table('customfieldsvalues')->where('fieldid', $fieldId)->update(['value' => 'Normal']);
        DB::connection('legacy')->table('customfields')->insert([
            'fieldto' => 'customers', 'name' => 'Private code', 'type' => 'number', 'active' => 1,
        ]);
        $payload['field_mapping'][$fieldId] = ['mode' => 'customer_custom'];
        $this->post('/admin/leads/index/'.$lead.'/convert', $payload)
            ->assertSessionHasErrors('field_mapping');
        $this->assertDatabaseCount('clients', 0, 'legacy');
        $this->assertDatabaseCount('contacts', 0, 'legacy');
    }

    /** @return array<string, string> */
    private function conversionData(): array
    {
        return [
            'company' => 'Example Co', 'firstname' => 'Jane', 'lastname' => 'Example',
            'email' => 'jane@example.test', 'password' => 'StrongPassword123!',
            'country' => '0', 'delivery_gap_acknowledged' => '1',
        ];
    }

    private function staff(bool $admin = false): Staff
    {
        $id = DB::connection('legacy')->table('staff')->insertGetId([
            'firstname' => 'Test', 'lastname' => 'Staff', 'email' => uniqid().'@example.test',
            'password' => 'unused', 'admin' => $admin,
        ]);

        return Staff::query()->findOrFail($id);
    }

    private function lead(string $name, int $assigned = 0, bool $public = false): int
    {
        return DB::connection('legacy')->table('leads')->insertGetId([
            'name' => $name, 'company' => 'Company', 'status' => 1, 'source' => 1,
            'assigned' => $assigned, 'addedfrom' => 999, 'is_public' => $public,
            'dateadded' => '2026-09-27 12:00:00',
        ]);
    }
}
