<?php

namespace Tests\Feature;

use App\Models\PaymentMode;
use App\Models\Staff;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class PaymentModeManagementTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config([
            'database.connections.legacy' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => 'tbl'],
            'legacy.enabled' => true,
            'legacy.database.connection' => 'legacy',
            'legacy.database.read_only' => false,
            'legacy.database.writes_enabled' => true,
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
        Schema::connection('legacy')->create('payment_modes', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('name', 100);
            $table->text('description')->nullable();
            $table->integer('show_on_pdf')->default(0);
            $table->integer('invoices_only')->default(0);
            $table->integer('expenses_only')->default(0);
            $table->integer('selected_by_default')->default(1);
            $table->boolean('active')->default(true);
        });
        Schema::connection('legacy')->create('invoicepaymentrecords', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('paymentmode', 40)->nullable();
        });
        Schema::connection('legacy')->create('expenses', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('paymentmode', 50)->nullable();
        });
        Schema::connection('legacy')->create('activity_log', function (Blueprint $table): void {
            $table->increments('id');
            $table->text('description');
            $table->dateTime('date');
            $table->string('staffid')->nullable();
        });
    }

    public function test_only_administrators_can_access_payment_modes(): void
    {
        $this->get('/admin/paymentmodes')->assertRedirect(route('staff.login'));
        $this->actingAs($this->createStaff(false), 'staff')->get('/admin/paymentmodes')->assertForbidden();
    }

    public function test_page_escapes_legacy_content(): void
    {
        $mode = $this->createMode(['name' => '<script>alert(1)</script>', 'description' => '<img src=x onerror=alert(1)>']);

        $this->actingAs($this->createStaff(), 'staff')->get('/admin/paymentmodes')
            ->assertOk()
            ->assertSee('&lt;script&gt;', false)
            ->assertDontSee($mode->name, false)
            ->assertDontSee($mode->description, false);
    }

    public function test_administrator_can_create_mode_with_legacy_description_and_activity_log(): void
    {
        $staff = $this->createStaff();
        $this->actingAs($staff, 'staff')->post('/admin/paymentmodes/manage', [
            'name' => 'Bank Transfer',
            'description' => "Line one\nLine two",
            'active' => '1',
            'show_on_pdf' => '1',
            'selected_by_default' => '1',
            'invoices_only' => '1',
        ])->assertSessionHas('status', 'Payment mode added successfully.');

        $this->assertDatabaseHas('payment_modes', [
            'name' => 'Bank Transfer',
            'description' => "Line one<br />\nLine two",
            'active' => true,
            'show_on_pdf' => true,
            'invoices_only' => true,
            'expenses_only' => false,
        ], 'legacy');
        $this->assertDatabaseHas('activity_log', [
            'description' => 'New Payment Mode Added [ID: 1, Name:Bank Transfer]',
            'staffid' => (string) $staff->getKey(),
        ], 'legacy');
    }

    public function test_mode_cannot_be_both_invoice_and_expense_only(): void
    {
        $this->actingAs($this->createStaff(), 'staff')
            ->from('/admin/paymentmodes')
            ->post('/admin/paymentmodes/manage', [
                'name' => 'Invalid',
                'invoices_only' => '1',
                'expenses_only' => '1',
            ])->assertSessionHasErrors(['invoices_only', 'expenses_only']);
    }

    public function test_active_status_uses_post_and_logs_the_legacy_description(): void
    {
        $staff = $this->createStaff();
        $mode = $this->createMode(['active' => false]);

        $this->actingAs($staff, 'staff')->post(route('staff.payment-modes.set-active', $mode), ['active' => '1'])
            ->assertSessionHas('status', 'Payment mode status updated.');

        $this->assertTrue($mode->fresh()->active);
        $this->assertDatabaseHas('activity_log', [
            'description' => 'Payment Mode Status Changed [ModeID: 1 Status(Active/Inactive): 1]',
        ], 'legacy');
        $this->get('/admin/paymentmodes/change_payment_mode_status/1/0')->assertNotFound();
    }

    public function test_referenced_modes_cannot_be_deleted(): void
    {
        $staff = $this->createStaff();
        $paymentMode = $this->createMode();
        DB::connection('legacy')->table('invoicepaymentrecords')->insert(['paymentmode' => (string) $paymentMode->getKey()]);

        $this->actingAs($staff, 'staff')->delete(route('staff.payment-modes.destroy', $paymentMode))
            ->assertSessionHasErrors('payment_mode');
        $this->assertDatabaseHas('payment_modes', ['id' => $paymentMode->getKey()], 'legacy');
    }

    public function test_unused_mode_can_be_deleted(): void
    {
        $staff = $this->createStaff();
        $paymentMode = $this->createMode();

        $this->actingAs($staff, 'staff')->delete(route('staff.payment-modes.destroy', $paymentMode))
            ->assertSessionHas('status', 'Payment mode deleted.');

        $this->assertDatabaseMissing('payment_modes', ['id' => $paymentMode->getKey()], 'legacy');
        $this->assertDatabaseHas('activity_log', ['description' => 'Payment Mode Deleted [1]'], 'legacy');
    }

    /** @param array<string, mixed> $attributes */
    private function createMode(array $attributes = []): PaymentMode
    {
        $mode = new PaymentMode;
        $mode->forceFill(array_replace([
            'name' => 'Cash',
            'description' => null,
            'show_on_pdf' => false,
            'invoices_only' => false,
            'expenses_only' => false,
            'selected_by_default' => true,
            'active' => true,
        ], $attributes));
        $mode->save();

        return $mode;
    }

    private function createStaff(bool $admin = true): Staff
    {
        $staff = new Staff;
        $staff->forceFill([
            'firstname' => 'Admin',
            'lastname' => 'User',
            'email' => uniqid('staff-', true).'@example.com',
            'password' => Hash::make('password'),
            'active' => true,
            'admin' => $admin,
            'two_factor_auth_enabled' => false,
        ]);
        $staff->save();

        return $staff;
    }
}
