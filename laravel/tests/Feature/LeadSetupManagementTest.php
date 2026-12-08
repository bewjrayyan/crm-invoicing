<?php

namespace Tests\Feature;

use App\Models\LeadSource;
use App\Models\LeadStatus;
use App\Models\Staff;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class LeadSetupManagementTest extends TestCase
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
        Schema::connection('legacy')->create('leads_sources', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('name', 150);
        });
        Schema::connection('legacy')->create('leads_status', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('name', 50);
            $table->integer('statusorder')->nullable();
            $table->string('color', 10)->nullable()->default('#28B8DA');
            $table->integer('isdefault')->default(0);
        });
        Schema::connection('legacy')->create('leads', function (Blueprint $table): void {
            $table->increments('id');
            $table->integer('status');
            $table->integer('source');
        });
        Schema::connection('legacy')->create('leads_email_integration', function (Blueprint $table): void {
            $table->increments('id');
            $table->integer('lead_source');
            $table->integer('lead_status');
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

    public function test_lead_setup_pages_require_an_administrator(): void
    {
        $this->get('/admin/leads/sources')->assertRedirect(route('staff.login'));
        $staff = $this->staff(false);
        $this->actingAs($staff, 'staff')->get('/admin/leads/sources')->assertForbidden();
        $this->get('/admin/leads/statuses')->assertForbidden();
    }

    public function test_source_crud_preserves_logs_reference_guards_and_default_cleanup(): void
    {
        $staff = $this->staff();
        $this->actingAs($staff, 'staff')->post('/admin/leads/source', ['name' => 'Website'])->assertSessionHas('status');
        $source = LeadSource::query()->firstOrFail();
        $this->assertDatabaseHas('activity_log', ['description' => 'New Leads Source Added [SourceID: 1, Name: Website]'], 'legacy');
        $this->post('/admin/leads/source', ['id' => 1, 'name' => 'Web'])->assertSessionHas('status');
        $this->assertDatabaseHas('activity_log', ['description' => 'Leads Source Updated [SourceID: 1, Name: Web]'], 'legacy');

        DB::connection('legacy')->table('leads_email_integration')->insert(['lead_source' => 1, 'lead_status' => 99]);
        $this->delete(route('staff.lead-sources.destroy', $source))->assertSessionHasErrors('source');
        DB::connection('legacy')->table('leads_email_integration')->delete();
        DB::connection('legacy')->table('options')->insert(['name' => 'leads_default_source', 'value' => '1']);
        $this->delete(route('staff.lead-sources.destroy', $source))->assertSessionHas('status', 'Lead source deleted.');
        $this->assertDatabaseHas('options', ['name' => 'leads_default_source', 'value' => ''], 'legacy');
        $this->assertDatabaseHas('activity_log', ['description' => 'Leads Source Deleted [SourceID: 1]'], 'legacy');
    }

    public function test_new_status_uses_legacy_color_and_order_defaults(): void
    {
        $staff = $this->staff();
        $this->createStatus(['name' => 'Existing', 'statusorder' => 1]);
        $this->actingAs($staff, 'staff')->post('/admin/leads/status', ['name' => 'Qualified'])->assertSessionHas('status');

        $this->assertDatabaseHas('leads_status', ['id' => 2, 'name' => 'Qualified', 'color' => '#757575', 'statusorder' => 2, 'isdefault' => 0], 'legacy');
        $this->assertDatabaseHas('activity_log', ['description' => 'New Leads Status Added [StatusID: 2, Name: Qualified]'], 'legacy');
    }

    public function test_status_reference_guards_and_default_option_cleanup_are_preserved(): void
    {
        $staff = $this->staff();
        $status = $this->createStatus(['isdefault' => true]);
        DB::connection('legacy')->table('leads')->insert(['source' => 1, 'status' => $status->getKey()]);
        $this->actingAs($staff, 'staff')->delete(route('staff.lead-statuses.destroy', $status))->assertSessionHasErrors('status');
        DB::connection('legacy')->table('leads')->delete();
        DB::connection('legacy')->table('options')->insert(['name' => 'leads_default_status', 'value' => '1']);

        $this->delete(route('staff.lead-statuses.destroy', $status))->assertSessionHas('status', 'Lead status deleted.');
        $this->assertDatabaseHas('options', ['name' => 'leads_default_status', 'value' => ''], 'legacy');
        $this->assertDatabaseHas('activity_log', ['description' => 'Leads Status Deleted [StatusID: 1]'], 'legacy');
    }

    public function test_nonadmin_inline_creation_uses_separate_legacy_options_and_json_contracts(): void
    {
        $staff = $this->staff(false);
        DB::connection('legacy')->table('options')->insert([
            ['name' => 'staff_members_create_inline_lead_source', 'value' => '1'],
            ['name' => 'staff_members_create_inline_lead_status', 'value' => '0'],
        ]);
        $this->actingAs($staff, 'staff')->postJson('/admin/leads/source', ['name' => 'Referral', 'inline' => 1])
            ->assertOk()->assertJson(['success' => true, 'id' => 1]);
        $this->postJson('/admin/leads/status', ['name' => 'New', 'inline' => 1])->assertForbidden();
        DB::connection('legacy')->table('options')->where('name', 'staff_members_create_inline_lead_status')->update(['value' => '1']);
        $this->postJson('/admin/leads/status', ['name' => 'New', 'inline' => 1])->assertOk()->assertJson(['success' => true, 'id' => 1]);
    }

    public function test_setup_pages_escape_legacy_names(): void
    {
        $source = new LeadSource;
        $source->forceFill(['name' => '<script>x</script>'])->save();
        $this->actingAs($this->staff(), 'staff')->get('/admin/leads/sources')
            ->assertOk()->assertSee('&lt;script&gt;', false)->assertDontSee($source->name, false);
    }

    /** @param array<string, mixed> $attributes */
    private function createStatus(array $attributes = []): LeadStatus
    {
        $status = new LeadStatus;
        $status->forceFill(array_replace(['name' => 'Open', 'statusorder' => 1, 'color' => '#28B8DA', 'isdefault' => false], $attributes))->save();

        return $status;
    }

    private function staff(bool $admin = true): Staff
    {
        $staff = new Staff;
        $staff->forceFill(['firstname' => 'Staff', 'lastname' => 'User', 'email' => uniqid('staff-', true).'@example.com', 'password' => Hash::make('password'), 'active' => true, 'admin' => $admin, 'two_factor_auth_enabled' => false])->save();

        return $staff;
    }
}
