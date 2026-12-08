<?php

namespace Tests\Feature;

use App\Application\Expenses\ExpenseTotals;
use App\Models\Currency;
use App\Models\Staff;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

final class ExpenseDirectoryTest extends TestCase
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
            $table->unsignedInteger('default_currency')->default(0);
        });
        Schema::connection('legacy')->create('projects', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('name');
            $table->unsignedInteger('clientid')->default(0);
        });
        Schema::connection('legacy')->create('invoices', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('status');
        });
        Schema::connection('legacy')->create('currencies', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('name');
            $table->string('symbol');
            $table->string('decimal_separator')->nullable();
            $table->string('thousand_separator')->nullable();
            $table->string('placement')->nullable();
            $table->boolean('isdefault')->default(false);
        });
        Schema::connection('legacy')->create('expenses_categories', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('name');
        });
        Schema::connection('legacy')->create('taxes', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('name');
            $table->decimal('taxrate', 5, 2);
        });
        Schema::connection('legacy')->create('payment_modes', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('name');
            $table->boolean('invoices_only')->default(false);
        });
        Schema::connection('legacy')->create('files', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('rel_id');
            $table->string('rel_type');
            $table->string('file_name');
            $table->string('filetype')->nullable();
            $table->string('attachment_key')->nullable();
            $table->unsignedInteger('staffid')->nullable();
            $table->unsignedInteger('contact_id')->default(0);
            $table->unsignedInteger('task_comment_id')->default(0);
            $table->boolean('visible_to_customer')->default(false);
            $table->dateTime('dateadded')->nullable();
        });
        Schema::connection('legacy')->create('customfields', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('fieldto');
            $table->boolean('active')->default(true);
            $table->boolean('only_admin')->default(false);
            $table->string('name')->default('');
            $table->string('type')->default('input');
            $table->text('options')->nullable();
            $table->boolean('required')->default(false);
            $table->text('default_value')->nullable();
            $table->unsignedInteger('field_order')->default(0);
        });
        Schema::connection('legacy')->create('customfieldsvalues', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('relid');
            $table->unsignedInteger('fieldid');
            $table->string('fieldto');
            $table->text('value');
        });
        Schema::connection('legacy')->create('activity_log', function (Blueprint $table): void {
            $table->increments('id');
            $table->text('description');
            $table->dateTime('date');
            $table->string('staffid')->nullable();
        });
        Schema::connection('legacy')->create('expenses', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('category');
            $table->unsignedInteger('currency');
            $table->decimal('amount', 11, 2);
            $table->unsignedInteger('tax')->nullable();
            $table->unsignedInteger('tax2')->default(0);
            $table->string('reference_no')->nullable();
            $table->text('note')->nullable();
            $table->string('expense_name')->nullable();
            $table->unsignedInteger('clientid')->default(0);
            $table->unsignedInteger('project_id')->default(0);
            $table->boolean('billable')->default(false);
            $table->unsignedInteger('invoiceid')->nullable();
            $table->string('paymentmode')->nullable();
            $table->date('date');
            $table->boolean('recurring')->default(false);
            $table->unsignedInteger('repeat_every')->nullable();
            $table->string('recurring_type')->nullable();
            $table->unsignedInteger('cycles')->default(0);
            $table->boolean('custom_recurring')->default(false);
            $table->boolean('create_invoice_billable')->default(false);
            $table->boolean('send_invoice_to_customer')->default(false);
            $table->unsignedInteger('recurring_from')->nullable();
            $table->date('last_recurring_date')->nullable();
            $table->unsignedInteger('total_cycles')->default(0);
            $table->dateTime('dateadded')->nullable();
            $table->unsignedInteger('addedfrom');
        });

        DB::connection('legacy')->table('expenses_categories')->insert(['id' => 1, 'name' => 'Travel']);
        DB::connection('legacy')->table('clients')->insert(['userid' => 1, 'company' => 'Client A']);
        DB::connection('legacy')->table('currencies')->insert([
            'id' => 1, 'name' => 'MYR', 'symbol' => 'RM', 'decimal_separator' => '.',
            'thousand_separator' => ',', 'placement' => 'before', 'isdefault' => 1,
        ]);
        DB::connection('legacy')->table('taxes')->insert([
            ['id' => 1, 'name' => 'SST', 'taxrate' => '6.00'],
            ['id' => 2, 'name' => 'Service', 'taxrate' => '2.50'],
        ]);
    }

    public function test_expenses_require_login_and_permission_and_own_scope_applies_to_detail(): void
    {
        $staff = $this->staff();
        $own = $this->expense($staff->getKey(), 'Own receipt');
        $other = $this->expense(999, 'Private receipt');

        $this->get('/admin/expenses')->assertRedirect();
        $this->actingAs($staff, 'staff')->get('/admin/expenses')->assertForbidden();
        $this->permission($staff, 'view_own');
        $this->get('/admin/expenses/list_expenses')->assertOk()->assertSee('Own receipt')->assertDontSee('Private receipt');
        $this->get('/admin/expenses/list_expenses/'.$own)->assertOk();
        $this->get('/admin/expenses/list_expenses/'.$other)->assertForbidden();
    }

    public function test_expense_filters_tax_total_and_escaped_note(): void
    {
        $staff = $this->staff();
        $this->permission($staff, 'view');
        $id = $this->expense(999, '<script>alert(1)</script>', [
            'amount' => '100.05', 'tax' => 1, 'tax2' => 2, 'billable' => 1,
            'note' => '<script>Unsafe</script><br />Second line',
        ]);
        $this->expense(999, 'Filtered out', ['date' => '2025-01-02', 'billable' => 0]);

        $this->actingAs($staff, 'staff')->get('/admin/expenses?year=2026&billable=1&category=1')
            ->assertOk()->assertSee('RM108.55')->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false)
            ->assertDontSee('Filtered out')->assertDontSee('<script>alert(1)</script>', false);
        $this->get('/admin/expenses/list_expenses/'.$id)
            ->assertOk()->assertSee('RM100.05')->assertSee('RM108.55')->assertSee('SST')
            ->assertSee('&lt;script&gt;Unsafe&lt;/script&gt;', false)->assertDontSee('<script>Unsafe</script>', false);
        $this->get('/admin/expenses?year=1800')->assertSessionHasErrors('year');
    }

    public function test_expense_totals_preserve_own_scope_currency_year_and_billable_buckets(): void
    {
        $staff = $this->staff();
        $this->permission($staff, 'view_own');
        DB::connection('legacy')->table('currencies')->insert([
            'id' => 2, 'name' => 'USD', 'symbol' => '$', 'isdefault' => 0,
        ]);
        DB::connection('legacy')->table('invoices')->insert([
            ['id' => 21, 'status' => 2], ['id' => 22, 'status' => 1],
        ]);
        $this->expense($staff->getKey(), 'Unbilled', ['amount' => '100.00', 'tax' => 1, 'billable' => 1]);
        $this->expense($staff->getKey(), 'Not billable', ['amount' => '50.00', 'billable' => 0]);
        $this->expense($staff->getKey(), 'Paid invoice', ['amount' => '20.00', 'billable' => 1, 'invoiceid' => 21]);
        $this->expense($staff->getKey(), 'Open invoice', ['amount' => '30.00', 'billable' => 1, 'invoiceid' => 22]);
        $this->expense(999, 'Other staff', ['amount' => '1000.00']);
        $this->expense($staff->getKey(), 'Last year', ['amount' => '80.00', 'date' => '2025-05-01']);
        $this->expense($staff->getKey(), 'Foreign', ['amount' => '40.00', 'currency' => 2]);

        $totals = app(ExpenseTotals::class)->calculate($staff, Currency::query()->findOrFail(1), 2026);
        $this->assertSame(['count' => 4, 'amount' => '206.00'], $totals['all']);
        $this->assertSame(['count' => 3, 'amount' => '156.00'], $totals['billable']);
        $this->assertSame(['count' => 1, 'amount' => '50.00'], $totals['non_billable']);
        $this->assertSame(['count' => 1, 'amount' => '20.00'], $totals['billed']);
        $this->assertSame(['count' => 1, 'amount' => '106.00'], $totals['unbilled']);

        $this->actingAs($staff, 'staff')->get('/admin/expenses?year=2026')->assertOk()
            ->assertSee('Expense totals for 2026')->assertSee('RM206.00')
            ->assertDontSee('RM1,206.00');
        $this->get('/admin/expenses?year=2026&summary_currency=2')->assertOk()
            ->assertSee('$40.00')->assertSee('1 records');
        $this->get('/admin/expenses?year=2025')->assertOk()->assertSee('RM80.00');

        $this->permission($staff, 'view');
        $allStaff = app(ExpenseTotals::class)->calculate($staff, Currency::query()->findOrFail(1), 2026);
        $this->assertSame('1206.00', $allStaff['all']['amount']);
    }

    public function test_expense_totals_round_after_adding_unrounded_legacy_tax_amounts(): void
    {
        $staff = $this->staff();
        $this->permission($staff, 'view_own');
        for ($i = 0; $i < 100; $i++) {
            $this->expense($staff->getKey(), 'Tiny expense', ['amount' => '0.01', 'tax' => 1, 'billable' => 1]);
        }

        $totals = app(ExpenseTotals::class)->calculate($staff, Currency::query()->findOrFail(1), 2026);
        $this->assertSame(['count' => 100, 'amount' => '1.06'], $totals['all']);
        $this->assertSame('1.06', $totals['unbilled']['amount']);
    }

    public function test_expense_totals_customer_filter_and_currency_input_are_scoped(): void
    {
        $staff = $this->staff();
        $this->permission($staff, 'view_own');
        DB::connection('legacy')->table('currencies')->insert([
            'id' => 2, 'name' => 'USD', 'symbol' => '$', 'isdefault' => 0,
        ]);
        DB::connection('legacy')->table('clients')->insert([
            'userid' => 2, 'company' => 'Client B', 'default_currency' => 2,
        ]);
        $this->expense($staff->getKey(), 'Client A expense', ['amount' => '30.00']);
        $this->expense($staff->getKey(), 'Client B expense', ['amount' => '70.00', 'clientid' => 2, 'currency' => 2]);

        $filtered = app(ExpenseTotals::class)->calculate($staff, Currency::query()->findOrFail(1), 2026, 1);
        $this->assertSame(['count' => 1, 'amount' => '30.00'], $filtered['all']);
        $this->actingAs($staff, 'staff')->get('/admin/expenses?year=2026&client_id=1')
            ->assertOk()->assertSee('RM30.00')->assertDontSee('Client B expense');
        $this->get('/admin/expenses?year=2026&client_id=2')
            ->assertOk()->assertSee('Expense totals for 2026 · USD')->assertSee('$70.00');
        $this->get('/admin/expenses?summary_currency=999')->assertSessionHasErrors('summary_currency');
    }

    public function test_receipt_download_is_authorized_and_confined_to_expense_directory(): void
    {
        $staff = $this->staff();
        $this->permission($staff, 'view_own');
        $own = $this->expense($staff->getKey(), 'Own');
        $other = $this->expense(999, 'Other');
        $ownFile = DB::connection('legacy')->table('files')->insertGetId([
            'rel_id' => $own, 'rel_type' => 'expense', 'file_name' => 'receipt.txt',
        ]);
        $otherFile = DB::connection('legacy')->table('files')->insertGetId([
            'rel_id' => $other, 'rel_type' => 'expense', 'file_name' => 'private.txt',
        ]);
        $unsafeFile = DB::connection('legacy')->table('files')->insertGetId([
            'rel_id' => $own, 'rel_type' => 'expense', 'file_name' => '../secret.txt',
        ]);
        $root = storage_path('framework/testing/mc-expense-'.bin2hex(random_bytes(8)));
        File::ensureDirectoryExists($root.'/attachments/expenses/'.$own);
        File::put($root.'/attachments/expenses/'.$own.'/receipt.txt', 'Expense receipt');
        config(['filesystems.disks.local.root' => $root]);
        Storage::forgetDisk('local');

        try {
            $this->actingAs($staff, 'staff')->get('/admin/expenses/receipt/'.$ownFile)
                ->assertOk()->assertDownload('receipt.txt');
            $this->get('/admin/expenses/receipt/'.$otherFile)->assertNotFound();
            $this->get('/admin/expenses/receipt/'.$unsafeFile)->assertNotFound();
        } finally {
            File::deleteDirectory($root);
        }
    }

    public function test_negative_legacy_expense_amount_keeps_its_sign_with_tax(): void
    {
        $staff = $this->staff();
        $this->permission($staff, 'view');
        $this->expense($staff->getKey(), 'Adjustment', ['amount' => '-10.00', 'tax' => 1]);

        $this->actingAs($staff, 'staff')->get('/admin/expenses')->assertOk()->assertSee('RM-10.60');
    }

    public function test_recurring_children_follow_the_same_own_visibility_scope(): void
    {
        $staff = $this->staff();
        $this->permission($staff, 'view_own');
        $parent = $this->expense($staff->getKey(), 'Recurring parent', ['recurring' => 1]);
        $this->expense($staff->getKey(), 'Visible child', ['recurring_from' => $parent]);
        $this->expense(999, 'Hidden child', ['recurring_from' => $parent]);

        $this->actingAs($staff, 'staff')->get('/admin/expenses/list_expenses/'.$parent)
            ->assertOk()->assertSee('Visible child')->assertDontSee('Hidden child');
    }

    public function test_billable_status_distinguishes_unbilled_created_and_paid_invoices(): void
    {
        $staff = $this->staff();
        $this->permission($staff, 'view');
        $this->expense($staff->getKey(), 'Unbilled expense', ['billable' => 1]);
        DB::connection('legacy')->table('invoices')->insert([
            ['id' => 21, 'status' => 1],
            ['id' => 22, 'status' => 2],
        ]);
        $this->expense($staff->getKey(), 'Created expense', ['billable' => 1, 'invoiceid' => 21]);
        $this->expense($staff->getKey(), 'Billed expense', ['billable' => 1, 'invoiceid' => 22]);

        $this->actingAs($staff, 'staff')->get('/admin/expenses')->assertOk()
            ->assertSee('<td>Unbilled</td>', false)
            ->assertSee('<td>Invoice created</td>', false)
            ->assertSee('<td>Billed</td>', false);
    }

    public function test_expense_receipt_upload_download_and_recoverable_delete(): void
    {
        $staff = $this->staff();
        $this->permission($staff, 'view_own');
        $this->permission($staff, 'edit_own');
        $expense = $this->expense($staff->getKey(), 'Receipt upload');
        DB::connection('legacy')->table('options')->insert(['name' => 'allowed_files', 'value' => '.pdf,.txt']);
        $root = storage_path('framework/testing/mc-expense-write-'.bin2hex(random_bytes(8)));
        File::ensureDirectoryExists($root);
        config(['filesystems.disks.local.root' => $root, 'legacy.database.writes_enabled' => true,
            'legacy.database.read_only' => false, 'legacy.expenses.receipt_writes_enabled' => true]);
        Storage::forgetDisk('local');

        try {
            $url = '/admin/expenses/list_expenses/'.$expense.'/receipt';
            $this->actingAs($staff, 'staff')->get('/admin/expenses/list_expenses/'.$expense)
                ->assertOk()->assertSee('Upload receipt');
            $this->post($url, ['file' => UploadedFile::fake()->createWithContent('receipt.txt', 'Private receipt')])
                ->assertSessionHasNoErrors()->assertRedirect();
            $receipt = DB::connection('legacy')->table('files')->first();
            $this->assertSame($expense, $receipt->rel_id);
            $this->assertSame('expense', $receipt->rel_type);
            $this->assertSame($staff->getKey(), $receipt->staffid);
            $this->assertSame('Private receipt', File::get($root.'/attachments/expenses/'.$expense.'/'.$receipt->file_name));
            $this->get('/admin/expenses/receipt/'.$receipt->id)->assertOk()->assertDownload($receipt->file_name);
            $this->post($url, ['file' => UploadedFile::fake()->createWithContent('second.txt', 'Duplicate')])
                ->assertStatus(409);
            $this->assertDatabaseCount('files', 1, 'legacy');
            $this->delete($url)->assertRedirect();
            $this->assertDatabaseCount('files', 0, 'legacy');
            $this->assertCount(1, File::allFiles($root.'/attachment-trash/expenses/'.$expense));
        } finally {
            File::deleteDirectory($root);
        }
    }

    public function test_expense_receipt_write_requires_flag_edit_scope_and_allowed_extension(): void
    {
        $staff = $this->staff();
        $this->permission($staff, 'view_own');
        $expense = $this->expense($staff->getKey(), 'Protected receipt');
        $hidden = $this->expense(999, 'Hidden receipt');
        DB::connection('legacy')->table('options')->insert(['name' => 'allowed_files', 'value' => '.pdf']);
        config(['legacy.database.writes_enabled' => true, 'legacy.database.read_only' => false]);
        $data = ['file' => UploadedFile::fake()->createWithContent('blocked.txt', 'No')];
        $url = '/admin/expenses/list_expenses/'.$expense.'/receipt';

        $this->actingAs($staff, 'staff')->post($url, $data)->assertServiceUnavailable();
        config(['legacy.expenses.receipt_writes_enabled' => true]);
        $this->post($url, $data)->assertForbidden();
        $this->permission($staff, 'edit_own');
        $this->post('/admin/expenses/list_expenses/'.$hidden.'/receipt', $data)->assertForbidden();
        $this->post($url, $data)->assertSessionHasErrors('file');
        $this->assertDatabaseCount('files', 0, 'legacy');
    }

    public function test_expense_receipt_database_failure_removes_private_binary(): void
    {
        $staff = $this->staff();
        $this->permission($staff, 'view_own');
        $this->permission($staff, 'edit_own');
        $expense = $this->expense($staff->getKey(), 'Rollback receipt');
        DB::connection('legacy')->table('options')->insert(['name' => 'allowed_files', 'value' => '.txt']);
        $root = storage_path('framework/testing/mc-expense-rollback-'.bin2hex(random_bytes(8)));
        File::ensureDirectoryExists($root);
        config(['filesystems.disks.local.root' => $root, 'legacy.database.writes_enabled' => true,
            'legacy.database.read_only' => false, 'legacy.expenses.receipt_writes_enabled' => true]);
        Storage::forgetDisk('local');
        DB::connection('legacy')->unprepared("CREATE TRIGGER reject_expense_receipt BEFORE INSERT ON tblfiles BEGIN SELECT RAISE(ABORT, 'metadata failed'); END");

        try {
            $this->actingAs($staff, 'staff')->post('/admin/expenses/list_expenses/'.$expense.'/receipt', [
                'file' => UploadedFile::fake()->createWithContent('receipt.txt', 'Temporary'),
            ])->assertInternalServerError();
            $this->assertSame([], Storage::disk('local')->allFiles('attachments/expenses/'.$expense));
        } finally {
            File::deleteDirectory($root);
        }
    }

    public function test_expense_copy_is_gated_and_copies_fields_custom_values_and_activity(): void
    {
        $staff = $this->staff();
        $this->permission($staff, 'view_own');
        $this->permission($staff, 'create');
        $original = $this->expense($staff->getKey(), 'Copy me', [
            'invoiceid' => 22, 'recurring_from' => 12, 'total_cycles' => 3,
            'last_recurring_date' => '2026-02-02', 'reference_no' => 'REF-1',
        ]);
        DB::connection('legacy')->table('customfields')->insert([
            ['id' => 1, 'fieldto' => 'expenses', 'active' => 1, 'only_admin' => 0],
            ['id' => 2, 'fieldto' => 'expenses', 'active' => 0, 'only_admin' => 0],
            ['id' => 3, 'fieldto' => 'expenses', 'active' => 1, 'only_admin' => 1],
        ]);
        foreach ([1 => 'Value', 2 => 'Inactive', 3 => 'Admin only'] as $field => $value) {
            DB::connection('legacy')->table('customfieldsvalues')->insert([
                'relid' => $original, 'fieldid' => $field, 'fieldto' => 'expenses', 'value' => $value,
            ]);
        }

        $this->actingAs($staff, 'staff')->post('/admin/expenses/copy/'.$original)->assertStatus(503);
        $this->get('/admin/expenses/list_expenses/'.$original)->assertOk()->assertDontSee('Copy expense');
        $this->assertDatabaseCount('expenses', 1, 'legacy');

        config(['legacy.database.writes_enabled' => true, 'legacy.expenses.copy_enabled' => true]);
        $this->post('/admin/expenses/copy/'.$original)->assertStatus(503);
        $this->get('/admin/expenses/list_expenses/'.$original)->assertOk()->assertDontSee('Copy expense');
        config(['legacy.database.read_only' => false, 'legacy.expenses.copy_enabled' => false]);
        $this->post('/admin/expenses/copy/'.$original)->assertStatus(503);
        config(['legacy.expenses.copy_enabled' => true]);
        $this->get('/admin/expenses/list_expenses/'.$original)->assertOk()->assertSee('Copy expense');
        $this->post('/admin/expenses/copy/'.$original)->assertRedirect('/admin/expenses/list_expenses/2');

        $this->assertDatabaseHas('expenses', [
            'id' => 2, 'expense_name' => 'Copy me', 'reference_no' => 'REF-1',
            'invoiceid' => null, 'recurring_from' => null, 'total_cycles' => 0,
            'last_recurring_date' => null, 'addedfrom' => $staff->getKey(),
        ], 'legacy');
        $this->assertDatabaseHas('customfieldsvalues', [
            'relid' => 2, 'fieldid' => 1, 'fieldto' => 'expenses', 'value' => 'Value',
        ], 'legacy');
        $this->assertSame(1, DB::connection('legacy')->table('customfieldsvalues')->where('relid', 2)->count());
        $this->assertDatabaseHas('activity_log', [
            'description' => 'Expense Copied [ExpenseID'.$original.', NewExpenseID: 2]',
            'staffid' => 'Expense Staff',
        ], 'legacy');
    }

    public function test_expense_copy_rejects_missing_permission_and_invisible_source(): void
    {
        $staff = $this->staff();
        $own = $this->expense($staff->getKey(), 'Own');
        $other = $this->expense(999, 'Other');
        config([
            'legacy.database.writes_enabled' => true,
            'legacy.database.read_only' => false,
            'legacy.expenses.copy_enabled' => true,
        ]);
        $this->actingAs($staff, 'staff')->post('/admin/expenses/copy/'.$own)->assertForbidden();
        $this->permission($staff, 'create');
        $this->post('/admin/expenses/copy/'.$own)->assertForbidden();
        $this->permission($staff, 'view_own');
        $this->post('/admin/expenses/copy/'.$other)->assertForbidden();
        $this->assertDatabaseCount('expenses', 2, 'legacy');
    }

    public function test_expense_copy_rolls_back_if_activity_logging_fails(): void
    {
        $staff = $this->staff();
        $this->permission($staff, 'view_own');
        $this->permission($staff, 'create');
        $original = $this->expense($staff->getKey(), 'Rollback source');
        config([
            'legacy.database.writes_enabled' => true,
            'legacy.database.read_only' => false,
            'legacy.expenses.copy_enabled' => true,
        ]);
        Schema::connection('legacy')->drop('activity_log');

        try {
            $this->actingAs($staff, 'staff')->post('/admin/expenses/copy/'.$original);
        } catch (QueryException) {
            // The request fails, but no partial financial record is committed.
        }

        $this->assertDatabaseCount('expenses', 1, 'legacy');
    }

    public function test_one_off_expense_create_is_gated_and_saves_custom_fields_atomically(): void
    {
        $staff = $this->staff();
        $this->permission($staff, 'create');
        $this->permission($staff, 'view_own');
        DB::connection('legacy')->table('customfields')->insert([
            'id' => 7, 'fieldto' => 'expenses', 'active' => 1, 'only_admin' => 0,
            'name' => 'Cost center', 'type' => 'select', 'options' => 'Office,Travel',
            'required' => 1, 'field_order' => 1,
        ]);
        $data = $this->recordData(['custom_fields' => ['expenses' => [7 => 'Travel']]]);

        $this->actingAs($staff, 'staff')->get('/admin/expenses/expense')->assertOk()->assertSee('Cost center');
        $this->post('/admin/expenses/expense', $data)->assertServiceUnavailable();
        $this->assertDatabaseCount('expenses', 0, 'legacy');
        config(['legacy.database.writes_enabled' => true, 'legacy.database.read_only' => false,
            'legacy.expenses.record_writes_enabled' => true]);
        $this->post('/admin/expenses/expense', $data)->assertRedirect('/admin/expenses/list_expenses/1');
        $this->assertDatabaseHas('expenses', [
            'id' => 1, 'category' => 1, 'currency' => 1, 'amount' => '120.50', 'tax' => 1,
            'tax2' => 2, 'clientid' => 1, 'billable' => 1, 'recurring' => 0,
            'expense_name' => 'Travel cost', 'addedfrom' => $staff->getKey(),
        ], 'legacy');
        $this->assertDatabaseHas('customfieldsvalues', [
            'relid' => 1, 'fieldid' => 7, 'fieldto' => 'expenses', 'value' => 'Travel',
        ], 'legacy');
        $this->assertDatabaseHas('activity_log', ['description' => 'New Expense Added [1]'], 'legacy');
        $this->get('/admin/expenses/list_expenses/1')->assertOk()->assertSee('Travel cost');
    }

    public function test_one_off_expense_edit_requires_scope_and_rejects_invoiced_or_recurring_records(): void
    {
        $staff = $this->staff();
        $this->permission($staff, 'edit_own');
        $this->permission($staff, 'view_own');
        $own = $this->expense($staff->getKey(), 'Original');
        $other = $this->expense(999, 'Private');
        $invoiced = $this->expense($staff->getKey(), 'Invoiced', ['invoiceid' => 4]);
        $recurring = $this->expense($staff->getKey(), 'Recurring', ['recurring' => 1]);
        config(['legacy.database.writes_enabled' => true, 'legacy.database.read_only' => false,
            'legacy.expenses.record_writes_enabled' => true]);

        $this->actingAs($staff, 'staff')->get('/admin/expenses/expense/'.$own)->assertOk();
        $this->get('/admin/expenses/expense/'.$other)->assertForbidden();
        $this->put('/admin/expenses/expense/'.$other, $this->recordData())->assertForbidden();
        $this->get('/admin/expenses/expense/'.$invoiced)->assertStatus(409);
        $this->put('/admin/expenses/expense/'.$invoiced, $this->recordData())->assertStatus(409);
        $this->get('/admin/expenses/expense/'.$recurring)->assertStatus(409);
        $this->put('/admin/expenses/expense/'.$own, $this->recordData(['expense_name' => 'Changed']))
            ->assertRedirect('/admin/expenses/list_expenses/'.$own);
        $this->assertDatabaseHas('expenses', ['id' => $own, 'expense_name' => 'Changed'], 'legacy');
        $this->assertDatabaseHas('expenses', ['id' => $other, 'expense_name' => 'Private'], 'legacy');
    }

    public function test_expense_create_rejects_invalid_choices_and_hidden_required_fields(): void
    {
        $staff = $this->staff();
        $this->permission($staff, 'create');
        config(['legacy.database.writes_enabled' => true, 'legacy.database.read_only' => false,
            'legacy.expenses.record_writes_enabled' => true]);
        DB::connection('legacy')->table('projects')->insert(['id' => 4, 'name' => 'Different client', 'clientid' => 2]);
        $this->actingAs($staff, 'staff')->post('/admin/expenses/expense', $this->recordData(['project_id' => 4]))
            ->assertSessionHasErrors('project_id');
        $this->post('/admin/expenses/expense', $this->recordData(['tax2' => 1]))
            ->assertSessionHasErrors('tax2');
        $this->post('/admin/expenses/expense', $this->recordData(['billable' => 1, 'clientid' => null]))
            ->assertSessionHasErrors('clientid');
        $this->post('/admin/expenses/expense', $this->recordData(['invoiceid' => 10]))
            ->assertSessionHasErrors('invoiceid');
        DB::connection('legacy')->table('customfields')->insert([
            'id' => 8, 'fieldto' => 'expenses', 'active' => 1, 'only_admin' => 1,
            'name' => 'Admin field', 'type' => 'input', 'required' => 1,
        ]);
        $this->post('/admin/expenses/expense', $this->recordData())->assertServiceUnavailable();
        $this->assertDatabaseCount('expenses', 0, 'legacy');
    }

    public function test_expense_create_rolls_back_record_and_custom_fields_when_activity_logging_fails(): void
    {
        $staff = $this->staff();
        $this->permission($staff, 'create');
        config(['legacy.database.writes_enabled' => true, 'legacy.database.read_only' => false,
            'legacy.expenses.record_writes_enabled' => true]);
        DB::connection('legacy')->table('customfields')->insert([
            'id' => 9, 'fieldto' => 'expenses', 'active' => 1, 'only_admin' => 0,
            'name' => 'Reference field', 'type' => 'input', 'required' => 0,
        ]);
        Schema::connection('legacy')->drop('activity_log');

        try {
            $this->actingAs($staff, 'staff')->post('/admin/expenses/expense', $this->recordData([
                'custom_fields' => ['expenses' => [9 => 'Cost A']],
            ]));
        } catch (QueryException) {
            // The insert fails after the record and custom field write, so both must roll back.
        }

        $this->assertDatabaseCount('expenses', 0, 'legacy');
        $this->assertDatabaseCount('customfieldsvalues', 0, 'legacy');
    }

    /** @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    private function recordData(array $overrides = []): array
    {
        return array_replace([
            'category' => 1, 'currency' => 1, 'amount' => '120.50', 'date' => '2026-09-28',
            'tax' => 1, 'tax2' => 2, 'clientid' => 1, 'billable' => 1,
            'expense_name' => 'Travel cost', 'note' => 'Receipt retained separately',
        ], $overrides);
    }

    private function staff(): Staff
    {
        $id = DB::connection('legacy')->table('staff')->insertGetId([
            'firstname' => 'Expense', 'lastname' => 'Staff', 'email' => uniqid('expense', true).'@example.test',
            'password' => 'unused', 'admin' => false,
        ]);

        return Staff::query()->findOrFail($id);
    }

    private function permission(Staff $staff, string $capability): void
    {
        DB::connection('legacy')->table('staff_permissions')->insert([
            'staff_id' => $staff->getKey(), 'feature' => 'expenses', 'capability' => $capability,
        ]);
    }

    /** @param array<string, mixed> $attributes */
    private function expense(int $creator, string $name, array $attributes = []): int
    {
        return DB::connection('legacy')->table('expenses')->insertGetId(array_replace([
            'category' => 1, 'currency' => 1, 'amount' => '100.00', 'tax' => 0, 'tax2' => 0,
            'expense_name' => $name, 'clientid' => 1, 'date' => '2026-02-01', 'addedfrom' => $creator,
        ], $attributes));
    }
}
