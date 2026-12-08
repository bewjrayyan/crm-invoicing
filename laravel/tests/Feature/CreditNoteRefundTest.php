<?php

namespace Tests\Feature;

use App\Models\Staff;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

final class CreditNoteRefundTest extends TestCase
{
    private Staff $staff;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'database.connections.legacy' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => 'tbl'],
            'legacy.database.read_only' => false,
            'legacy.database.writes_enabled' => true,
            'legacy.sales.refunds_enabled' => true,
        ]);
        DB::purge('legacy');

        Schema::connection('legacy')->create('staff', function (Blueprint $table): void {
            $table->increments('staffid');
            $table->string('email');
            $table->string('password');
            $table->boolean('admin')->default(false);
        });
        Schema::connection('legacy')->create('staff_permissions', function (Blueprint $table): void {
            $table->unsignedInteger('staff_id');
            $table->string('feature');
            $table->string('capability');
        });
        Schema::connection('legacy')->create('creditnotes', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('status');
            $table->decimal('total', 15, 2);
        });
        Schema::connection('legacy')->create('credits', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('credit_id');
            $table->decimal('amount', 15, 2);
        });
        Schema::connection('legacy')->create('creditnote_refunds', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('credit_note_id');
            $table->unsignedInteger('staff_id');
            $table->date('refunded_on');
            $table->string('payment_mode');
            $table->text('note')->nullable();
            $table->decimal('amount', 15, 2);
            $table->dateTime('created_at')->nullable();
        });
        Schema::connection('legacy')->create('payment_modes', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('name');
            $table->boolean('active');
            $table->boolean('expenses_only');
        });

        $id = DB::connection('legacy')->table('staff')->insertGetId(['email' => 'refund@example.test', 'password' => 'unused']);
        $this->staff = Staff::query()->findOrFail($id);
        DB::connection('legacy')->table('payment_modes')->insert(['id' => 1, 'name' => 'Bank', 'active' => 1, 'expenses_only' => 0]);
    }

    public function test_refund_creation_closes_fully_used_note_and_records_staff_and_note(): void
    {
        $this->allow('edit');
        $note = $this->note('100.00');
        DB::connection('legacy')->table('credits')->insert(['credit_id' => $note, 'amount' => '40.00']);

        $this->actingAs($this->staff, 'staff')->post("/admin/credit_notes/{$note}/refunds", $this->payload('60.00'))
            ->assertRedirect("/admin/credit_notes/list_credit_notes/{$note}");

        $this->assertDatabaseHas('creditnote_refunds', [
            'credit_note_id' => $note, 'staff_id' => $this->staff->getKey(), 'amount' => 60,
            'payment_mode' => '1', 'note' => "First<br />\nsecond",
        ], 'legacy');
        $this->assertDatabaseHas('creditnotes', ['id' => $note, 'status' => 2], 'legacy');
    }

    public function test_refund_is_blocked_when_writes_or_finance_cutover_are_off(): void
    {
        $this->allow('edit');
        $note = $this->note('100.00');

        config(['legacy.database.writes_enabled' => false]);
        $this->actingAs($this->staff, 'staff')->post("/admin/credit_notes/{$note}/refunds", $this->payload('10.00'))->assertServiceUnavailable();
        config(['legacy.database.writes_enabled' => true, 'legacy.sales.refunds_enabled' => false]);
        $this->post("/admin/credit_notes/{$note}/refunds", $this->payload('10.00'))->assertServiceUnavailable();

        $this->assertDatabaseCount('creditnote_refunds', 0, 'legacy');
    }

    public function test_refund_requires_edit_permission_and_rejects_overspend_or_invalid_mode(): void
    {
        $note = $this->note('100.00');
        $this->post("/admin/credit_notes/{$note}/refunds", $this->payload('10.00'))->assertRedirect();
        $this->actingAs($this->staff, 'staff')->post("/admin/credit_notes/{$note}/refunds", $this->payload('10.00'))->assertForbidden();
        $this->allow('edit');
        DB::connection('legacy')->table('credits')->insert(['credit_id' => $note, 'amount' => '90.00']);

        $this->post("/admin/credit_notes/{$note}/refunds", $this->payload('10.01'))->assertSessionHasErrors('amount');
        $this->post("/admin/credit_notes/{$note}/refunds", $this->payload('0.00'))->assertSessionHasErrors('amount');
        $this->post("/admin/credit_notes/{$note}/refunds", $this->payload('1.234'))->assertSessionHasErrors('amount');
        $this->post("/admin/credit_notes/{$note}/refunds", array_replace($this->payload('1.00'), ['payment_mode' => '999']))->assertSessionHasErrors('payment_mode');
        DB::connection('legacy')->table('payment_modes')->where('id', 1)->update(['active' => 0]);
        $this->post("/admin/credit_notes/{$note}/refunds", $this->payload('1.00'))->assertSessionHasErrors('payment_mode');

        $this->assertDatabaseCount('creditnote_refunds', 0, 'legacy');
    }

    public function test_edit_delete_reopen_note_and_cross_note_refund_is_not_found(): void
    {
        $this->allow('edit');
        $this->allow('delete');
        $note = $this->note('100.00');
        $other = $this->note('100.00');
        $refund = DB::connection('legacy')->table('creditnote_refunds')->insertGetId([
            'credit_note_id' => $note, 'staff_id' => $this->staff->getKey(), 'refunded_on' => '2026-02-01',
            'payment_mode' => '1', 'amount' => '100.00',
        ]);

        $this->actingAs($this->staff, 'staff')->put("/admin/credit_notes/{$other}/refunds/{$refund}", $this->payload('50.00'))->assertNotFound();
        $this->put("/admin/credit_notes/{$note}/refunds/{$refund}", $this->payload('50.00'))
            ->assertRedirect("/admin/credit_notes/list_credit_notes/{$note}");
        $this->assertDatabaseHas('creditnote_refunds', ['id' => $refund, 'amount' => 50], 'legacy');
        $this->assertDatabaseHas('creditnotes', ['id' => $note, 'status' => 1], 'legacy');

        $this->delete("/admin/credit_notes/{$note}/refunds/{$refund}")->assertRedirect("/admin/credit_notes/list_credit_notes/{$note}");
        $this->assertDatabaseMissing('creditnote_refunds', ['id' => $refund], 'legacy');
        $this->assertDatabaseHas('creditnotes', ['id' => $note, 'status' => 1], 'legacy');
    }

    public function test_void_note_cannot_be_mutated_and_delete_requires_permission(): void
    {
        $this->allow('edit');
        $note = $this->note('100.00');
        $refund = DB::connection('legacy')->table('creditnote_refunds')->insertGetId([
            'credit_note_id' => $note, 'staff_id' => $this->staff->getKey(), 'refunded_on' => '2026-02-01',
            'payment_mode' => '1', 'amount' => '25.00',
        ]);

        $this->actingAs($this->staff, 'staff')->delete("/admin/credit_notes/{$note}/refunds/{$refund}")->assertForbidden();
        $this->allow('delete');
        DB::connection('legacy')->table('creditnotes')->where('id', $note)->update(['status' => 3]);
        $this->post("/admin/credit_notes/{$note}/refunds", $this->payload('1.00'))->assertSessionHasErrors('amount');
        $this->put("/admin/credit_notes/{$note}/refunds/{$refund}", $this->payload('1.00'))->assertSessionHasErrors('amount');
        $this->delete("/admin/credit_notes/{$note}/refunds/{$refund}")->assertSessionHasErrors('amount');

        $this->assertDatabaseHas('creditnote_refunds', ['id' => $refund, 'amount' => 25], 'legacy');
        $this->assertDatabaseHas('creditnotes', ['id' => $note, 'status' => 3], 'legacy');
    }

    public function test_deleting_last_refund_on_zero_total_note_keeps_legacy_open_status(): void
    {
        $this->allow('delete');
        $note = $this->note('0.00');
        $refund = DB::connection('legacy')->table('creditnote_refunds')->insertGetId([
            'credit_note_id' => $note, 'staff_id' => $this->staff->getKey(), 'refunded_on' => '2026-02-01',
            'payment_mode' => '1', 'amount' => '1.00',
        ]);

        $this->actingAs($this->staff, 'staff')->delete("/admin/credit_notes/{$note}/refunds/{$refund}")
            ->assertRedirect("/admin/credit_notes/list_credit_notes/{$note}");

        $this->assertDatabaseHas('creditnotes', ['id' => $note, 'status' => 1], 'legacy');
    }

    private function allow(string $capability): void
    {
        DB::connection('legacy')->table('staff_permissions')->insert([
            'staff_id' => $this->staff->getKey(), 'feature' => 'credit_notes', 'capability' => $capability,
        ]);
    }

    private function note(string $total): int
    {
        return DB::connection('legacy')->table('creditnotes')->insertGetId(['status' => 1, 'total' => $total]);
    }

    /** @return array{amount: string, refunded_on: string, payment_mode: string, note: string} */
    private function payload(string $amount): array
    {
        return ['amount' => $amount, 'refunded_on' => '2026-02-02', 'payment_mode' => '1', 'note' => "First\nsecond"];
    }
}
