<?php

namespace Tests\Feature;

use App\Models\Contact;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

final class ClientTicketPortalTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.connections.legacy' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => 'tbl']]);
        config(['legacy.database.writes_enabled' => false, 'legacy.database.read_only' => true,
            'legacy.support.client_ticket_replies_enabled' => false,
            'legacy.support.client_ticket_creation_enabled' => false,
            'legacy.support.ticket_attachments_enabled' => false]);
        config(['filesystems.disks.local.root' => storage_path('framework/testing/client-tickets-'.Str::random(10))]);
        Storage::forgetDisk('local');
        DB::purge('legacy');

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
        Schema::connection('legacy')->create('options', function (Blueprint $table): void {
            $table->string('name')->primary();
            $table->string('value');
        });
        Schema::connection('legacy')->create('tickets', function (Blueprint $table): void {
            $table->increments('ticketid');
            $table->unsignedInteger('userid');
            $table->unsignedInteger('contactid');
            $table->unsignedInteger('department')->default(1);
            $table->unsignedInteger('priority')->default(1);
            $table->unsignedInteger('status')->default(1);
            $table->string('subject');
            $table->text('message');
            $table->string('ticketkey')->nullable();
            $table->unsignedInteger('project_id')->default(0);
            $table->unsignedInteger('service')->nullable();
            $table->unsignedInteger('assigned')->default(0);
            $table->string('name')->nullable();
            $table->string('email')->nullable();
            $table->dateTime('date');
            $table->dateTime('lastreply')->nullable();
            $table->unsignedInteger('merged_ticket_id')->nullable();
            $table->boolean('adminread')->default(false);
            $table->boolean('clientread')->default(false);
        });
        Schema::connection('legacy')->create('ticket_replies', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('ticketid');
            $table->unsignedInteger('userid');
            $table->unsignedInteger('contactid');
            $table->unsignedInteger('admin')->nullable();
            $table->dateTime('date');
            $table->text('message');
        });
        Schema::connection('legacy')->create('ticket_attachments', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('ticketid');
            $table->unsignedInteger('replyid')->nullable();
            $table->string('file_name');
            $table->string('filetype')->nullable();
            $table->dateTime('dateadded')->nullable();
        });
        foreach (['tickets_status' => ['ticketstatusid', true], 'tickets_priorities' => ['priorityid', false], 'departments' => ['departmentid', false]] as $name => [$key, $hasOrder]) {
            Schema::connection('legacy')->create($name, function (Blueprint $table) use ($key, $hasOrder, $name): void {
                $table->increments($key);
                $table->string('name');
                if ($name === 'departments') {
                    $table->boolean('hidefromclient')->default(false);
                }
                if ($hasOrder) {
                    $table->unsignedInteger('statusorder')->default(1);
                }
            });
        }
        Schema::connection('legacy')->create('activity_log', function (Blueprint $table): void {
            $table->increments('id');
            $table->text('description');
            $table->string('staffid');
            $table->dateTime('date');
        });
        Schema::connection('legacy')->create('projects', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('clientid');
            $table->string('name');
        });
        Schema::connection('legacy')->create('services', function (Blueprint $table): void {
            $table->increments('serviceid');
            $table->string('name');
        });
        Schema::connection('legacy')->create('customfields', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('fieldto');
            $table->string('name')->default('Field');
            $table->string('type')->default('input');
            $table->text('options')->nullable();
            $table->text('default_value')->nullable();
            $table->integer('field_order')->default(0);
            $table->boolean('only_admin')->default(false);
            $table->boolean('disalow_client_to_edit')->default(false);
            $table->boolean('active')->default(true);
            $table->boolean('show_on_client_portal')->default(false);
            $table->boolean('required')->default(false);
        });
        Schema::connection('legacy')->create('customfieldsvalues', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('relid');
            $table->unsignedInteger('fieldid');
            $table->string('fieldto');
            $table->text('value');
        });
        DB::connection('legacy')->table('tickets_status')->insert(['ticketstatusid' => 1, 'name' => 'Open', 'statusorder' => 1]);
        DB::connection('legacy')->table('tickets_status')->insert(['ticketstatusid' => 2, 'name' => 'In Progress', 'statusorder' => 2]);
        DB::connection('legacy')->table('tickets_priorities')->insert(['priorityid' => 1, 'name' => 'Medium']);
        DB::connection('legacy')->table('departments')->insert(['departmentid' => 1, 'name' => 'Support']);
    }

    public function test_guest_redirects_and_support_permission_is_required(): void
    {
        $this->get('/clients/tickets')->assertRedirect();
        $contact = $this->contact(10, false);
        $ticket = $this->ticket(10, (int) $contact->getKey(), 'No permission');
        $this->actingAs($contact, 'client')->get('/clients/tickets')->assertForbidden();
        $this->get('/clients/ticket/'.$ticket)->assertForbidden();
    }

    public function test_customer_and_contact_scope_apply_to_list_detail_and_download(): void
    {
        $contact = $this->contact(10);
        $otherContact = $this->contact(10);
        $own = $this->ticket(10, (int) $contact->getKey(), 'Own ticket');
        $colleague = $this->ticket(10, (int) $otherContact->getKey(), 'Colleague ticket');
        $foreign = $this->ticket(20, 99, 'Foreign ticket');
        DB::connection('legacy')->table('options')->insert(['name' => 'only_show_contact_tickets', 'value' => '1']);
        $this->actingAs($contact, 'client')->get('/clients/tickets')->assertOk()
            ->assertSee('Own ticket')->assertDontSee('Colleague ticket')->assertDontSee('Foreign ticket');
        $this->get('/clients/ticket/'.$own)->assertOk();
        $this->get('/clients/ticket/'.$colleague)->assertNotFound();
        $this->get('/clients/ticket/'.$foreign)->assertNotFound();

        DB::connection('legacy')->table('ticket_attachments')->insert([
            'id' => 1, 'ticketid' => $foreign, 'file_name' => 'private.txt', 'dateadded' => now(),
        ]);
        Storage::disk('local')->put('attachments/tickets/'.$foreign.'/private.txt', 'private');
        $this->get('/clients/ticket/'.$foreign.'/attachments/1/download')->assertNotFound();
        DB::connection('legacy')->table('options')->where('name', 'only_show_contact_tickets')->update(['value' => '0']);
        $this->get('/clients/ticket/'.$colleague)->assertOk();
        $this->get('/clients/ticket/'.$foreign.'/attachments/1/download')->assertNotFound();
    }

    public function test_ticket_content_is_sanitized(): void
    {
        $contact = $this->contact(10);
        $ticket = $this->ticket(10, (int) $contact->getKey(), 'XSS ticket', '<strong>Hello</strong><script>alert(1)</script>');
        DB::connection('legacy')->table('ticket_replies')->insert([
            'ticketid' => $ticket, 'userid' => 10, 'contactid' => $contact->getKey(),
            'date' => now(), 'message' => '<b>Reply</b><script>alert(2)</script>',
        ]);
        $this->actingAs($contact, 'client')->get('/clients/ticket/'.$ticket)->assertOk()
            ->assertSee('<strong>Hello</strong>', false)->assertSee('<b>Reply</b>', false)
            ->assertDontSee('<script>', false)->assertDontSee('Internal notes');
    }

    public function test_reply_requires_cutover_acknowledgement_token_and_preserves_in_progress_status(): void
    {
        $contact = $this->contact(10);
        $ticket = $this->ticket(10, (int) $contact->getKey(), 'Reply ticket', 'Initial', 2);
        $this->actingAs($contact, 'client')->post('/clients/ticket/'.$ticket.'/replies', ['message' => 'Hello'])->assertServiceUnavailable();
        config(['legacy.database.writes_enabled' => true, 'legacy.database.read_only' => false,
            'legacy.support.client_ticket_replies_enabled' => true]);
        $this->get('/clients/ticket/'.$ticket)->assertOk();
        $token = session('client_ticket_reply_token.'.$ticket);
        $this->post('/clients/ticket/'.$ticket.'/replies', ['message' => 'Hello', 'submission_token' => $token])
            ->assertSessionHasErrors('no_email_ack');
        $this->post('/clients/ticket/'.$ticket.'/replies', [
            'message' => '<script>alert(1)</script> Hello', 'submission_token' => $token, 'no_email_ack' => '1',
        ])->assertRedirect('/clients/ticket/'.$ticket);
        $reply = DB::connection('legacy')->table('ticket_replies')->first();
        $this->assertSame((int) $contact->getKey(), (int) $reply->contactid);
        $this->assertStringNotContainsString('<script>', $reply->message);
        $this->assertSame(2, (int) DB::connection('legacy')->table('tickets')->value('status'));
        $this->assertSame(1, DB::connection('legacy')->table('ticket_replies')->count());
    }

    public function test_customer_ticket_creation_is_gated_scoped_and_replay_resistant(): void
    {
        $this->get('/clients/open_ticket')->assertRedirect();
        $this->post('/clients/open_ticket', $this->createPayload('invalid'))->assertRedirect();
        $contact = $this->contact(10);
        $this->actingAs($contact, 'client')->get('/clients/open_ticket')->assertServiceUnavailable();
        $this->post('/clients/open_ticket', $this->createPayload('invalid'))->assertServiceUnavailable();

        config(['legacy.database.writes_enabled' => true, 'legacy.database.read_only' => false,
            'legacy.support.client_ticket_creation_enabled' => true]);
        $this->get('/clients/open_ticket')->assertOk()->assertSee('Submit ticket');
        $token = session('client_ticket_create_token');
        $this->post('/clients/open_ticket', $this->createPayload($token, ['no_email_ack' => null]))
            ->assertSessionHasErrors('no_email_ack');

        DB::connection('legacy')->table('departments')->insert(['departmentid' => 2, 'name' => 'Private', 'hidefromclient' => 1]);
        $this->post('/clients/open_ticket', $this->createPayload($token, ['department' => 2]))
            ->assertSessionHasErrors('department');
        $this->post('/clients/open_ticket', $this->createPayload($token, ['userid' => 20, 'contactid' => 999]))
            ->assertRedirect();
        $ticket = DB::connection('legacy')->table('tickets')->first();
        $this->assertSame(10, (int) $ticket->userid);
        $this->assertSame((int) $contact->getKey(), (int) $ticket->contactid);
        $this->assertSame(32, strlen($ticket->ticketkey));
        $this->assertStringNotContainsString('<script>', $ticket->message);
        $this->assertSame(1, DB::connection('legacy')->table('activity_log')->count());
        $this->post('/clients/open_ticket', $this->createPayload($token))->assertStatus(419);
        $this->assertSame(1, DB::connection('legacy')->table('tickets')->count());
    }

    public function test_customer_ticket_creation_requires_active_support_contact(): void
    {
        $contact = $this->contact(10, false);
        config(['legacy.database.writes_enabled' => true, 'legacy.database.read_only' => false,
            'legacy.support.client_ticket_creation_enabled' => true]);
        $this->actingAs($contact, 'client')->get('/clients/open_ticket')->assertForbidden();
        $this->post('/clients/open_ticket', $this->createPayload((string) Str::uuid()))->assertForbidden();
        DB::connection('legacy')->table('contact_permissions')->insert(['userid' => $contact->getKey(), 'permission_id' => 5]);
        DB::connection('legacy')->table('contacts')->where('id', $contact->getKey())->update(['active' => 0]);
        $contact->refresh();
        $this->get('/clients/open_ticket')->assertForbidden();
        $this->assertSame(0, DB::connection('legacy')->table('tickets')->count());
    }

    public function test_customer_ticket_project_and_required_custom_fields_are_checked(): void
    {
        $contact = $this->contact(10);
        config(['legacy.database.writes_enabled' => true, 'legacy.database.read_only' => false,
            'legacy.support.client_ticket_creation_enabled' => true]);
        DB::connection('legacy')->table('projects')->insert([
            ['id' => 1, 'clientid' => 10, 'name' => 'Own project'],
            ['id' => 2, 'clientid' => 20, 'name' => 'Foreign project'],
        ]);
        $this->actingAs($contact, 'client')->get('/clients/open_ticket')->assertOk()->assertDontSee('Own project');
        $token = session('client_ticket_create_token');
        $this->post('/clients/open_ticket', $this->createPayload($token, ['project_id' => 2]))
            ->assertSessionHasErrors('project_id');
        $this->post('/clients/open_ticket', $this->createPayload($token, ['project_id' => 1]))->assertForbidden();
        DB::connection('legacy')->table('contact_permissions')->insert(['userid' => $contact->getKey(), 'permission_id' => 6]);
        $this->get('/clients/open_ticket')->assertOk()->assertSee('Own project')->assertDontSee('Foreign project');
        $token = session('client_ticket_create_token');
        $this->post('/clients/open_ticket', $this->createPayload($token, ['project_id' => 1]))->assertRedirect();
        $this->assertSame(1, (int) DB::connection('legacy')->table('tickets')->value('project_id'));

        DB::connection('legacy')->table('customfields')->insert([
            'id' => 7, 'name' => 'Booking reference', 'type' => 'input', 'fieldto' => 'tickets',
            'active' => 1, 'show_on_client_portal' => 1, 'required' => 1,
        ]);
        $this->get('/clients/open_ticket')->assertOk()->assertSee('Booking reference');
        $token = session('client_ticket_create_token');
        $this->post('/clients/open_ticket', $this->createPayload($token))
            ->assertSessionHasErrors('custom_fields.tickets.7');
        $this->post('/clients/open_ticket', $this->createPayload($token, [
            'custom_fields' => ['tickets' => [7 => 'ABC-123']],
        ]))->assertRedirect();
        $this->assertDatabaseHas('customfieldsvalues', ['relid' => 2, 'fieldid' => 7, 'fieldto' => 'tickets', 'value' => 'ABC-123'], 'legacy');
        $this->get('/clients/ticket/2')->assertOk()->assertSee('Booking reference')->assertSee('ABC-123');
    }

    public function test_customer_ticket_attachment_uses_private_storage_and_extension_policy(): void
    {
        $contact = $this->contact(10);
        config(['legacy.database.writes_enabled' => true, 'legacy.database.read_only' => false,
            'legacy.support.client_ticket_creation_enabled' => true]);
        DB::connection('legacy')->table('options')->insert([
            ['name' => 'maximum_allowed_ticket_attachments', 'value' => '2'],
            ['name' => 'ticket_attachments_file_extensions', 'value' => '.pdf'],
        ]);
        $this->actingAs($contact, 'client')->get('/clients/open_ticket')->assertOk();
        $token = session('client_ticket_create_token');
        $this->post('/clients/open_ticket', $this->createPayload($token, [
            'attachments' => [UploadedFile::fake()->create('file.pdf', 10, 'application/pdf')],
        ]))->assertServiceUnavailable();
        config(['legacy.support.ticket_attachments_enabled' => true]);
        $this->post('/clients/open_ticket', $this->createPayload($token, [
            'attachments' => [UploadedFile::fake()->create('file.txt', 10, 'text/plain')],
        ]))->assertSessionHasErrors('attachments.0');
        $this->post('/clients/open_ticket', $this->createPayload($token, [
            'attachments' => [UploadedFile::fake()->create('file.pdf', 10, 'application/pdf')],
        ]))->assertRedirect();
        $ticketId = (int) DB::connection('legacy')->table('tickets')->value('ticketid');
        $attachment = DB::connection('legacy')->table('ticket_attachments')->first();
        $this->assertNull($attachment->replyid);
        $this->assertTrue(Storage::disk('local')->exists('attachments/tickets/'.$ticketId.'/'.$attachment->file_name));
    }

    public function test_customer_ticket_custom_field_choices_dates_links_and_visibility_are_preserved(): void
    {
        $contact = $this->contact(10);
        config(['legacy.database.writes_enabled' => true, 'legacy.database.read_only' => false,
            'legacy.support.client_ticket_creation_enabled' => true]);
        foreach ([
            [1, 'Destination', 'select', 'Kuala Lumpur,Penang', 1, 0, 1],
            [2, 'Facilities', 'checkbox', 'WiFi,Parking', 1, 0, 1],
            [3, 'Details', 'textarea', null, 0, 0, 1],
            [4, 'Visit time', 'date_picker_time', null, 0, 0, 1],
            [5, 'Reference link', 'link', null, 0, 0, 1],
            [6, 'Admin secret', 'input', null, 0, 1, 1],
            [7, 'Hidden field', 'input', null, 0, 0, 0],
        ] as [$id, $name, $type, $options, $required, $onlyAdmin, $visible]) {
            DB::connection('legacy')->table('customfields')->insert([
                'id' => $id, 'fieldto' => 'tickets', 'name' => $name, 'type' => $type,
                'options' => $options, 'required' => $required, 'only_admin' => $onlyAdmin,
                'show_on_client_portal' => $visible,
            ]);
        }
        $this->actingAs($contact, 'client')->get('/clients/open_ticket')->assertOk()
            ->assertSee('Destination')->assertSee('Facilities')->assertDontSee('Admin secret')->assertDontSee('Hidden field');
        $token = session('client_ticket_create_token');
        $fields = [1 => 'Kuala Lumpur', 2 => ['WiFi', 'Parking'], 3 => '<script>alert(1)</script>Notes',
            4 => '2026-09-28T15:30', 5 => ['url' => 'https://example.test/', 'title' => '<b>Reference</b>']];
        $this->post('/clients/open_ticket', $this->createPayload($token, [
            'custom_fields' => ['tickets' => array_replace($fields, [1 => 'Unknown'])],
        ]))->assertSessionHasErrors('custom_fields.tickets.1');
        $this->post('/clients/open_ticket', $this->createPayload($token, [
            'custom_fields' => ['tickets' => array_replace($fields, [6 => 'secret'])],
        ]))->assertSessionHasErrors('custom_fields.tickets');
        $this->post('/clients/open_ticket', $this->createPayload($token, [
            'custom_fields' => ['tickets' => array_replace($fields, [5 => ['url' => 'javascript:alert(1)']])],
        ]))->assertSessionHasErrors('custom_fields.tickets.5.url');
        $this->post('/clients/open_ticket', $this->createPayload($token, [
            'custom_fields' => ['tickets' => $fields],
        ]))->assertRedirect();
        $values = DB::connection('legacy')->table('customfieldsvalues')->pluck('value', 'fieldid');
        $this->assertSame('Kuala Lumpur', $values[1]);
        $this->assertSame('WiFi, Parking', $values[2]);
        $this->assertStringNotContainsString('<script>', $values[3]);
        $this->assertSame('2026-09-28 15:30:00', $values[4]);
        $this->assertStringContainsString('rel="noopener noreferrer"', $values[5]);
        $this->assertStringNotContainsString('<b>', $values[5]);
        $this->get('/clients/ticket/1')->assertOk()->assertSee('Destination')->assertSee('Kuala Lumpur')
            ->assertSee('href="https://example.test/"', false)
            ->assertDontSee('Admin secret')->assertDontSee('<script>', false);
    }

    public function test_unsupported_or_uneditable_required_ticket_field_fails_closed(): void
    {
        $contact = $this->contact(10);
        config(['legacy.database.writes_enabled' => true, 'legacy.database.read_only' => false,
            'legacy.support.client_ticket_creation_enabled' => true]);
        DB::connection('legacy')->table('customfields')->insert([
            'id' => 1, 'fieldto' => 'tickets', 'name' => 'Unsupported', 'type' => 'file',
            'show_on_client_portal' => 1,
        ]);
        $this->actingAs($contact, 'client')->get('/clients/open_ticket')->assertServiceUnavailable();
        DB::connection('legacy')->table('customfields')->where('id', 1)->update([
            'type' => 'input', 'required' => 1, 'disalow_client_to_edit' => 1,
        ]);
        $this->get('/clients/open_ticket')->assertServiceUnavailable();
        $this->assertSame(0, DB::connection('legacy')->table('tickets')->count());
    }

    /** @param array<string, mixed> $changes */
    private function createPayload(string $token, array $changes = []): array
    {
        return array_replace([
            'subject' => 'Help <script>alert(1)</script>', 'message' => '<script>alert(2)</script> Please help',
            'department' => 1, 'priority' => 1, 'submission_token' => $token, 'no_email_ack' => '1',
        ], $changes);
    }

    private function contact(int $customerId, bool $support = true): Contact
    {
        $id = DB::connection('legacy')->table('contacts')->insertGetId([
            'userid' => $customerId, 'firstname' => 'Customer', 'lastname' => 'Contact',
            'email' => Str::random(8).'@example.test', 'active' => 1, 'is_primary' => 0,
        ]);
        if ($support) {
            DB::connection('legacy')->table('contact_permissions')->insert(['userid' => $id, 'permission_id' => 5]);
        }

        return Contact::query()->findOrFail($id);
    }

    private function ticket(int $customerId, int $contactId, string $subject, string $message = 'Initial', int $status = 1): int
    {
        return DB::connection('legacy')->table('tickets')->insertGetId([
            'userid' => $customerId, 'contactid' => $contactId, 'subject' => $subject,
            'message' => $message, 'status' => $status, 'date' => now()->toDateTimeString(),
        ]);
    }
}
