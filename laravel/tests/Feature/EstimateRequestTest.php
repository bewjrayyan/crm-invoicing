<?php

namespace Tests\Feature;

use App\Models\Staff;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

final class EstimateRequestTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config([
            'database.connections.legacy' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => 'tbl'],
            'legacy.database.read_only' => false,
            'legacy.database.writes_enabled' => true,
            'legacy.estimate_requests.staff_writes_enabled' => false,
            'legacy.estimate_requests.form_writes_enabled' => false,
        ]);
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
        Schema::connection('legacy')->create('estimate_request_status', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('name');
            $table->unsignedInteger('statusorder')->nullable();
            $table->string('color')->nullable();
            $table->string('flag')->nullable();
        });
        Schema::connection('legacy')->create('estimate_request_forms', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('name');
            $table->unsignedInteger('status')->default(1);
            $table->string('form_key')->nullable();
            $table->string('type')->nullable();
            $table->longText('form_data')->nullable();
            $table->boolean('recaptcha')->default(false);
            $table->string('responsible')->nullable();
            $table->dateTime('dateadded')->nullable();
            $table->boolean('notify_request_submitted')->default(false);
            $table->unsignedInteger('submit_action')->default(0);
            $table->string('language')->nullable();
            $table->string('submit_btn_name')->nullable();
            $table->string('submit_btn_text_color')->nullable();
            $table->string('submit_btn_bg_color')->nullable();
            $table->text('success_submit_msg')->nullable();
            $table->string('submit_redirect_url')->nullable();
            $table->string('notify_type')->nullable();
            $table->text('notify_ids')->nullable();
        });
        Schema::connection('legacy')->create('estimate_requests', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('email');
            $table->longText('submission');
            $table->unsignedInteger('from_form_id')->nullable();
            $table->unsignedInteger('assigned')->nullable();
            $table->unsignedInteger('status')->nullable();
            $table->unsignedInteger('default_language')->default(0);
            $table->dateTime('date_added');
            $table->dateTime('date_estimated')->nullable();
            $table->dateTime('last_status_change')->nullable();
        });
        Schema::connection('legacy')->create('taggables', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('rel_id');
            $table->string('rel_type');
            $table->unsignedInteger('tag_id');
            $table->unsignedInteger('tag_order')->default(0);
        });
        Schema::connection('legacy')->create('tags', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('name');
        });
        Schema::connection('legacy')->create('files', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('rel_id');
            $table->string('rel_type');
            $table->string('file_name');
            $table->dateTime('dateadded');
        });
        Schema::connection('legacy')->create('activity_log', function (Blueprint $table): void {
            $table->increments('id');
            $table->text('description');
            $table->dateTime('date');
            $table->string('staffid')->nullable();
        });
        Schema::connection('legacy')->create('contacts', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('userid');
            $table->string('firstname');
            $table->string('lastname');
            $table->string('email');
        });
        Schema::connection('legacy')->create('leads', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('name');
            $table->string('email');
        });
        Schema::connection('legacy')->create('roles', function (Blueprint $table): void {
            $table->increments('roleid');
            $table->string('name');
        });
        DB::connection('legacy')->table('estimate_request_status')->insert([
            ['id' => 1, 'name' => 'New', 'statusorder' => 1, 'color' => '#757575'],
            ['id' => 2, 'name' => 'Processing', 'statusorder' => 2, 'color' => '#22aa77'],
        ]);
        DB::connection('legacy')->table('estimate_request_forms')->insert([
            'id' => 1, 'name' => 'Quote form', 'form_key' => 'quote-key', 'type' => 'estimate_request',
            'form_data' => json_encode([['name' => 'email', 'label' => '<b>Email</b>', 'type' => 'email', 'required' => true]], JSON_THROW_ON_ERROR),
            'dateadded' => '2026-09-29 10:00:00',
        ]);
        DB::connection('legacy')->table('roles')->insert(['roleid' => 1, 'name' => 'Sales']);
    }

    public function test_estimate_request_directory_enforces_view_own_and_escapes_submission(): void
    {
        $staff = $this->staff();
        $other = $this->staff();
        $mine = $this->estimateRequest($staff->getKey(), '<script>alert(1)</script>');
        $theirs = $this->estimateRequest($other->getKey(), 'Other request');
        $this->actingAs($staff, 'staff')->get('/admin/estimate_request')->assertForbidden();
        DB::connection('legacy')->table('staff_permissions')->insert([
            'staff_id' => $staff->getKey(), 'feature' => 'estimate_request', 'capability' => 'view_own',
        ]);
        $this->get('/admin/estimate_request')->assertOk()->assertSee('quote@example.test')->assertDontSee('other@example.test');
        $this->get('/admin/estimate_request/view/'.$theirs)->assertForbidden();
        $this->get('/admin/estimate_request/view/'.$mine)->assertOk()
            ->assertSee('alert(1)')
            ->assertDontSee('<script>alert(1)</script>', escape: false);
    }

    public function test_status_and_assignment_writes_are_gated_validated_and_logged(): void
    {
        $admin = $this->staff(admin: true);
        $assignee = $this->staff();
        $requestId = $this->estimateRequest($admin->getKey(), 'A quote');
        $url = '/admin/estimate_request/view/'.$requestId;
        $this->actingAs($admin, 'staff')->post($url.'/status', [
            'status' => 2, 'integration_gap_acknowledged' => 1,
        ])->assertServiceUnavailable();
        config(['legacy.estimate_requests.staff_writes_enabled' => true]);
        $this->post($url.'/status', ['status' => 99, 'integration_gap_acknowledged' => 1])
            ->assertSessionHasErrors('status');
        $this->post($url.'/status', ['status' => 2])->assertSessionHasErrors('integration_gap_acknowledged');
        $this->post($url.'/status', ['status' => 2, 'integration_gap_acknowledged' => 1])
            ->assertRedirect($url);
        $this->assertDatabaseHas('estimate_requests', ['id' => $requestId, 'status' => 2], 'legacy');
        $this->post($url.'/assigned', ['assigned' => $assignee->getKey(), 'integration_gap_acknowledged' => 1])
            ->assertRedirect($url);
        $this->assertDatabaseHas('estimate_requests', ['id' => $requestId, 'assigned' => $assignee->getKey()], 'legacy');
        $this->assertDatabaseHas('activity_log', [
            'description' => 'Estimate Request Assigned to '.$assignee->firstname.' '.$assignee->lastname.' [ID:  '.$requestId.']',
        ], 'legacy');
    }

    public function test_only_admin_can_manage_statuses_and_referenced_or_flagged_rows_are_protected(): void
    {
        $staff = $this->staff();
        $this->actingAs($staff, 'staff')->get('/admin/estimate_request/statuses')->assertForbidden();
        $admin = $this->staff(admin: true);
        $this->actingAs($admin, 'staff')->get('/admin/estimate_request/statuses')->assertOk();
        $this->post('/admin/estimate_request/status', ['name' => 'Quoted'])->assertServiceUnavailable();
        config(['legacy.estimate_requests.staff_writes_enabled' => true]);
        $this->post('/admin/estimate_request/status', ['name' => 'Quoted', 'color' => '#123456'])
            ->assertRedirect('/admin/estimate_request/statuses');
        $newId = DB::connection('legacy')->table('estimate_request_status')->where('name', 'Quoted')->value('id');
        $this->assertDatabaseHas('estimate_request_status', ['id' => $newId, 'color' => '#123456', 'statusorder' => 3], 'legacy');
        $this->post('/admin/estimate_request/status', ['id' => $newId, 'name' => 'Estimated', 'color' => '#112233'])
            ->assertRedirect('/admin/estimate_request/statuses');
        $this->delete('/admin/estimate_request/delete_status/1')->assertRedirect();
        $this->assertDatabaseHas('estimate_request_status', ['id' => 1], 'legacy');
        DB::connection('legacy')->table('estimate_request_status')->where('id', 2)->update(['flag' => 'processing']);
        $this->delete('/admin/estimate_request/delete_status/2')->assertRedirect();
        $this->assertDatabaseHas('estimate_request_status', ['id' => 2], 'legacy');
        $this->delete('/admin/estimate_request/delete_status/'.$newId)->assertRedirect();
        $this->assertDatabaseMissing('estimate_request_status', ['id' => $newId], 'legacy');
    }

    public function test_estimate_request_tags_follow_permission_and_preserve_shared_definitions(): void
    {
        $admin = $this->staff(admin: true);
        $requestId = $this->estimateRequest($admin->getKey(), 'A quote');
        config(['legacy.estimate_requests.staff_writes_enabled' => true]);
        $url = '/admin/estimate_request/view/'.$requestId.'/tags';
        $this->actingAs($admin, 'staff')->post($url, ['tags' => 'Urgent, Corporate, Urgent'])
            ->assertRedirect('/admin/estimate_request/view/'.$requestId);
        $this->assertDatabaseCount('tags', 2, 'legacy');
        $this->assertDatabaseCount('taggables', 2, 'legacy');
        $this->post($url, ['tags' => '<script>unsafe</script>'])->assertSessionHasErrors('tags');
        $this->post($url, ['tags' => 'Corporate'])->assertRedirect();
        $this->assertDatabaseCount('tags', 2, 'legacy');
        $this->assertDatabaseCount('taggables', 1, 'legacy');
        $this->assertDatabaseHas('tags', ['name' => 'Urgent'], 'legacy');
    }

    public function test_estimate_request_attachment_requires_ownership_and_private_file(): void
    {
        Storage::fake('local');
        $staff = $this->staff();
        $other = $this->staff();
        DB::connection('legacy')->table('staff_permissions')->insert([
            'staff_id' => $staff->getKey(), 'feature' => 'estimate_request', 'capability' => 'view_own',
        ]);
        $mine = $this->estimateRequest($staff->getKey(), 'Mine');
        $theirs = $this->estimateRequest($other->getKey(), 'Theirs');
        $file = DB::connection('legacy')->table('files')->insertGetId([
            'rel_id' => $mine, 'rel_type' => 'estimate_request', 'file_name' => 'quote.pdf',
            'dateadded' => '2026-09-29 12:00:00',
        ]);
        Storage::disk('local')->put('attachments/estimate_request/'.$mine.'/quote.pdf', 'PDF content');
        $this->actingAs($staff, 'staff')->get('/admin/estimate_request/view/'.$mine)
            ->assertOk()->assertSee('quote.pdf');
        $this->get('/admin/estimate_request/view/'.$mine.'/attachments/'.$file.'/download')
            ->assertOk()->assertDownload('quote.pdf');
        $this->get('/admin/estimate_request/view/'.$theirs.'/attachments/'.$file.'/download')->assertForbidden();
        $this->get('/admin/estimate_request/view/'.$mine.'/attachments/999/download')->assertNotFound();
    }

    public function test_only_admin_can_inspect_request_forms_and_labels_are_escaped(): void
    {
        $staff = $this->staff();
        $this->actingAs($staff, 'staff')->get('/admin/estimate_request/forms')->assertForbidden();
        $admin = $this->staff(admin: true);
        $this->estimateRequest($admin->getKey(), 'Quote details');
        $this->actingAs($admin, 'staff')->get('/admin/estimate_request/forms')
            ->assertOk()->assertSee('Quote form')->assertSee('1 request(s)');
        $this->get('/admin/estimate_request/form/1')->assertOk()->assertSee('Email')
            ->assertDontSee('<b>Email</b>', escape: false);
    }

    public function test_related_contact_and_lead_are_linked_and_own_only_reassignment_returns_to_directory(): void
    {
        $staff = $this->staff();
        $other = $this->staff();
        $id = $this->estimateRequest($staff->getKey(), 'Quote details');
        DB::connection('legacy')->table('contacts')->insert([
            'userid' => 15, 'firstname' => 'Aina', 'lastname' => 'Client', 'email' => 'quote@example.test',
        ]);
        DB::connection('legacy')->table('leads')->insert([
            'name' => 'Aina Lead', 'email' => 'quote@example.test',
        ]);
        $admin = $this->staff(admin: true);
        $this->actingAs($admin, 'staff')->get('/admin/estimate_request/view/'.$id)
            ->assertOk()->assertSee('Customer contact: Aina Client')->assertSee('Lead: Aina Lead');
        DB::connection('legacy')->table('staff_permissions')->insert([
            ['staff_id' => $staff->getKey(), 'feature' => 'estimate_request', 'capability' => 'view_own'],
            ['staff_id' => $staff->getKey(), 'feature' => 'estimate_request', 'capability' => 'edit'],
        ]);
        config(['legacy.estimate_requests.staff_writes_enabled' => true]);
        $this->actingAs($staff, 'staff')->post('/admin/estimate_request/view/'.$id.'/assigned', [
            'assigned' => $other->getKey(), 'integration_gap_acknowledged' => 1,
        ])->assertRedirect('/admin/estimate_request');
        $this->get('/admin/estimate_request/view/'.$id)->assertForbidden();
    }

    public function test_request_delete_is_gated_and_moves_only_imported_attachments_to_recovery(): void
    {
        Storage::fake('local');
        $admin = $this->staff(admin: true);
        $id = $this->estimateRequest($admin->getKey(), 'Delete me');
        $attachment = DB::connection('legacy')->table('files')->insertGetId([
            'rel_id' => $id, 'rel_type' => 'estimate_request', 'file_name' => 'delete.pdf',
            'dateadded' => '2026-09-29 12:00:00',
        ]);
        $url = '/admin/estimate_request/view/'.$id;
        $this->actingAs($admin, 'staff')->delete($url, ['integration_gap_acknowledged' => 1])
            ->assertServiceUnavailable();
        config(['legacy.estimate_requests.staff_writes_enabled' => true]);
        $this->delete($url, ['integration_gap_acknowledged' => 1])->assertStatus(409);
        $this->assertDatabaseHas('estimate_requests', ['id' => $id], 'legacy');
        Storage::disk('local')->put('attachments/estimate_request/'.$id.'/delete.pdf', 'private file');
        $this->delete($url)->assertSessionHasErrors('integration_gap_acknowledged');
        $this->delete($url, ['integration_gap_acknowledged' => 1])->assertRedirect('/admin/estimate_request');
        $this->assertDatabaseMissing('estimate_requests', ['id' => $id], 'legacy');
        $this->assertDatabaseMissing('files', ['id' => $attachment], 'legacy');
        $this->assertDatabaseHas('activity_log', [
            'description' => 'Estimate Request Deleted [Deleted by: Admin User, ID: '.$id.']',
        ], 'legacy');
        $this->assertFalse(Storage::disk('local')->exists('attachments/estimate_request/'.$id.'/delete.pdf'));
        $this->assertCount(1, Storage::disk('local')->files('attachment-trash/estimate_request/'.$id));
    }

    public function test_admin_can_edit_existing_form_settings_only_with_separate_clone_gate(): void
    {
        $admin = $this->staff(admin: true);
        $staff = $this->staff();
        $data = [
            'name' => 'New quote form', 'status' => 2, 'responsible' => $staff->getKey(),
            'recaptcha' => 0, 'submit_btn_name' => 'Send quote',
            'submit_btn_text_color' => '#ffffff', 'submit_btn_bg_color' => '#123456',
            'success_submit_msg' => "Thanks\nWe will reply", 'submit_action' => 1,
            'submit_redirect_url' => 'https://example.test/thanks', 'language' => 'english',
            'notify_request_submitted' => 1, 'notify_type' => 'specific_staff',
            'notify_ids_staff' => [$staff->getKey()],
        ];
        $url = '/admin/estimate_request/form/1';
        $this->actingAs($admin, 'staff')->put($url, $data)->assertServiceUnavailable();
        config(['legacy.estimate_requests.form_writes_enabled' => true]);
        $this->put($url, array_replace($data, ['status' => 99]))->assertSessionHasErrors('status');
        $this->put($url, array_replace($data, ['notify_ids_staff' => [999]]))->assertSessionHasErrors('notify_ids');
        $this->put($url, array_replace($data, ['submit_redirect_url' => 'javascript:alert(1)']))
            ->assertSessionHasErrors('submit_redirect_url');
        $this->put($url, $data)->assertRedirect($url);
        $this->assertDatabaseHas('estimate_request_forms', [
            'id' => 1, 'form_key' => 'quote-key', 'name' => 'New quote form', 'status' => 2,
            'responsible' => $staff->getKey(), 'submit_btn_bg_color' => '#123456',
            'success_submit_msg' => "Thanks<br />\nWe will reply",
            'notify_ids' => serialize([$staff->getKey()]),
        ], 'legacy');
        $this->actingAs($staff, 'staff')->put($url, $data)->assertForbidden();
    }

    public function test_form_create_seeds_required_email_field_and_delete_preserves_requests(): void
    {
        $admin = $this->staff(admin: true);
        $staff = $this->staff();
        $this->actingAs($admin, 'staff')->get('/admin/estimate_request/form/new')->assertServiceUnavailable();
        config(['legacy.estimate_requests.form_writes_enabled' => true]);
        $this->get('/admin/estimate_request/form/new')->assertOk();
        $data = [
            'name' => 'Website quote', 'status' => 2, 'responsible' => $staff->getKey(),
            'submit_btn_name' => 'Send', 'success_submit_msg' => 'Thanks',
        ];
        $this->post('/admin/estimate_request/form', array_replace($data, ['status' => 99]))
            ->assertSessionHasErrors('status');
        $this->post('/admin/estimate_request/form', $data)->assertRedirect();
        $form = DB::connection('legacy')->table('estimate_request_forms')->where('name', 'Website quote')->first();
        $this->assertNotNull($form);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{32}$/', $form->form_key);
        $fields = json_decode($form->form_data, true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('email', $fields[0]['name']);
        $this->assertTrue($fields[0]['required']);
        $requestId = $this->estimateRequest($staff->getKey(), 'Historic quote');
        DB::connection('legacy')->table('estimate_requests')->where('id', $requestId)
            ->update(['from_form_id' => $form->id]);
        $url = '/admin/estimate_request/form/'.$form->id;
        $this->delete($url, ['confirm_form_name' => 'wrong'])->assertSessionHasErrors('confirm_form_name');
        $this->delete($url, ['confirm_form_name' => 'Website quote'])
            ->assertRedirect('/admin/estimate_request/forms');
        $this->assertDatabaseMissing('estimate_request_forms', ['id' => $form->id], 'legacy');
        $this->assertDatabaseHas('estimate_requests', ['id' => $requestId, 'from_form_id' => 0], 'legacy');
    }

    public function test_field_editor_preserves_email_and_supports_choice_fields_and_reordering(): void
    {
        $admin = $this->staff(admin: true);
        $url = '/admin/estimate_request/form/1/fields';
        $this->actingAs($admin, 'staff')->post($url, [
            'action' => 'add', 'type' => 'select', 'label' => 'Service', 'name' => 'service',
            'option_lines' => "print|Print\nweb|Web", 'required' => 1,
        ])->assertServiceUnavailable();
        config(['legacy.estimate_requests.form_writes_enabled' => true]);
        $this->post($url, ['action' => 'add', 'type' => 'select', 'label' => 'Service', 'name' => 'service'])
            ->assertSessionHasErrors('option_lines');
        $this->post($url, ['action' => 'add', 'type' => 'text', 'label' => '<script>bad</script>'])
            ->assertSessionHasErrors('label');
        $this->post($url, [
            'action' => 'add', 'type' => 'select', 'label' => 'Service', 'name' => 'service',
            'option_lines' => "print|Print\nweb|Web", 'required' => 1,
        ])->assertRedirect('/admin/estimate_request/form/1');
        $fields = $this->formFields();
        $this->assertSame('service', $fields[1]['name']);
        $this->assertSame([['value' => 'print', 'label' => 'Print'], ['value' => 'web', 'label' => 'Web']], $fields[1]['values']);
        $this->post($url, ['action' => 'update', 'index' => 1, 'label' => 'Product', 'option_lines' => 'other|Other'])
            ->assertRedirect();
        $this->assertSame('Product', $this->formFields()[1]['label']);
        $this->post($url, ['action' => 'up', 'index' => 1])->assertRedirect();
        $this->assertSame('service', $this->formFields()[0]['name']);
        $this->post($url, ['action' => 'delete', 'index' => 1])->assertSessionHasErrors('action');
        $this->post($url, ['action' => 'delete', 'index' => 0])->assertRedirect();
        $this->assertSame('email', $this->formFields()[0]['name']);
        $this->assertTrue($this->formFields()[0]['required']);
    }

    public function test_field_editor_preserves_unedited_legacy_metadata_and_restricts_staff(): void
    {
        $admin = $this->staff(admin: true);
        $staff = $this->staff();
        $url = '/admin/estimate_request/form/1/fields';
        DB::connection('legacy')->table('estimate_request_forms')->where('id', 1)->update([
            'form_data' => json_encode([
                ['name' => 'email', 'label' => 'Email', 'type' => 'text', 'subtype' => 'email', 'required' => true],
                ['name' => 'service', 'label' => 'Service', 'type' => 'select', 'values' => [
                    ['value' => 'print', 'label' => 'Print', 'selected' => true, 'custom' => 'keep'],
                ], 'legacyAttribute' => 'keep'],
            ], JSON_THROW_ON_ERROR),
        ]);
        config(['legacy.estimate_requests.form_writes_enabled' => true]);
        $this->actingAs($staff, 'staff')->post($url, ['action' => 'delete', 'index' => 1])->assertForbidden();
        $this->actingAs($admin, 'staff')->get('/admin/estimate_request/form/1')->assertOk()->assertSee('Add field');
        $this->post($url, ['action' => 'update', 'index' => 1, 'label' => 'Product', 'option_lines' => 'print|Printed work'])
            ->assertRedirect('/admin/estimate_request/form/1');
        $fields = $this->formFields();
        $this->assertSame('keep', $fields[1]['legacyAttribute']);
        $this->assertSame(['value' => 'print', 'label' => 'Printed work', 'selected' => true, 'custom' => 'keep'], $fields[1]['values'][0]);
        $this->assertSame(['name' => 'email', 'label' => 'Email', 'type' => 'text', 'subtype' => 'email', 'required' => true], $fields[0]);
    }

    public function test_admin_can_preview_saved_fields_without_enabling_public_submissions(): void
    {
        $admin = $this->staff(admin: true);
        $staff = $this->staff();
        DB::connection('legacy')->table('estimate_request_forms')->where('id', 1)->update([
            'form_data' => json_encode([
                ['name' => 'email', 'label' => 'Email', 'type' => 'text', 'subtype' => 'email', 'required' => true],
                ['name' => 'service', 'label' => '<script>alert(1)</script>Service', 'type' => 'select', 'values' => [
                    ['value' => 'print', 'label' => 'Print & Design'],
                ]],
            ], JSON_THROW_ON_ERROR),
        ]);
        $url = '/admin/estimate_request/form/1/preview';
        $this->get($url)->assertRedirect();
        $this->actingAs($staff, 'staff')->get($url)->assertForbidden();
        $this->actingAs($admin, 'staff')->get($url)->assertOk()
            ->assertSee('Validation test only')
            ->assertSee('Print &amp; Design', escape: false)
            ->assertDontSee('<script>', escape: false)
            ->assertDontSee('action="/forms/quote/', escape: false);
        $this->post($url.'/validate', ['email' => 'invalid', 'service' => 'print'])
            ->assertSessionHasErrors('email');
        $this->post($url.'/validate', ['email' => 'person@example.test', 'service' => 'print'])
            ->assertRedirect($url);
        $this->actingAs($staff, 'staff')->post($url.'/validate', ['email' => 'person@example.test'])
            ->assertForbidden();
        $this->post('/forms/quote/quote-key', ['email' => 'person@example.test'])->assertNotFound();
        $this->assertDatabaseCount('estimate_requests', 0, 'legacy');
    }

    private function formFields(): array
    {
        return json_decode((string) DB::connection('legacy')->table('estimate_request_forms')
            ->where('id', 1)->value('form_data'), true, 512, JSON_THROW_ON_ERROR);
    }

    private function staff(bool $admin = false): Staff
    {
        $id = DB::connection('legacy')->table('staff')->insertGetId([
            'firstname' => $admin ? 'Admin' : 'Agent', 'lastname' => 'User',
            'email' => uniqid().'@example.test', 'password' => Hash::make('password'),
            'admin' => $admin, 'active' => 1, 'is_not_staff' => 0,
        ]);

        return Staff::query()->findOrFail($id);
    }

    private function estimateRequest(int $assigned, string $value): int
    {
        return DB::connection('legacy')->table('estimate_requests')->insertGetId([
            'email' => $value === 'Other request' ? 'other@example.test' : 'quote@example.test',
            'submission' => json_encode([['name' => 'details', 'label' => 'Details', 'value' => $value]], JSON_THROW_ON_ERROR),
            'from_form_id' => 1, 'assigned' => $assigned, 'status' => 1,
            'date_added' => '2026-09-29 10:00:00',
        ]);
    }
}
