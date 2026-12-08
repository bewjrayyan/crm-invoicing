<?php

namespace Tests\Feature;

use App\Models\Staff;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

final class TicketDirectoryTest extends TestCase
{
    private ?string $uploadRoot = null;

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.connections.legacy' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => 'tbl']]);
        config(['legacy.support.ticket_attachments_enabled' => false]);
        $this->uploadRoot = storage_path('framework/testing/ticket-'.Str::random(12));
        config(['filesystems.disks.local.root' => $this->uploadRoot]);
        Storage::forgetDisk('local');
        DB::purge('legacy');

        Schema::connection('legacy')->create('staff', function (Blueprint $table): void {
            $table->increments('staffid');
            $table->string('firstname');
            $table->string('lastname');
            $table->string('email');
            $table->string('password');
            $table->boolean('admin')->default(false);
            $table->boolean('is_not_staff')->default(false);
            $table->boolean('active')->default(true);
        });
        Schema::connection('legacy')->create('options', function (Blueprint $table): void {
            $table->string('name')->primary();
            $table->string('value');
        });
        Schema::connection('legacy')->create('staff_permissions', function (Blueprint $table): void {
            $table->unsignedInteger('staff_id');
            $table->string('feature');
            $table->string('capability');
        });
        Schema::connection('legacy')->create('staff_departments', function (Blueprint $table): void {
            $table->increments('staffdepartmentid');
            $table->unsignedInteger('staffid');
            $table->unsignedInteger('departmentid');
        });
        Schema::connection('legacy')->create('tickets', function (Blueprint $table): void {
            $table->increments('ticketid');
            $table->unsignedInteger('userid')->default(0);
            $table->unsignedInteger('contactid')->default(0);
            $table->unsignedInteger('department');
            $table->unsignedInteger('status');
            $table->unsignedInteger('priority');
            $table->string('subject');
            $table->text('message')->nullable();
            $table->string('name')->nullable();
            $table->string('email')->nullable();
            $table->string('ticketkey')->nullable();
            $table->unsignedInteger('admin')->nullable();
            $table->unsignedInteger('service')->nullable();
            $table->unsignedInteger('project_id')->default(0);
            $table->dateTime('date');
            $table->dateTime('lastreply')->nullable();
            $table->unsignedInteger('merged_ticket_id')->nullable();
            $table->unsignedInteger('assigned')->default(0);
            $table->boolean('adminread')->default(false);
            $table->boolean('clientread')->default(false);
            $table->unsignedInteger('staff_id_replying')->nullable();
        });
        Schema::connection('legacy')->create('ticket_replies', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('ticketid');
            $table->string('name')->nullable();
            $table->string('email')->nullable();
            $table->unsignedInteger('admin')->nullable();
            $table->unsignedInteger('userid')->default(0);
            $table->unsignedInteger('contactid')->default(0);
            $table->dateTime('date');
            $table->text('message');
        });
        Schema::connection('legacy')->create('clients', function (Blueprint $table): void {
            $table->increments('userid');
            $table->string('company');
        });
        Schema::connection('legacy')->create('contacts', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('userid');
            $table->string('firstname');
            $table->string('lastname');
            $table->string('email');
            $table->boolean('active')->default(true);
        });
        Schema::connection('legacy')->create('services', function (Blueprint $table): void {
            $table->increments('serviceid');
            $table->string('name');
        });
        Schema::connection('legacy')->create('tickets_status', function (Blueprint $table): void {
            $table->increments('ticketstatusid');
            $table->string('name');
            $table->unsignedInteger('statusorder')->nullable();
        });
        Schema::connection('legacy')->create('ticket_attachments', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('ticketid');
            $table->unsignedInteger('replyid')->nullable();
            $table->text('file_name');
            $table->string('filetype')->nullable();
            $table->dateTime('dateadded');
        });
        Schema::connection('legacy')->create('notes', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('rel_id');
            $table->string('rel_type');
            $table->text('description')->nullable();
            $table->dateTime('date_contacted')->nullable();
            $table->unsignedInteger('addedfrom');
            $table->dateTime('dateadded');
        });
        Schema::connection('legacy')->create('tickets_priorities', function (Blueprint $table): void {
            $table->increments('priorityid');
            $table->string('name');
        });
        Schema::connection('legacy')->create('departments', function (Blueprint $table): void {
            $table->increments('departmentid');
            $table->string('name');
        });
        Schema::connection('legacy')->create('activity_log', function (Blueprint $table): void {
            $table->increments('id');
            $table->text('description');
            $table->dateTime('date');
            $table->string('staffid')->nullable();
        });
        Schema::connection('legacy')->create('customfields', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('fieldto');
            $table->string('name');
            $table->string('type')->default('input');
            $table->text('options')->nullable();
            $table->boolean('required')->default(false);
            $table->text('default_value')->nullable();
            $table->boolean('disalow_client_to_edit')->default(false);
            $table->boolean('active')->default(true);
            $table->boolean('only_admin')->default(false);
            $table->boolean('show_on_client_portal')->default(false);
            $table->integer('field_order')->default(0);
        });
        Schema::connection('legacy')->create('customfieldsvalues', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('relid');
            $table->unsignedInteger('fieldid');
            $table->string('fieldto');
            $table->text('value');
        });
    }

    public function test_administrator_can_read_tickets_and_sanitized_rich_text_replies(): void
    {
        $staff = $this->staff(admin: true);
        $ticket = $this->ticket('<script>Subject</script>', 1);
        DB::connection('legacy')->table('ticket_replies')->insert([
            'ticketid' => $ticket, 'date' => '2026-09-01 11:00:00',
            'message' => '<strong>Reply</strong><script>alert(1)</script>',
        ]);
        DB::connection('legacy')->table('customfields')->insert([
            'id' => 1, 'fieldto' => 'tickets', 'name' => 'Staff reference', 'active' => 1,
        ]);
        DB::connection('legacy')->table('customfieldsvalues')->insert([
            'relid' => $ticket, 'fieldid' => 1, 'fieldto' => 'tickets',
            'value' => '<script>alert(2)</script>Safe reference',
        ]);

        $this->actingAs($staff, 'staff')->get('/admin/tickets')->assertOk()->assertSee('Subject');
        $this->get('/admin/tickets/ticket/'.$ticket)->assertOk()
            ->assertSee('<strong>Reply</strong>', false)
            ->assertDontSee('<script>', false)->assertSee('Staff reference')->assertSee('Safe reference');
    }

    public function test_staff_ticket_custom_field_editor_is_gated_validated_and_preserves_hidden_values(): void
    {
        config(['legacy.database.writes_enabled' => true, 'legacy.database.read_only' => false]);
        $staff = $this->staff();
        $ticket = $this->ticket('Editable', 1);
        DB::connection('legacy')->table('customfields')->insert([
            ['id' => 1, 'fieldto' => 'tickets', 'name' => 'Booking code', 'type' => 'input', 'required' => 1, 'only_admin' => 0, 'options' => null],
            ['id' => 2, 'fieldto' => 'tickets', 'name' => 'Private code', 'type' => 'input', 'required' => 0, 'only_admin' => 1, 'options' => null],
            ['id' => 3, 'fieldto' => 'tickets', 'name' => 'Channel', 'type' => 'select', 'required' => 0, 'only_admin' => 0, 'options' => 'Email, Phone'],
        ]);
        DB::connection('legacy')->table('customfieldsvalues')->insert([
            ['relid' => $ticket, 'fieldid' => 1, 'fieldto' => 'tickets', 'value' => 'OLD'],
            ['relid' => $ticket, 'fieldid' => 2, 'fieldto' => 'tickets', 'value' => 'SECRET'],
        ]);
        $url = '/admin/tickets/ticket/'.$ticket.'/custom-fields';
        $this->actingAs($staff, 'staff')->post($url, ['custom_fields' => ['tickets' => [1 => 'NEW']]])
            ->assertServiceUnavailable();
        config(['legacy.support.staff_ticket_custom_fields_enabled' => true]);
        $this->get('/admin/tickets/ticket/'.$ticket)->assertOk()
            ->assertSee('Edit ticket custom fields')->assertDontSee('name="custom_fields[tickets][2]"', false)
            ->assertDontSee('SECRET');
        $this->post($url, ['custom_fields' => ['tickets' => [1 => 'NEW', 2 => 'STOLEN']]])
            ->assertSessionHasErrors('custom_fields.tickets');
        $this->post($url, ['custom_fields' => ['tickets' => [1 => 'NEW', 3 => 'Invalid']]])
            ->assertSessionHasErrors('custom_fields.tickets.3');
        $this->post($url, ['custom_fields' => ['tickets' => [1 => 'NEW', 3 => 'Phone']]])
            ->assertRedirect('/admin/tickets/ticket/'.$ticket);
        $this->assertDatabaseHas('customfieldsvalues', ['relid' => $ticket, 'fieldid' => 1, 'value' => 'NEW'], 'legacy');
        $this->assertDatabaseHas('customfieldsvalues', ['relid' => $ticket, 'fieldid' => 2, 'value' => 'SECRET'], 'legacy');
        $this->assertDatabaseHas('customfieldsvalues', ['relid' => $ticket, 'fieldid' => 3, 'value' => 'Phone'], 'legacy');
        $this->assertDatabaseHas('activity_log', ['description' => 'Ticket Updated [ID: '.$ticket.']'], 'legacy');

        $admin = $this->staff(admin: true);
        $this->actingAs($admin, 'staff')->get('/admin/tickets/ticket/'.$ticket)
            ->assertOk()->assertSee('name="custom_fields[tickets][2]"', false);
        $this->post($url, ['custom_fields' => ['tickets' => [1 => 'NEW', 2 => 'ADMIN', 3 => 'Phone']]])
            ->assertRedirect('/admin/tickets/ticket/'.$ticket);
        $this->assertDatabaseHas('customfieldsvalues', ['relid' => $ticket, 'fieldid' => 2, 'value' => 'ADMIN'], 'legacy');
    }

    public function test_ticket_custom_field_write_checks_department_and_rolls_back_duplicate_values(): void
    {
        config([
            'legacy.support.staff_ticket_custom_fields_enabled' => true,
            'legacy.database.writes_enabled' => true, 'legacy.database.read_only' => false,
        ]);
        $staff = $this->staff();
        DB::connection('legacy')->table('options')->insert(['name' => 'staff_access_only_assigned_departments', 'value' => '1']);
        DB::connection('legacy')->table('staff_departments')->insert(['staffid' => $staff->getKey(), 'departmentid' => 1]);
        $ticket = $this->ticket('Visible', 1);
        $hidden = $this->ticket('Hidden', 2);
        DB::connection('legacy')->table('customfields')->insert([
            ['id' => 1, 'fieldto' => 'tickets', 'name' => 'Code', 'type' => 'input'],
            ['id' => 2, 'fieldto' => 'tickets', 'name' => 'Duplicate', 'type' => 'input'],
        ]);
        DB::connection('legacy')->table('customfieldsvalues')->insert([
            ['relid' => $ticket, 'fieldid' => 2, 'fieldto' => 'tickets', 'value' => 'A'],
            ['relid' => $ticket, 'fieldid' => 2, 'fieldto' => 'tickets', 'value' => 'B'],
        ]);
        $this->actingAs($staff, 'staff')->post('/admin/tickets/ticket/'.$hidden.'/custom-fields', [
            'custom_fields' => ['tickets' => [1 => 'Denied']],
        ])->assertForbidden();
        $this->post('/admin/tickets/ticket/'.$ticket.'/custom-fields', [
            'custom_fields' => ['tickets' => [1 => 'NEW', 2 => 'Changed']],
        ])->assertSessionHasErrors('custom_fields');
        $this->assertDatabaseMissing('customfieldsvalues', ['relid' => $ticket, 'fieldid' => 1, 'value' => 'NEW'], 'legacy');
        $this->assertDatabaseHas('customfieldsvalues', ['relid' => $ticket, 'fieldid' => 2, 'value' => 'A'], 'legacy');
    }

    public function test_department_scoping_applies_to_list_and_direct_url(): void
    {
        $staff = $this->staff();
        DB::connection('legacy')->table('options')->insert(['name' => 'staff_access_only_assigned_departments', 'value' => '1']);
        DB::connection('legacy')->table('staff_departments')->insert(['staffid' => $staff->getKey(), 'departmentid' => 1]);
        $visible = $this->ticket('Visible', 1);
        $hidden = $this->ticket('Hidden', 2);

        $this->actingAs($staff, 'staff')->get('/admin/tickets')->assertOk()
            ->assertSee('Visible')->assertDontSee('Hidden');
        $this->get('/admin/tickets/ticket/'.$visible)->assertOk();
        $this->get('/admin/tickets/ticket/'.$hidden)->assertForbidden();
    }

    public function test_non_staff_access_obeys_legacy_option(): void
    {
        $staff = $this->staff(nonStaff: true);
        $this->ticket('Private', 1);

        $this->actingAs($staff, 'staff')->get('/admin/tickets')->assertForbidden();
        DB::connection('legacy')->table('options')->insert(['name' => 'access_tickets_to_none_staff_members', 'value' => '1']);
        $this->get('/admin/tickets')->assertOk()->assertSee('Private');
    }

    public function test_merged_child_is_hidden_from_directory_and_search_is_bounded(): void
    {
        $staff = $this->staff(admin: true);
        $primary = $this->ticket('Primary', 1);
        $child = $this->ticket('Merged child', 1);
        DB::connection('legacy')->table('tickets')->where('ticketid', $child)
            ->update(['merged_ticket_id' => $primary]);

        $this->actingAs($staff, 'staff')->get('/admin/tickets?q=Primary')->assertOk()
            ->assertSee('Primary')->assertDontSee('Merged child');
        $this->get('/admin/tickets/ticket/'.$child)->assertOk();
        $this->get('/admin/tickets?q='.str_repeat('x', 101))->assertUnprocessable();
    }

    public function test_ticket_attachments_require_department_access_and_existing_safe_file(): void
    {
        $staff = $this->staff();
        DB::connection('legacy')->table('options')->insert(['name' => 'staff_access_only_assigned_departments', 'value' => '1']);
        DB::connection('legacy')->table('staff_departments')->insert(['staffid' => $staff->getKey(), 'departmentid' => 1]);
        $allowedTicket = $this->ticket('Allowed', 1);
        $deniedTicket = $this->ticket('Denied', 2);
        File::makeDirectory($this->uploadRoot.'/attachments/tickets/'.$allowedTicket, 0755, true);
        File::put($this->uploadRoot.'/attachments/tickets/'.$allowedTicket.'/proof.txt', 'safe attachment');
        $allowed = $this->attachment($allowedTicket, 'proof.txt');
        $denied = $this->attachment($deniedTicket, 'proof.txt');
        $traversal = $this->attachment($allowedTicket, '../proof.txt');

        $this->get('/download/file/ticket/'.$allowed)->assertRedirect();
        $this->actingAs($staff, 'staff')->get('/admin/tickets/ticket/'.$allowedTicket)
            ->assertOk()->assertSee('proof.txt')->assertSee('File unavailable in Laravel storage');
        $this->get('/download/file/ticket/'.$allowed)->assertOk()->assertDownload('proof.txt');
        $this->get('/download/file/ticket/'.$denied)->assertForbidden();
        $this->get('/download/file/ticket/'.$traversal)->assertNotFound();
    }

    public function test_legacy_status_url_and_reply_order_option_are_supported(): void
    {
        $staff = $this->staff(admin: true);
        $ticket = $this->ticket('Open ticket', 1);
        DB::connection('legacy')->table('tickets')->where('ticketid', $ticket)->update(['userid' => 10]);
        $closed = $this->ticket('Closed ticket', 1);
        DB::connection('legacy')->table('tickets')->where('ticketid', $closed)->update(['status' => 5, 'userid' => 20]);
        DB::connection('legacy')->table('tickets_status')->insert([
            ['ticketstatusid' => 1, 'name' => 'Open', 'statusorder' => 1],
            ['ticketstatusid' => 5, 'name' => 'Closed', 'statusorder' => 2],
        ]);
        DB::connection('legacy')->table('options')->insert(['name' => 'ticket_replies_order', 'value' => 'desc']);
        DB::connection('legacy')->table('ticket_replies')->insert([
            ['ticketid' => $ticket, 'date' => '2026-09-01 11:00:00', 'message' => 'First reply'],
            ['ticketid' => $ticket, 'date' => '2026-09-01 12:00:00', 'message' => 'Second reply'],
        ]);

        $this->actingAs($staff, 'staff')->get('/admin/tickets/1/10')->assertOk()
            ->assertSee('Open ticket')->assertDontSee('Closed ticket');
        $this->get('/admin/tickets/ticket/'.$ticket)->assertOk()
            ->assertSeeInOrder(['Second reply', 'First reply']);
    }

    public function test_status_write_requires_cutover_valid_status_and_visible_department(): void
    {
        $staff = $this->staff();
        DB::connection('legacy')->table('options')->insert(['name' => 'staff_access_only_assigned_departments', 'value' => '1']);
        DB::connection('legacy')->table('staff_departments')->insert(['staffid' => $staff->getKey(), 'departmentid' => 1]);
        DB::connection('legacy')->table('tickets_status')->insert([
            ['ticketstatusid' => 1, 'name' => 'Open'],
            ['ticketstatusid' => 5, 'name' => 'Closed'],
        ]);
        $visible = $this->ticket('Visible', 1);
        $hidden = $this->ticket('Hidden', 2);

        $this->actingAs($staff, 'staff')->post('/admin/tickets/ticket/'.$visible.'/status', ['status' => 5])
            ->assertServiceUnavailable();
        config(['legacy.database.writes_enabled' => true, 'legacy.database.read_only' => false]);
        $this->post('/admin/tickets/ticket/'.$hidden.'/status', ['status' => 5])->assertForbidden();
        $this->post('/admin/tickets/ticket/'.$visible.'/status', ['status' => 99])->assertSessionHasErrors('status');
        $this->post('/admin/tickets/ticket/'.$visible.'/status', ['status' => 5])
            ->assertRedirect(route('staff.tickets.show', $visible));
        $this->assertSame(5, DB::connection('legacy')->table('tickets')->where('ticketid', $visible)->value('status'));
        $this->assertSame(1, DB::connection('legacy')->table('tickets')->where('ticketid', $hidden)->value('status'));
    }

    public function test_ticket_notes_follow_legacy_author_ownership_and_ticket_scope(): void
    {
        $owner = $this->staff();
        $other = $this->staffWithEmail('other@example.test');
        $ticket = $this->ticket('Visible', 1);
        $otherTicket = $this->ticket('Other', 1);
        config(['legacy.database.writes_enabled' => true, 'legacy.database.read_only' => false]);

        $this->actingAs($owner, 'staff')->post('/admin/tickets/ticket/'.$ticket.'/notes', [
            'description' => "First line\nSecond line",
        ])->assertRedirect(route('staff.tickets.show', $ticket));
        $note = DB::connection('legacy')->table('notes')->first();
        $this->assertSame('ticket', $note->rel_type);
        $this->assertSame($owner->getKey(), $note->addedfrom);
        $this->assertSame("First line<br />\nSecond line", $note->description);
        $this->actingAs($other, 'staff')->put('/admin/tickets/ticket/'.$ticket.'/notes/'.$note->id, [
            'description' => 'Forbidden',
        ])->assertForbidden();
        $this->delete('/admin/tickets/ticket/'.$ticket.'/notes/'.$note->id)->assertForbidden();
        $this->actingAs($owner, 'staff')->put('/admin/tickets/ticket/'.$otherTicket.'/notes/'.$note->id, [
            'description' => 'Wrong ticket',
        ])->assertNotFound();
        $this->put('/admin/tickets/ticket/'.$ticket.'/notes/'.$note->id, [
            'description' => 'Updated',
        ])->assertRedirect(route('staff.tickets.show', $ticket));
        $this->get('/admin/tickets/ticket/'.$ticket)->assertOk()->assertSee('Updated');
        $admin = $this->staff(admin: true);
        $this->actingAs($admin, 'staff')->delete('/admin/tickets/ticket/'.$ticket.'/notes/'.$note->id)->assertRedirect();
        $this->assertSame(0, DB::connection('legacy')->table('notes')->where('id', $note->id)->count());
    }

    public function test_ticket_note_creation_is_disabled_until_write_cutover(): void
    {
        $staff = $this->staff(admin: true);
        $ticket = $this->ticket('Read only', 1);

        $this->actingAs($staff, 'staff')->post('/admin/tickets/ticket/'.$ticket.'/notes', [
            'description' => 'Must not be written',
        ])->assertServiceUnavailable();
        $this->assertSame(0, DB::connection('legacy')->table('notes')->count());
    }

    public function test_ticket_staff_reply_is_gated_scoped_sanitized_and_replay_safe(): void
    {
        $staff = $this->staff();
        $ticket = $this->ticket('Needs reply', 1);
        $hidden = $this->ticket('Hidden', 2);
        DB::connection('legacy')->table('tickets_status')->insert([
            ['ticketstatusid' => 1, 'name' => 'Open', 'statusorder' => 1],
            ['ticketstatusid' => 2, 'name' => 'In Progress', 'statusorder' => 2],
        ]);
        DB::connection('legacy')->table('options')->insert([
            ['name' => 'staff_access_only_assigned_departments', 'value' => '1'],
            ['name' => 'automatically_assign_ticket_to_first_staff_responding', 'value' => '1'],
        ]);
        DB::connection('legacy')->table('staff_departments')->insert(['staffid' => $staff->getKey(), 'departmentid' => 1]);
        config(['legacy.database.writes_enabled' => true, 'legacy.database.read_only' => false,
            'legacy.support.ticket_replies_enabled' => false]);
        $this->actingAs($staff, 'staff')->post('/admin/tickets/ticket/'.$ticket.'/replies', [])->assertServiceUnavailable();
        config(['legacy.support.ticket_replies_enabled' => true]);
        $form = $this->get('/admin/tickets/ticket/'.$ticket)->assertOk()->assertSee('Save reply without email');
        $data = [
            'message' => "Hello <strong>client</strong><script>alert(1)</script>\nNext line",
            'status' => 2, 'no_email_ack' => '1',
            'submission_token' => $form->viewData('replyToken'),
        ];
        $this->post('/admin/tickets/ticket/'.$hidden.'/replies', $data)->assertForbidden();
        $this->post('/admin/tickets/ticket/'.$ticket.'/replies', array_replace($data, ['no_email_ack' => '0']))
            ->assertSessionHasErrors('no_email_ack');
        $this->assertSame(0, DB::connection('legacy')->table('ticket_replies')->count());
        $this->post('/admin/tickets/ticket/'.$ticket.'/replies', $data)
            ->assertSessionHasNoErrors()->assertRedirect(route('staff.tickets.show', $ticket));
        $reply = DB::connection('legacy')->table('ticket_replies')->first();
        $this->assertSame($staff->getKey(), $reply->admin);
        $this->assertStringContainsString('<strong>client</strong>', $reply->message);
        $this->assertStringNotContainsString('<script>', $reply->message);
        $saved = DB::connection('legacy')->table('tickets')->where('ticketid', $ticket)->first();
        $this->assertSame(2, $saved->status);
        $this->assertSame($staff->getKey(), $saved->assigned);
        $this->assertNotNull($saved->lastreply);
        $this->assertSame(1, DB::connection('legacy')->table('activity_log')->count());
        $this->post('/admin/tickets/ticket/'.$ticket.'/replies', $data)->assertStatus(419);
        $this->assertSame(1, DB::connection('legacy')->table('ticket_replies')->count());
    }

    public function test_staff_reply_attachment_uses_private_laravel_storage_and_can_be_recovered_after_delete(): void
    {
        $staff = $this->staff(admin: true);
        $ticket = $this->ticket('With attachment', 1);
        DB::connection('legacy')->table('tickets_status')->insert(['ticketstatusid' => 1, 'name' => 'Open']);
        DB::connection('legacy')->table('options')->insert([
            ['name' => 'maximum_allowed_ticket_attachments', 'value' => '2'],
            ['name' => 'ticket_attachments_file_extensions', 'value' => '.txt,.pdf'],
        ]);
        config(['legacy.database.writes_enabled' => true, 'legacy.database.read_only' => false,
            'legacy.support.ticket_replies_enabled' => true, 'legacy.support.ticket_attachments_enabled' => true]);
        $form = $this->actingAs($staff, 'staff')->get('/admin/tickets/ticket/'.$ticket)->assertOk()
            ->assertSee('Attachments (up to 2');

        $this->post('/admin/tickets/ticket/'.$ticket.'/replies', [
            'message' => 'See attached file', 'status' => 1, 'no_email_ack' => '1',
            'submission_token' => $form->viewData('replyToken'),
            'attachments' => [UploadedFile::fake()->createWithContent('proof.txt', 'Private ticket proof')],
        ])->assertSessionHasNoErrors()->assertRedirect();

        $attachment = DB::connection('legacy')->table('ticket_attachments')->first();
        $reply = DB::connection('legacy')->table('ticket_replies')->first();
        $this->assertSame($ticket, $attachment->ticketid);
        $this->assertSame($reply->id, $attachment->replyid);
        $this->assertSame('Private ticket proof', File::get($this->uploadRoot.'/attachments/tickets/'.$ticket.'/'.$attachment->file_name));
        $this->get('/download/file/ticket/'.$attachment->id)->assertOk()->assertDownload($attachment->file_name);
        $this->delete('/admin/tickets/ticket/'.$ticket.'/attachments/'.$attachment->id)->assertRedirect();
        $this->assertDatabaseCount('ticket_attachments', 0, 'legacy');
        $this->assertFileDoesNotExist($this->uploadRoot.'/attachments/tickets/'.$ticket.'/'.$attachment->file_name);
        $this->assertCount(1, File::allFiles($this->uploadRoot.'/attachment-trash/tickets/'.$ticket));
    }

    public function test_ticket_reply_rejects_disallowed_or_excess_attachments_without_saving_reply(): void
    {
        $staff = $this->staff(admin: true);
        $ticket = $this->ticket('Limit attachments', 1);
        DB::connection('legacy')->table('tickets_status')->insert(['ticketstatusid' => 1, 'name' => 'Open']);
        DB::connection('legacy')->table('options')->insert([
            ['name' => 'maximum_allowed_ticket_attachments', 'value' => '1'],
            ['name' => 'ticket_attachments_file_extensions', 'value' => '.pdf'],
        ]);
        config(['legacy.database.writes_enabled' => true, 'legacy.database.read_only' => false,
            'legacy.support.ticket_replies_enabled' => true, 'legacy.support.ticket_attachments_enabled' => true]);
        $form = $this->actingAs($staff, 'staff')->get('/admin/tickets/ticket/'.$ticket)->assertOk();
        $data = ['message' => 'A reply', 'status' => 1, 'no_email_ack' => '1',
            'submission_token' => $form->viewData('replyToken')];

        $this->post('/admin/tickets/ticket/'.$ticket.'/replies', $data + [
            'attachments' => [UploadedFile::fake()->createWithContent('proof.txt', 'Blocked')],
        ])->assertSessionHasErrors('attachments.0');
        $this->post('/admin/tickets/ticket/'.$ticket.'/replies', $data + [
            'attachments' => [UploadedFile::fake()->create('one.pdf', 1, 'application/pdf'),
                UploadedFile::fake()->create('two.pdf', 1, 'application/pdf')],
        ])->assertSessionHasErrors('attachments');
        $this->assertDatabaseCount('ticket_replies', 0, 'legacy');
        $this->assertSame([], Storage::disk('local')->allFiles('attachments/tickets/'.$ticket));
    }

    public function test_ticket_attachment_transaction_failure_removes_private_file(): void
    {
        $staff = $this->staff(admin: true);
        $ticket = $this->ticket('Rollback attachment', 1);
        DB::connection('legacy')->table('tickets_status')->insert(['ticketstatusid' => 1, 'name' => 'Open']);
        DB::connection('legacy')->table('options')->insert([
            ['name' => 'maximum_allowed_ticket_attachments', 'value' => '1'],
            ['name' => 'ticket_attachments_file_extensions', 'value' => '.txt'],
        ]);
        config(['legacy.database.writes_enabled' => true, 'legacy.database.read_only' => false,
            'legacy.support.ticket_replies_enabled' => true, 'legacy.support.ticket_attachments_enabled' => true]);
        $form = $this->actingAs($staff, 'staff')->get('/admin/tickets/ticket/'.$ticket)->assertOk();
        Schema::connection('legacy')->drop('ticket_attachments');

        $this->post('/admin/tickets/ticket/'.$ticket.'/replies', [
            'message' => 'Rollback', 'status' => 1, 'no_email_ack' => '1',
            'submission_token' => $form->viewData('replyToken'),
            'attachments' => [UploadedFile::fake()->createWithContent('proof.txt', 'Temporary')],
        ])->assertInternalServerError();
        $this->assertDatabaseCount('ticket_replies', 0, 'legacy');
        $this->assertSame([], Storage::disk('local')->allFiles('attachments/tickets/'.$ticket));
    }

    public function test_ticket_attachment_flag_and_department_delete_permission_are_enforced(): void
    {
        $staff = $this->staff();
        $visible = $this->ticket('Visible attachment', 1);
        $hidden = $this->ticket('Hidden attachment', 2);
        DB::connection('legacy')->table('tickets_status')->insert(['ticketstatusid' => 1, 'name' => 'Open']);
        DB::connection('legacy')->table('options')->insert([
            ['name' => 'staff_access_only_assigned_departments', 'value' => '1'],
            ['name' => 'maximum_allowed_ticket_attachments', 'value' => '1'],
            ['name' => 'ticket_attachments_file_extensions', 'value' => '.txt'],
            ['name' => 'allow_non_admin_staff_to_delete_ticket_attachments', 'value' => '0'],
        ]);
        DB::connection('legacy')->table('staff_departments')->insert(['staffid' => $staff->getKey(), 'departmentid' => 1]);
        File::makeDirectory($this->uploadRoot.'/attachments/tickets/'.$visible, 0700, true);
        File::put($this->uploadRoot.'/attachments/tickets/'.$visible.'/proof.txt', 'Private');
        $attachment = $this->attachment($visible, 'proof.txt');
        $otherAttachment = $this->attachment($hidden, 'proof.txt');
        config(['legacy.database.writes_enabled' => true, 'legacy.database.read_only' => false,
            'legacy.support.ticket_replies_enabled' => true]);
        $form = $this->actingAs($staff, 'staff')->get('/admin/tickets/ticket/'.$visible)
            ->assertOk()->assertDontSee('Delete attachment');
        $this->post('/admin/tickets/ticket/'.$visible.'/replies', [
            'message' => 'No upload', 'status' => 1, 'no_email_ack' => '1',
            'submission_token' => $form->viewData('replyToken'),
            'attachments' => [UploadedFile::fake()->createWithContent('new.txt', 'Blocked')],
        ])->assertServiceUnavailable();
        $this->delete('/admin/tickets/ticket/'.$visible.'/attachments/'.$attachment)->assertServiceUnavailable();

        config(['legacy.support.ticket_attachments_enabled' => true]);
        $this->delete('/admin/tickets/ticket/'.$visible.'/attachments/'.$attachment)->assertForbidden();
        DB::connection('legacy')->table('options')->where('name', 'allow_non_admin_staff_to_delete_ticket_attachments')
            ->update(['value' => '1']);
        $this->delete('/admin/tickets/ticket/'.$hidden.'/attachments/'.$otherAttachment)->assertForbidden();
        $this->delete('/admin/tickets/ticket/'.$visible.'/attachments/'.$otherAttachment)->assertNotFound();
        $this->delete('/admin/tickets/ticket/'.$visible.'/attachments/'.$attachment)->assertRedirect();
        $this->assertDatabaseHas('ticket_attachments', ['id' => $otherAttachment], 'legacy');
    }

    public function test_merged_child_cannot_receive_a_new_staff_reply(): void
    {
        $staff = $this->staff(admin: true);
        $primary = $this->ticket('Primary', 1);
        $child = $this->ticket('Merged', 1);
        DB::connection('legacy')->table('tickets')->where('ticketid', $child)->update(['merged_ticket_id' => $primary]);
        DB::connection('legacy')->table('tickets_status')->insert(['ticketstatusid' => 1, 'name' => 'Open']);
        config(['legacy.database.writes_enabled' => true, 'legacy.database.read_only' => false,
            'legacy.support.ticket_replies_enabled' => true]);
        $this->actingAs($staff, 'staff')->get('/admin/tickets/ticket/'.$child)->assertOk()->assertDontSee('Save reply without email');
        $this->post('/admin/tickets/ticket/'.$child.'/replies', [
            'message' => 'No', 'status' => 1, 'no_email_ack' => '1', 'submission_token' => (string) Str::uuid(),
        ])->assertStatus(419);
        $this->assertSame(0, DB::connection('legacy')->table('ticket_replies')->count());
    }

    public function test_ticket_creation_requires_cutover_and_department_access(): void
    {
        $staff = $this->staff();
        DB::connection('legacy')->table('departments')->insert([
            ['departmentid' => 1, 'name' => 'Support'],
            ['departmentid' => 2, 'name' => 'Private'],
        ]);
        DB::connection('legacy')->table('tickets_priorities')->insert(['priorityid' => 1, 'name' => 'Normal']);
        DB::connection('legacy')->table('tickets_status')->insert(['ticketstatusid' => 1, 'name' => 'Open']);
        DB::connection('legacy')->table('options')->insert(['name' => 'staff_access_only_assigned_departments', 'value' => '1']);
        DB::connection('legacy')->table('staff_departments')->insert(['staffid' => $staff->getKey(), 'departmentid' => 1]);
        config(['legacy.database.writes_enabled' => true, 'legacy.database.read_only' => false,
            'legacy.support.ticket_creation_enabled' => false]);
        $this->actingAs($staff, 'staff')->get('/admin/tickets/add')->assertServiceUnavailable();
        config(['legacy.support.ticket_creation_enabled' => true]);
        $form = $this->get('/admin/tickets/add')->assertOk()->assertSee('Create ticket without email');
        $data = [
            'name' => 'Guest', 'email' => 'guest@example.test', 'department' => 1,
            'priority' => 1, 'subject' => 'Need assistance',
            'message' => 'Hello <strong>team</strong><script>alert(1)</script>',
            'no_email_ack' => '1', 'submission_token' => $form->viewData('token'),
        ];
        $this->post('/admin/tickets/add', array_replace($data, ['department' => 2]))->assertForbidden();
        $this->post('/admin/tickets/add', array_replace($data, ['no_email_ack' => '0']))
            ->assertSessionHasErrors('no_email_ack');
        $this->assertSame(0, DB::connection('legacy')->table('tickets')->count());
        $this->post('/admin/tickets/add', $data)->assertSessionHasNoErrors()->assertRedirect();
        $ticket = DB::connection('legacy')->table('tickets')->first();
        $this->assertSame('guest@example.test', $ticket->email);
        $this->assertSame('Need assistance', $ticket->subject);
        $this->assertSame(0, $ticket->userid);
        $this->assertSame(1, $ticket->status);
        $this->assertStringContainsString('<strong>team</strong>', $ticket->message);
        $this->assertStringNotContainsString('<script>', $ticket->message);
        $this->assertSame(1, DB::connection('legacy')->table('activity_log')->count());
        $this->post('/admin/tickets/add', $data)->assertStatus(419);
        $this->assertSame(1, DB::connection('legacy')->table('tickets')->count());
    }

    public function test_ticket_creation_can_bind_a_customer_contact(): void
    {
        $staff = $this->staff(admin: true);
        DB::connection('legacy')->table('departments')->insert(['departmentid' => 1, 'name' => 'Support']);
        DB::connection('legacy')->table('tickets_priorities')->insert(['priorityid' => 1, 'name' => 'Normal']);
        DB::connection('legacy')->table('tickets_status')->insert(['ticketstatusid' => 1, 'name' => 'Open']);
        DB::connection('legacy')->table('clients')->insert(['userid' => 8, 'company' => 'Acme']);
        DB::connection('legacy')->table('contacts')->insert([
            'id' => 5, 'userid' => 8, 'firstname' => 'Ada', 'lastname' => 'Tan', 'email' => 'ada@example.test',
        ]);
        config(['legacy.database.writes_enabled' => true, 'legacy.database.read_only' => false,
            'legacy.support.ticket_creation_enabled' => true]);
        $form = $this->actingAs($staff, 'staff')->get('/admin/tickets/add')->assertOk()->assertSee('Ada Tan');
        $this->post('/admin/tickets/add', [
            'contact_id' => 5, 'department' => 1, 'priority' => 1,
            'subject' => 'Customer request', 'message' => 'Please help',
            'no_email_ack' => '1', 'submission_token' => $form->viewData('token'),
        ])->assertSessionHasNoErrors()->assertRedirect();
        $ticket = DB::connection('legacy')->table('tickets')->first();
        $this->assertSame(8, $ticket->userid);
        $this->assertSame(5, $ticket->contactid);
        $this->assertSame('ada@example.test', $ticket->email);
    }

    public function test_ticket_creation_saves_initial_attachment_in_private_laravel_storage(): void
    {
        $staff = $this->staff(admin: true);
        DB::connection('legacy')->table('departments')->insert(['departmentid' => 1, 'name' => 'Support']);
        DB::connection('legacy')->table('tickets_priorities')->insert(['priorityid' => 1, 'name' => 'Normal']);
        DB::connection('legacy')->table('tickets_status')->insert(['ticketstatusid' => 1, 'name' => 'Open']);
        DB::connection('legacy')->table('options')->insert([
            ['name' => 'maximum_allowed_ticket_attachments', 'value' => '2'],
            ['name' => 'ticket_attachments_file_extensions', 'value' => '.txt,.pdf'],
        ]);
        config(['legacy.database.writes_enabled' => true, 'legacy.database.read_only' => false,
            'legacy.support.ticket_creation_enabled' => true, 'legacy.support.ticket_attachments_enabled' => true]);
        $form = $this->actingAs($staff, 'staff')->get('/admin/tickets/add')->assertOk()
            ->assertSee('Attachments (up to 2');

        $this->post('/admin/tickets/add', [
            'name' => 'Guest', 'email' => 'guest@example.test', 'department' => 1,
            'priority' => 1, 'subject' => 'Initial file', 'message' => 'Please review',
            'no_email_ack' => '1', 'submission_token' => $form->viewData('token'),
            'attachments' => [UploadedFile::fake()->createWithContent('proof.txt', 'Initial proof')],
        ])->assertSessionHasNoErrors()->assertRedirect();

        $ticket = DB::connection('legacy')->table('tickets')->first();
        $attachment = DB::connection('legacy')->table('ticket_attachments')->first();
        $this->assertSame($ticket->ticketid, $attachment->ticketid);
        $this->assertNull($attachment->replyid);
        $this->assertSame('Initial proof', File::get($this->uploadRoot.'/attachments/tickets/'.$ticket->ticketid.'/'.$attachment->file_name));
        $this->get('/download/file/ticket/'.$attachment->id)->assertOk()->assertDownload($attachment->file_name);
    }

    public function test_initial_ticket_attachment_is_gated_and_rejected_before_ticket_creation(): void
    {
        $staff = $this->staff(admin: true);
        DB::connection('legacy')->table('departments')->insert(['departmentid' => 1, 'name' => 'Support']);
        DB::connection('legacy')->table('tickets_priorities')->insert(['priorityid' => 1, 'name' => 'Normal']);
        DB::connection('legacy')->table('tickets_status')->insert(['ticketstatusid' => 1, 'name' => 'Open']);
        DB::connection('legacy')->table('options')->insert([
            ['name' => 'maximum_allowed_ticket_attachments', 'value' => '1'],
            ['name' => 'ticket_attachments_file_extensions', 'value' => '.pdf'],
        ]);
        config(['legacy.database.writes_enabled' => true, 'legacy.database.read_only' => false,
            'legacy.support.ticket_creation_enabled' => true]);
        $form = $this->actingAs($staff, 'staff')->get('/admin/tickets/add')->assertOk()
            ->assertDontSee('Attachments (up to');
        $data = [
            'name' => 'Guest', 'email' => 'guest@example.test', 'department' => 1,
            'priority' => 1, 'subject' => 'Blocked file', 'message' => 'Please review',
            'no_email_ack' => '1', 'submission_token' => $form->viewData('token'),
        ];
        $this->post('/admin/tickets/add', $data + [
            'attachments' => [UploadedFile::fake()->createWithContent('proof.txt', 'Blocked')],
        ])->assertServiceUnavailable();

        config(['legacy.support.ticket_attachments_enabled' => true]);
        $this->post('/admin/tickets/add', $data + [
            'attachments' => [UploadedFile::fake()->createWithContent('proof.txt', 'Blocked')],
        ])->assertSessionHasErrors('attachments.0');
        $this->post('/admin/tickets/add', $data + [
            'attachments' => [UploadedFile::fake()->create('one.pdf', 1, 'application/pdf'),
                UploadedFile::fake()->create('two.pdf', 1, 'application/pdf')],
        ])->assertSessionHasErrors('attachments');
        $this->assertDatabaseCount('tickets', 0, 'legacy');
        $this->assertSame([], Storage::disk('local')->allFiles('attachments/tickets'));
    }

    public function test_initial_ticket_attachment_failure_rolls_back_ticket_and_removes_file(): void
    {
        $staff = $this->staff(admin: true);
        DB::connection('legacy')->table('departments')->insert(['departmentid' => 1, 'name' => 'Support']);
        DB::connection('legacy')->table('tickets_priorities')->insert(['priorityid' => 1, 'name' => 'Normal']);
        DB::connection('legacy')->table('tickets_status')->insert(['ticketstatusid' => 1, 'name' => 'Open']);
        DB::connection('legacy')->table('options')->insert([
            ['name' => 'maximum_allowed_ticket_attachments', 'value' => '1'],
            ['name' => 'ticket_attachments_file_extensions', 'value' => '.txt'],
        ]);
        config(['legacy.database.writes_enabled' => true, 'legacy.database.read_only' => false,
            'legacy.support.ticket_creation_enabled' => true, 'legacy.support.ticket_attachments_enabled' => true]);
        $form = $this->actingAs($staff, 'staff')->get('/admin/tickets/add')->assertOk();
        Schema::connection('legacy')->drop('ticket_attachments');

        $this->post('/admin/tickets/add', [
            'name' => 'Guest', 'email' => 'guest@example.test', 'department' => 1,
            'priority' => 1, 'subject' => 'Rollback file', 'message' => 'Please review',
            'no_email_ack' => '1', 'submission_token' => $form->viewData('token'),
            'attachments' => [UploadedFile::fake()->createWithContent('proof.txt', 'Temporary')],
        ])->assertInternalServerError();
        $this->assertDatabaseCount('tickets', 0, 'legacy');
        $this->assertSame([], Storage::disk('local')->allFiles('attachments/tickets'));
    }

    protected function tearDown(): void
    {
        if ($this->uploadRoot !== null) {
            File::deleteDirectory($this->uploadRoot);
        }

        parent::tearDown();
    }

    private function staff(bool $admin = false, bool $nonStaff = false): Staff
    {
        $id = DB::connection('legacy')->table('staff')->insertGetId([
            'firstname' => 'Staff', 'lastname' => 'Member', 'email' => 'staff@example.test',
            'password' => 'unused', 'admin' => $admin, 'is_not_staff' => $nonStaff,
        ]);

        return Staff::query()->findOrFail($id);
    }

    private function staffWithEmail(string $email): Staff
    {
        $id = DB::connection('legacy')->table('staff')->insertGetId([
            'firstname' => 'Other', 'lastname' => 'Staff', 'email' => $email,
            'password' => 'unused', 'admin' => false, 'is_not_staff' => false,
        ]);

        return Staff::query()->findOrFail($id);
    }

    private function ticket(string $subject, int $department): int
    {
        return DB::connection('legacy')->table('tickets')->insertGetId([
            'subject' => $subject, 'department' => $department, 'status' => 1,
            'priority' => 1, 'date' => '2026-09-01 10:00:00', 'message' => $subject,
        ]);
    }

    private function attachment(int $ticket, string $name): int
    {
        return DB::connection('legacy')->table('ticket_attachments')->insertGetId([
            'ticketid' => $ticket, 'file_name' => $name, 'dateadded' => '2026-09-01 10:00:00',
        ]);
    }
}
