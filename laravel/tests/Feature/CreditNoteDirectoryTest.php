<?php

namespace Tests\Feature;

use App\Application\Sales\SalesDocumentPresentation;
use App\Models\CreditNote;
use App\Models\Staff;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

final class CreditNoteDirectoryTest extends TestCase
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
        Schema::connection('legacy')->create('clients', function (Blueprint $table): void {
            $table->increments('userid');
            $table->string('company');
        });
        Schema::connection('legacy')->create('currencies', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('name');
            $table->string('symbol');
            $table->string('decimal_separator')->nullable();
            $table->string('thousand_separator')->nullable();
            $table->string('placement')->nullable();
        });
        Schema::connection('legacy')->create('creditnotes', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('clientid');
            $table->unsignedInteger('currency');
            $table->unsignedInteger('addedfrom')->nullable();
            $table->unsignedInteger('number');
            $table->string('prefix')->nullable();
            $table->unsignedInteger('number_format')->default(1);
            $table->string('formatted_number')->nullable();
            $table->string('reference_no')->nullable();
            $table->unsignedInteger('status')->default(1);
            $table->date('date');
            $table->decimal('subtotal', 15, 2);
            $table->decimal('total_tax', 15, 2)->default(0);
            $table->decimal('total', 15, 2);
            $table->string('deleted_customer_name')->nullable();
            $table->text('clientnote')->nullable();
            $table->text('terms')->nullable();
        });
        Schema::connection('legacy')->create('credits', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('credit_id');
            $table->unsignedInteger('invoice_id');
            $table->date('date');
            $table->decimal('amount', 15, 2);
        });
        Schema::connection('legacy')->create('creditnote_refunds', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('credit_note_id');
            $table->date('refunded_on');
            $table->string('payment_mode');
            $table->text('note')->nullable();
            $table->decimal('amount', 15, 2);
        });
        Schema::connection('legacy')->create('payment_modes', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('name');
            $table->boolean('active')->default(true);
            $table->boolean('expenses_only')->default(false);
        });
        Schema::connection('legacy')->create('itemable', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('rel_id');
            $table->string('rel_type');
            $table->text('description');
            $table->text('long_description')->nullable();
            $table->decimal('qty', 15, 2);
            $table->decimal('rate', 15, 2);
            $table->string('unit')->nullable();
            $table->unsignedInteger('item_order')->default(1);
        });
        Schema::connection('legacy')->create('item_tax', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('itemid');
            $table->string('rel_type');
            $table->string('taxname');
            $table->decimal('taxrate', 15, 2);
        });

        DB::connection('legacy')->table('options')->insert(['name' => 'number_padding_prefixes', 'value' => '4']);
        DB::connection('legacy')->table('clients')->insert(['userid' => 1, 'company' => 'Customer A']);
        DB::connection('legacy')->table('currencies')->insert([
            'id' => 1, 'name' => 'MYR', 'symbol' => 'RM', 'decimal_separator' => '.',
            'thousand_separator' => ',', 'placement' => 'before',
        ]);
    }

    public function test_authentication_and_row_level_ownership(): void
    {
        $staff = $this->staff();
        $own = $this->creditNote(1, $staff->getKey());
        $other = $this->creditNote(2, 999);

        $this->get('/admin/credit_notes')->assertRedirect();
        $this->actingAs($staff, 'staff')->get('/admin/credit_notes')->assertForbidden();
        $this->get('/admin/credit_notes/list_credit_notes/'.$own)->assertForbidden();

        $this->permission($staff, 'view_own');
        $this->get('/admin/credit_notes')->assertOk()->assertSee('CN-0001')->assertDontSee('CN-0002');
        $this->get('/admin/credit_notes/list_credit_notes/'.$own)->assertOk();
        $this->get('/admin/credit_notes/list_credit_notes/'.$other)->assertForbidden();
        $this->get('/admin/credit_notes?status=9')->assertSessionHasErrors('status');
    }

    public function test_total_less_applied_credits_and_refunds_is_exact_and_content_is_escaped(): void
    {
        $staff = $this->staff();
        $this->permission($staff, 'view');
        $noteId = $this->creditNote(7, 999, '1000.10');
        DB::connection('legacy')->table('credits')->insert([
            'credit_id' => $noteId, 'invoice_id' => 42, 'date' => '2026-02-02', 'amount' => '250.05',
        ]);
        DB::connection('legacy')->table('creditnote_refunds')->insert([
            'credit_note_id' => $noteId, 'refunded_on' => '2026-02-03', 'payment_mode' => 'Bank',
            'note' => '<script>Unsafe</script>', 'amount' => '100.02',
        ]);
        $itemId = DB::connection('legacy')->table('itemable')->insertGetId([
            'rel_id' => $noteId, 'rel_type' => 'credit_note', 'description' => 'Service',
            'qty' => '1.00', 'rate' => '1000.10', 'item_order' => 1,
        ]);
        DB::connection('legacy')->table('item_tax')->insert([
            'itemid' => $itemId, 'rel_type' => 'credit_note', 'taxname' => 'SST', 'taxrate' => '6.00',
        ]);

        $this->actingAs($staff, 'staff')->get('/admin/credit_notes')->assertOk()->assertSee('RM650.03');
        $this->get('/admin/credit_notes/list_credit_notes/'.$noteId)->assertOk()
            ->assertSee('CN-0007')->assertSee('RM650.03')->assertSee('SST')
            ->assertSee('&lt;script&gt;Unsafe&lt;/script&gt;', false)
            ->assertDontSee('<script>Unsafe</script>', false);
        $this->get('/admin/credit_notes?status=1&q=7')->assertOk()->assertSee('CN-0007');

        $note = CreditNote::query()->withSum('appliedCredits as applied_total', 'amount')
            ->withSum('refunds as refunded_total', 'amount')->findOrFail($noteId);
        $this->assertSame('650.03', app(SalesDocumentPresentation::class)->remainingCredit($note));
    }

    public function test_legacy_number_formats_and_negative_remaining_credit(): void
    {
        $id = $this->creditNote(9, 999, '0.01');
        DB::connection('legacy')->table('credits')->insert([
            'credit_id' => $id, 'invoice_id' => 42, 'date' => '2026-02-02', 'amount' => '0.02',
        ]);
        $note = CreditNote::query()->withSum('appliedCredits as applied_total', 'amount')
            ->withSum('refunds as refunded_total', 'amount')->findOrFail($id);
        $presentation = app(SalesDocumentPresentation::class);

        $this->assertSame('-0.01', $presentation->remainingCredit($note));
        $this->assertSame('RM-0.01', $presentation->money($note->currencyRecord()->first(), '-0.01'));
        $note->number_format = 2;
        $this->assertSame('CN-2026/0009', $presentation->creditNoteNumber($note, 4));
        $note->number_format = 3;
        $this->assertSame('CN-0009-26', $presentation->creditNoteNumber($note, 4));
        $note->number_format = 4;
        $this->assertSame('CN-0009/02/2026', $presentation->creditNoteNumber($note, 4));
    }

    public function test_refund_form_only_appears_when_financial_cutover_and_edit_permission_are_enabled(): void
    {
        $staff = $this->staff();
        $this->permission($staff, 'view');
        $noteId = $this->creditNote(12, $staff->getKey());
        DB::connection('legacy')->table('payment_modes')->insert([
            'id' => 1, 'name' => 'Bank transfer', 'active' => 1, 'expenses_only' => 0,
        ]);

        $this->actingAs($staff, 'staff')->get('/admin/credit_notes/list_credit_notes/'.$noteId)
            ->assertOk()->assertDontSee('Record refund');
        config([
            'legacy.database.read_only' => false,
            'legacy.database.writes_enabled' => true,
            'legacy.sales.refunds_enabled' => true,
        ]);
        $this->get('/admin/credit_notes/list_credit_notes/'.$noteId)
            ->assertOk()->assertDontSee('Record refund');
        $this->permission($staff, 'edit');
        $this->get('/admin/credit_notes/list_credit_notes/'.$noteId)
            ->assertOk()->assertSee('Record refund')->assertSee('Bank transfer');
    }

    private function staff(): Staff
    {
        $id = DB::connection('legacy')->table('staff')->insertGetId([
            'firstname' => 'Sales', 'lastname' => 'Staff', 'email' => uniqid('credit', true).'@example.test',
            'password' => 'unused', 'admin' => false,
        ]);

        return Staff::query()->findOrFail($id);
    }

    private function permission(Staff $staff, string $capability): void
    {
        DB::connection('legacy')->table('staff_permissions')->insert([
            'staff_id' => $staff->getKey(), 'feature' => 'credit_notes', 'capability' => $capability,
        ]);
    }

    private function creditNote(int $number, int $creator, string $total = '100.00'): int
    {
        return DB::connection('legacy')->table('creditnotes')->insertGetId([
            'clientid' => 1, 'currency' => 1, 'addedfrom' => $creator, 'number' => $number,
            'prefix' => 'CN-', 'number_format' => 1,
            'formatted_number' => 'CN-'.str_pad((string) $number, 4, '0', STR_PAD_LEFT),
            'status' => 1, 'date' => '2026-02-01', 'subtotal' => $total, 'total' => $total,
        ]);
    }
}
