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
use Illuminate\Support\Str;
use Tests\TestCase;

final class ContractDirectoryTest extends TestCase
{
    private ?string $fileRoot = null;

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.connections.legacy' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => 'tbl']]);
        config(['legacy.contracts.notes_writes_enabled' => false]);
        config(['legacy.contracts.attachment_writes_enabled' => false]);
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
            $table->string('value');
        });
        Schema::connection('legacy')->create('clients', function (Blueprint $table): void {
            $table->increments('userid');
            $table->string('company');
        });
        Schema::connection('legacy')->create('contracts_types', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('name');
        });
        Schema::connection('legacy')->create('projects', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('name');
        });
        Schema::connection('legacy')->create('contracts', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('subject');
            $table->longText('content')->nullable();
            $table->text('description')->nullable();
            $table->unsignedInteger('client');
            $table->date('datestart')->nullable();
            $table->date('dateend')->nullable();
            $table->unsignedInteger('contract_type')->nullable();
            $table->unsignedInteger('project_id')->nullable();
            $table->unsignedInteger('addedfrom');
            $table->dateTime('dateadded');
            $table->decimal('contract_value', 11, 2)->nullable();
            $table->boolean('trash')->default(false);
            $table->boolean('signed')->default(false);
            $table->boolean('marked_as_signed')->default(false);
            $table->string('signature')->nullable();
            $table->boolean('not_visible_to_client')->default(false);
            $table->dateTime('acceptance_date')->nullable();
        });
        Schema::connection('legacy')->create('notes', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('rel_id');
            $table->string('rel_type');
            $table->text('description');
            $table->unsignedInteger('addedfrom');
            $table->dateTime('dateadded');
        });
        Schema::connection('legacy')->create('contract_comments', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('contract_id');
            $table->text('content');
            $table->unsignedInteger('staffid');
            $table->dateTime('dateadded');
        });
        Schema::connection('legacy')->create('contract_renewals', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('contractid');
            $table->date('old_start_date');
            $table->date('new_start_date');
            $table->date('old_end_date')->nullable();
            $table->date('new_end_date')->nullable();
            $table->decimal('old_value', 11, 2)->nullable();
            $table->decimal('new_value', 11, 2)->nullable();
            $table->dateTime('date_renewed');
            $table->string('renewed_by');
        });
        Schema::connection('legacy')->create('files', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('rel_id');
            $table->string('rel_type');
            $table->string('file_name');
            $table->string('external')->nullable();
            $table->string('filetype')->nullable();
            $table->boolean('visible_to_customer')->default(false);
            $table->string('attachment_key')->nullable();
            $table->unsignedInteger('staffid')->default(0);
            $table->unsignedInteger('contact_id')->default(0);
            $table->unsignedInteger('task_comment_id')->default(0);
            $table->dateTime('dateadded');
        });
        DB::connection('legacy')->table('clients')->insert(['userid' => 1, 'company' => 'Acme']);
        DB::connection('legacy')->table('contracts_types')->insert(['id' => 1, 'name' => 'Service']);
    }

    protected function tearDown(): void
    {
        if ($this->fileRoot !== null) {
            File::deleteDirectory($this->fileRoot);
        }

        parent::tearDown();
    }

    public function test_staff_without_contract_permission_is_denied(): void
    {
        $staff = $this->staff();
        $this->actingAs($staff, 'staff')->get('/admin/contracts')->assertForbidden();
    }

    public function test_customer_contract_register_requires_active_contact_and_permission(): void
    {
        $visible = $this->contract('Customer agreement', 1);
        $hidden = $this->contract('Internal agreement', 1);
        DB::connection('legacy')->table('contracts')->where('id', $hidden)->update(['not_visible_to_client' => 1]);
        $trashed = $this->contract('Trashed agreement', 1);
        DB::connection('legacy')->table('contracts')->where('id', $trashed)->update(['trash' => 1]);

        $this->get('/clients/contracts')->assertRedirect();
        $contact = $this->customerContact();
        $this->actingAs($contact, 'client')->get('/clients/contracts')->assertForbidden();
        $this->grantContact($contact);
        $this->get('/clients/contracts')->assertOk()->assertSee('Customer agreement')
            ->assertDontSee('Internal agreement')->assertDontSee('Trashed agreement');
        $this->get('/clients/contract/'.$visible)->assertOk();
        $this->get('/clients/contract/'.$hidden)->assertNotFound();
        $this->get('/clients/contract/'.$trashed)->assertNotFound();
        DB::connection('legacy')->table('contacts')->where('id', $contact->getKey())->update(['active' => 0]);
        $contact->refresh();
        $this->get('/clients/contracts')->assertForbidden();
    }

    public function test_customer_cannot_open_another_company_contract_or_internal_notes(): void
    {
        $contact = $this->customerContact();
        $this->grantContact($contact);
        $contract = $this->contract('Terms', 1, '<p>Safe terms</p><script>alert(1)</script>');
        DB::connection('legacy')->table('notes')->insert([
            'rel_id' => $contract, 'rel_type' => 'contract', 'description' => 'Internal secret',
            'addedfrom' => 1, 'dateadded' => '2026-09-27 12:00:00',
        ]);
        $this->actingAs($contact, 'client')->get('/clients/contract/'.$contract)->assertOk()
            ->assertSee('Safe terms')->assertDontSee('<script>', false)->assertDontSee('Internal secret');
        DB::connection('legacy')->table('contracts')->where('id', $contract)->update(['client' => 2]);
        $this->get('/clients/contract/'.$contract)->assertNotFound();
    }

    public function test_customer_download_requires_shared_metadata_and_private_file(): void
    {
        $contact = $this->customerContact();
        $this->grantContact($contact);
        $contract = $this->contract('Attachment agreement', 1);
        $shared = DB::connection('legacy')->table('files')->insertGetId([
            'rel_id' => $contract, 'rel_type' => 'contract', 'file_name' => 'shared.txt',
            'visible_to_customer' => 1, 'dateadded' => '2026-09-27 12:00:00',
        ]);
        $private = DB::connection('legacy')->table('files')->insertGetId([
            'rel_id' => $contract, 'rel_type' => 'contract', 'file_name' => 'private.txt',
            'visible_to_customer' => 0, 'dateadded' => '2026-09-27 12:00:00',
        ]);
        Storage::disk('local')->put('attachments/contracts/'.$contract.'/shared.txt', 'Shared content');
        Storage::disk('local')->put('attachments/contracts/'.$contract.'/private.txt', 'Secret');
        $this->fileRoot = dirname(Storage::disk('local')->path('attachments/contracts/'.$contract.'/shared.txt'));

        $this->actingAs($contact, 'client')->get('/clients/contract/'.$contract)
            ->assertOk()->assertSee('shared.txt')->assertDontSee('private.txt');
        $this->get('/clients/contract/'.$contract.'/attachments/'.$shared.'/download')->assertOk()
            ->assertDownload('shared.txt')->assertHeader('Cache-Control', 'no-store, private');
        $this->get('/clients/contract/'.$contract.'/attachments/'.$private.'/download')->assertNotFound();
        DB::connection('legacy')->table('contracts')->where('id', $contract)->update(['client' => 2]);
        $this->get('/clients/contract/'.$contract.'/attachments/'.$shared.'/download')->assertNotFound();
    }

    public function test_view_own_staff_cannot_list_or_open_others_contracts(): void
    {
        $staff = $this->staff();
        $this->grant($staff, 'view_own');
        $own = $this->contract('Own contract', $staff->getKey());
        $other = $this->contract('Other private contract', 999);

        $this->actingAs($staff, 'staff')->get('/admin/contracts')->assertOk()
            ->assertSee('Own contract')->assertDontSee('Other private contract');
        $this->get('/admin/contracts/contract/'.$own)->assertOk();
        $this->get('/admin/contracts/contract/'.$other)->assertForbidden();
    }

    public function test_view_staff_can_filter_and_read_sanitized_terms_and_related_history(): void
    {
        $staff = $this->staff();
        $this->grant($staff, 'view');
        $contract = $this->contract('Support agreement', 999, '<p>Valid terms</p><script>alert(1)</script>');
        DB::connection('legacy')->table('contract_comments')->insert([
            'contract_id' => $contract, 'content' => '<img src=x onerror=alert(2)>Hello',
            'staffid' => 999, 'dateadded' => '2026-09-27 12:00:00',
        ]);
        DB::connection('legacy')->table('contract_renewals')->insert([
            'contractid' => $contract, 'old_start_date' => '2025-01-01', 'new_start_date' => '2026-01-01',
            'date_renewed' => '2026-09-27 12:00:00', 'renewed_by' => 'Test User',
        ]);
        DB::connection('legacy')->table('files')->insert([
            'rel_id' => $contract, 'rel_type' => 'contract', 'file_name' => 'terms.pdf',
            'dateadded' => '2026-09-27 12:00:00',
        ]);

        $this->actingAs($staff, 'staff')->get('/admin/contracts?status=active&type=1&q=Support')
            ->assertOk()->assertSee('Support agreement');
        $this->get('/admin/contracts/contract/'.$contract)->assertOk()
            ->assertSee('Valid terms')->assertDontSee('<script>', false)
            ->assertDontSee('<img src=x', false)->assertSee('Test User')->assertSee('terms.pdf');
    }

    public function test_status_and_filter_inputs_are_bounded(): void
    {
        $staff = $this->staff(admin: true);
        $this->actingAs($staff, 'staff')->get('/admin/contracts?status=invalid')
            ->assertSessionHasErrors('status');
    }

    public function test_attachment_download_requires_contract_access_and_canonical_local_path(): void
    {
        $owner = $this->staff();
        $this->grant($owner, 'view_own');
        $other = $this->staff();
        $this->grant($other, 'view_own');
        $contract = $this->contract('With file', $owner->getKey());
        $file = DB::connection('legacy')->table('files')->insertGetId([
            'rel_id' => $contract, 'rel_type' => 'contract', 'file_name' => 'terms.pdf',
            'dateadded' => '2026-09-27 12:00:00',
        ]);
        $this->fileRoot = storage_path('framework/testing/contract-'.Str::random(12));
        File::ensureDirectoryExists($this->fileRoot.'/attachments/contracts/'.$contract);
        File::put($this->fileRoot.'/attachments/contracts/'.$contract.'/terms.pdf', 'Contract file');
        config(['filesystems.disks.local.root' => $this->fileRoot]);
        Storage::forgetDisk('local');

        $this->actingAs($owner, 'staff')->get('/admin/contracts/contract/'.$contract.'/attachments/'.$file.'/download')
            ->assertOk()->assertDownload('terms.pdf');
        $this->actingAs($other, 'staff')->get('/admin/contracts/contract/'.$contract.'/attachments/'.$file.'/download')
            ->assertForbidden();
        DB::connection('legacy')->table('files')->where('id', $file)->update(['file_name' => '../terms.pdf']);
        $this->actingAs($owner, 'staff')->get('/admin/contracts/contract/'.$contract.'/attachments/'.$file.'/download')
            ->assertNotFound();
    }

    public function test_contract_attachment_upload_and_delete_use_laravel_private_storage(): void
    {
        config([
            'legacy.contracts.attachment_writes_enabled' => true,
            'legacy.database.writes_enabled' => true,
            'legacy.database.read_only' => false,
        ]);
        $staff = $this->staff(admin: true);
        $contract = $this->contract('Private file', $staff->getKey());
        $this->fileRoot = storage_path('framework/testing/contract-'.Str::random(12));
        config(['filesystems.disks.local.root' => $this->fileRoot]);
        Storage::forgetDisk('local');

        $this->actingAs($staff, 'staff')->post('/admin/contracts/contract/'.$contract.'/attachments', [
            'file' => UploadedFile::fake()->createWithContent('agreement.txt', 'Private terms'),
        ])->assertRedirectContains('#contract-attachments');
        $attachment = DB::connection('legacy')->table('files')->first();
        $this->assertSame('contract', $attachment->rel_type);
        $this->assertSame($staff->getKey(), $attachment->staffid);
        $this->assertSame('Private terms', File::get($this->fileRoot.'/attachments/contracts/'.$contract.'/'.$attachment->file_name));
        $this->get('/admin/contracts/contract/'.$contract.'/attachments/'.$attachment->id.'/download')
            ->assertOk()->assertDownload($attachment->file_name);

        $this->delete('/admin/contracts/contract/'.$contract.'/attachments/'.$attachment->id)
            ->assertRedirectContains('#contract-attachments');
        $this->assertDatabaseCount('files', 0, 'legacy');
        $this->assertFileDoesNotExist($this->fileRoot.'/attachments/contracts/'.$contract.'/'.$attachment->file_name);
        $this->assertCount(1, File::allFiles($this->fileRoot.'/attachment-trash/contracts/'.$contract));
    }

    public function test_contract_attachment_writes_require_enabled_flag_and_edit_permission(): void
    {
        $staff = $this->staff();
        $this->grant($staff, 'view_own');
        $contract = $this->contract('Protected file', $staff->getKey());
        $this->actingAs($staff, 'staff')->post('/admin/contracts/contract/'.$contract.'/attachments', [
            'file' => UploadedFile::fake()->createWithContent('agreement.txt', 'Private'),
        ])->assertServiceUnavailable();

        config([
            'legacy.contracts.attachment_writes_enabled' => true,
            'legacy.database.writes_enabled' => true,
            'legacy.database.read_only' => false,
        ]);
        $this->post('/admin/contracts/contract/'.$contract.'/attachments', [
            'file' => UploadedFile::fake()->createWithContent('agreement.txt', 'Private'),
        ])->assertForbidden();
        $this->assertDatabaseCount('files', 0, 'legacy');
    }

    public function test_contract_notes_are_disabled_by_default(): void
    {
        $staff = $this->staff(admin: true);
        $contract = $this->contract('No writes', $staff->getKey());

        $this->actingAs($staff, 'staff')->post('/admin/contracts/contract/'.$contract.'/notes', [
            'description' => 'Should not be saved',
        ])->assertServiceUnavailable();
        $this->assertDatabaseCount('notes', 0, 'legacy');
    }

    public function test_global_read_only_setting_blocks_contract_note_writes(): void
    {
        config([
            'legacy.contracts.notes_writes_enabled' => true,
            'legacy.database.writes_enabled' => true,
            'legacy.database.read_only' => true,
        ]);
        $staff = $this->staff(admin: true);
        $contract = $this->contract('Read-only contract', $staff->getKey());

        $this->actingAs($staff, 'staff')->post('/admin/contracts/contract/'.$contract.'/notes', [
            'description' => 'Blocked',
        ])->assertServiceUnavailable();
        $this->assertDatabaseCount('notes', 0, 'legacy');
    }

    public function test_authorized_staff_can_create_and_edit_own_contract_note(): void
    {
        config([
            'legacy.contracts.notes_writes_enabled' => true,
            'legacy.database.writes_enabled' => true,
            'legacy.database.read_only' => false,
        ]);
        $staff = $this->staff();
        $this->grant($staff, 'view_own');
        $contract = $this->contract('Own contract', $staff->getKey());

        $this->actingAs($staff, 'staff')->post('/admin/contracts/contract/'.$contract.'/notes', [
            'description' => "First line\nSecond line",
        ])->assertRedirectContains('#contract-notes');
        $note = DB::connection('legacy')->table('notes')->first();
        $this->assertSame('contract', $note->rel_type);
        $this->assertSame($contract, $note->rel_id);
        $this->assertSame($staff->getKey(), $note->addedfrom);
        $this->assertSame('First line<br />'."\n".'Second line', $note->description);

        $this->put('/admin/contracts/contract/'.$contract.'/notes/'.$note->id, [
            'description' => 'Updated',
        ])->assertRedirectContains('#contract-notes');
        $this->assertDatabaseHas('notes', ['id' => $note->id, 'description' => 'Updated'], 'legacy');
        $this->post('/admin/contracts/contract/'.$contract.'/notes', ['description' => ''])
            ->assertSessionHasErrors('description');
        $this->assertDatabaseCount('notes', 1, 'legacy');
    }

    public function test_note_edits_and_deletion_recheck_contract_visibility_and_author(): void
    {
        config([
            'legacy.contracts.notes_writes_enabled' => true,
            'legacy.database.writes_enabled' => true,
            'legacy.database.read_only' => false,
        ]);
        $owner = $this->staff();
        $this->grant($owner, 'view_own');
        $other = $this->staff();
        $this->grant($other, 'view_own');
        $contract = $this->contract('Shared contract', $owner->getKey());
        $note = DB::connection('legacy')->table('notes')->insertGetId([
            'rel_type' => 'contract', 'rel_id' => $contract, 'description' => 'Original',
            'addedfrom' => $other->getKey(), 'dateadded' => '2026-09-27 12:00:00',
        ]);

        $this->actingAs($other, 'staff')->put('/admin/contracts/contract/'.$contract.'/notes/'.$note, [
            'description' => 'No access',
        ])->assertForbidden();
        $this->actingAs($owner, 'staff')->put('/admin/contracts/contract/'.$contract.'/notes/'.$note, [
            'description' => 'Not my note',
        ])->assertNotFound();
        $this->delete('/admin/contracts/contract/'.$contract.'/notes/'.$note)->assertNotFound();
        $this->assertDatabaseHas('notes', ['id' => $note, 'description' => 'Original'], 'legacy');

        $admin = $this->staff(admin: true);
        $this->actingAs($admin, 'staff')->delete('/admin/contracts/contract/'.$contract.'/notes/'.$note)
            ->assertRedirectContains('#contract-notes');
        $this->assertDatabaseMissing('notes', ['id' => $note], 'legacy');
    }

    private function staff(bool $admin = false): Staff
    {
        $id = DB::connection('legacy')->table('staff')->insertGetId([
            'firstname' => 'Test', 'lastname' => 'Staff', 'email' => uniqid().'@example.test',
            'password' => 'unused', 'admin' => $admin,
        ]);

        return Staff::query()->findOrFail($id);
    }

    private function customerContact(): Contact
    {
        Schema::connection('legacy')->create('contacts', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('userid');
            $table->string('firstname');
            $table->string('lastname');
            $table->string('email');
            $table->boolean('active')->default(true);
        });
        Schema::connection('legacy')->create('contact_permissions', function (Blueprint $table): void {
            $table->unsignedInteger('userid');
            $table->unsignedInteger('permission_id');
        });
        $id = DB::connection('legacy')->table('contacts')->insertGetId([
            'userid' => 1, 'firstname' => 'Client', 'lastname' => 'Contact',
            'email' => uniqid('contract', true).'@example.test', 'active' => 1,
        ]);

        return Contact::query()->findOrFail($id);
    }

    private function grantContact(Contact $contact): void
    {
        DB::connection('legacy')->table('contact_permissions')->insert([
            'userid' => $contact->getKey(), 'permission_id' => 3,
        ]);
    }

    private function grant(Staff $staff, string $capability): void
    {
        DB::connection('legacy')->table('staff_permissions')->insert([
            'staff_id' => $staff->getKey(), 'feature' => 'contracts', 'capability' => $capability,
        ]);
    }

    private function contract(string $subject, int $creator, ?string $content = null): int
    {
        return DB::connection('legacy')->table('contracts')->insertGetId([
            'subject' => $subject, 'content' => $content, 'client' => 1, 'contract_type' => 1,
            'addedfrom' => $creator, 'dateadded' => '2026-09-27 12:00:00', 'datestart' => '2026-01-01',
        ]);
    }
}
