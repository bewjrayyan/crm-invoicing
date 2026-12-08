<?php

namespace Tests\Feature;

use App\Application\Sales\InvoicePresentation;
use App\Models\Contact;
use App\Models\Invoice;
use App\Models\InvoicePayment;
use App\Models\Staff;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class InvoiceDirectoryTest extends TestCase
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
            $table->string('value')->nullable();
        });
        Schema::connection('legacy')->create('clients', function (Blueprint $table): void {
            $table->increments('userid');
            $table->string('company');
            $table->boolean('active')->default(true);
            $table->unsignedInteger('default_currency')->default(0);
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
            $table->string('shipping_street')->nullable();
            $table->string('shipping_city')->nullable();
            $table->string('shipping_state')->nullable();
            $table->string('shipping_zip')->nullable();
            $table->unsignedInteger('shipping_country')->default(0);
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
        Schema::connection('legacy')->create('invoices', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('clientid');
            $table->unsignedInteger('currency');
            $table->unsignedInteger('addedfrom');
            $table->unsignedInteger('sale_agent')->default(0);
            $table->unsignedInteger('number');
            $table->string('prefix')->nullable();
            $table->unsignedInteger('number_format')->default(1);
            $table->string('formatted_number')->nullable();
            $table->unsignedInteger('status')->default(1);
            $table->date('date');
            $table->date('duedate')->nullable();
            $table->decimal('subtotal', 11, 2);
            $table->decimal('total_tax', 11, 2)->default(0);
            $table->decimal('total', 11, 2);
            $table->string('deleted_customer_name')->nullable();
            $table->text('clientnote')->nullable();
            $table->text('terms')->nullable();
            $table->dateTime('datecreated')->nullable();
            $table->string('hash')->nullable();
            $table->decimal('adjustment', 11, 2)->nullable();
            $table->decimal('discount_percent', 11, 2)->default(0);
            $table->decimal('discount_total', 11, 2)->default(0);
            $table->string('discount_type')->default('before_tax');
            $table->text('adminnote')->nullable();
            $table->text('allowed_payment_modes')->nullable();
            $table->string('billing_street')->nullable();
            $table->string('billing_city')->nullable();
            $table->string('billing_state')->nullable();
            $table->string('billing_zip')->nullable();
            $table->unsignedInteger('billing_country')->nullable();
            $table->string('shipping_street')->nullable();
            $table->string('shipping_city')->nullable();
            $table->string('shipping_state')->nullable();
            $table->string('shipping_zip')->nullable();
            $table->unsignedInteger('shipping_country')->nullable();
            $table->boolean('include_shipping')->default(false);
            $table->boolean('show_shipping_on_invoice')->default(true);
            $table->unsignedInteger('show_quantity_as')->default(1);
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
            $table->boolean('is_optional')->default(false);
            $table->boolean('is_selected')->default(true);
        });
        Schema::connection('legacy')->create('item_tax', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('itemid');
            $table->unsignedInteger('rel_id');
            $table->string('rel_type');
            $table->string('taxname');
            $table->decimal('taxrate', 15, 2);
        });
        Schema::connection('legacy')->create('taxes', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('name');
            $table->decimal('taxrate', 11, 2);
        });
        Schema::connection('legacy')->create('related_items', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('item_id');
        });
        Schema::connection('legacy')->create('invoicepaymentrecords', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('invoiceid');
            $table->decimal('amount', 11, 2);
            $table->date('date');
            $table->string('paymentmode')->nullable();
            $table->string('paymentmethod')->nullable();
            $table->string('transactionid')->nullable();
            $table->text('note')->nullable();
            $table->dateTime('daterecorded')->nullable();
        });
        Schema::connection('legacy')->create('payment_modes', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('name');
            $table->boolean('active')->default(true);
            $table->boolean('expenses_only')->default(false);
            $table->boolean('selected_by_default')->default(false);
        });
        Schema::connection('legacy')->create('activity_log', function (Blueprint $table): void {
            $table->increments('id');
            $table->text('description');
            $table->dateTime('date');
            $table->string('staffid')->nullable();
        });
        Schema::connection('legacy')->create('credits', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('invoice_id');
            $table->unsignedInteger('credit_id');
            $table->decimal('amount', 15, 2);
            $table->date('date');
        });
        Schema::connection('legacy')->create('sales_activity', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('rel_type');
            $table->unsignedInteger('rel_id');
            $table->text('description');
            $table->text('additional_data')->nullable();
            $table->string('staffid')->nullable();
            $table->string('full_name')->nullable();
            $table->dateTime('date');
        });
        Schema::connection('legacy')->create('reminders', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('rel_type');
            $table->unsignedInteger('rel_id');
            $table->unsignedInteger('staff');
            $table->unsignedInteger('creator');
            $table->text('description')->nullable();
            $table->dateTime('date');
            $table->boolean('isnotified')->default(false);
        });
        Schema::connection('legacy')->create('notes', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('rel_type');
            $table->unsignedInteger('rel_id');
            $table->text('description')->nullable();
            $table->dateTime('dateadded');
            $table->unsignedInteger('addedfrom');
        });
        Schema::connection('legacy')->create('tracked_mails', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('rel_type');
            $table->unsignedInteger('rel_id');
            $table->string('subject')->nullable();
            $table->string('email');
            $table->dateTime('date');
        });
        Schema::connection('legacy')->create('views_tracking', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('rel_type');
            $table->unsignedInteger('rel_id');
            $table->dateTime('date');
            $table->string('view_ip');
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
            $table->string('external')->nullable();
            $table->boolean('visible_to_customer')->default(false);
            $table->dateTime('dateadded');
        });

        DB::connection('legacy')->table('options')->insert([
            ['name' => 'number_padding_prefixes', 'value' => '4'],
            ['name' => 'allow_staff_view_invoices_assigned', 'value' => '0'],
            ['name' => 'invoice_prefix', 'value' => 'INV-'],
            ['name' => 'invoice_number_format', 'value' => '1'],
            ['name' => 'next_invoice_number', 'value' => '25'],
        ]);
        DB::connection('legacy')->table('clients')->insert(['userid' => 1, 'company' => 'Client A']);
        DB::connection('legacy')->table('currencies')->insert([
            'id' => 1, 'name' => 'MYR', 'symbol' => 'RM', 'decimal_separator' => '.',
            'thousand_separator' => ',', 'placement' => 'before',
        ]);
        DB::connection('legacy')->table('payment_modes')->insert(['id' => 1, 'name' => 'Bank Transfer']);
    }

    public function test_invoice_directory_requires_login_and_permission(): void
    {
        $this->get('/admin/invoices')->assertRedirect();
        $invoice = $this->invoice();
        $this->actingAs($this->staff(), 'staff')->get('/admin/invoices')->assertForbidden();
        $this->get('/admin/invoices/list_invoices/'.$invoice)->assertForbidden();
    }

    public function test_own_and_assigned_visibility_matches_legacy_rules(): void
    {
        $staff = $this->staff();
        $other = $this->staff();
        $own = $this->invoice(number: 11, creator: $staff->getKey());
        $assigned = $this->invoice(number: 12, creator: $other->getKey(), agent: $staff->getKey());
        $hidden = $this->invoice(number: 13, creator: $other->getKey());
        $this->permission($staff, 'view_own');

        $this->actingAs($staff, 'staff')->get('/admin/invoices')->assertOk()
            ->assertSee('INV-0011')->assertDontSee('INV-0012')->assertDontSee('INV-0013');
        $this->get('/admin/invoices/list_invoices/'.$own)->assertOk();
        $this->get('/admin/invoices/list_invoices/'.$assigned)->assertForbidden();
        DB::connection('legacy')->table('options')->where('name', 'allow_staff_view_invoices_assigned')->update(['value' => '1']);
        $this->get('/admin/invoices')->assertOk()->assertSee('INV-0012')->assertDontSee('INV-0013');
        $this->get('/admin/invoices/list_invoices/'.$assigned)->assertOk();
        $this->get('/admin/invoices/list_invoices/'.$hidden)->assertForbidden();
    }

    public function test_global_view_can_filter_and_invoice_details_show_exact_balance(): void
    {
        $staff = $this->staff();
        $this->permission($staff, 'view');
        $invoice = $this->invoice(number: 20, total: '1000.10');
        $this->invoice(number: 21, status: 6);
        DB::connection('legacy')->table('invoicepaymentrecords')->insert([
            'invoiceid' => $invoice, 'amount' => '250.05', 'date' => '2026-02-02', 'paymentmode' => '1',
        ]);
        DB::connection('legacy')->table('credits')->insert([
            'invoice_id' => $invoice, 'credit_id' => 4, 'amount' => '100.02', 'date' => '2026-02-03',
        ]);
        $item = DB::connection('legacy')->table('itemable')->insertGetId([
            'rel_id' => $invoice, 'rel_type' => 'invoice', 'description' => '<script>Unsafe</script>',
            'qty' => '1.00', 'rate' => '1000.10', 'item_order' => 1,
        ]);
        DB::connection('legacy')->table('item_tax')->insert([
            'itemid' => $item, 'rel_id' => $invoice, 'rel_type' => 'invoice', 'taxname' => 'SST', 'taxrate' => '6.00',
        ]);

        $this->actingAs($staff, 'staff')->get('/admin/invoices?status=1')->assertOk()
            ->assertSee('INV-0020')->assertDontSee('INV-DRAFT');
        $this->get('/admin/invoices/list_invoices/'.$invoice)->assertOk()
            ->assertSee('RM650.03')->assertSee('SST')->assertSee('&lt;script&gt;Unsafe&lt;/script&gt;', false)
            ->assertDontSee('<script>Unsafe</script>', false);
        $this->get('/admin/invoices?status=9')->assertSessionHasErrors('status');
    }

    public function test_invoice_workspace_selects_first_row_and_keeps_merge_candidates_permission_scoped(): void
    {
        $staff = $this->staff();
        $this->permission($staff, 'view_own');
        $older = $this->invoice(number: 40, creator: $staff->getKey());
        $newer = $this->invoice(number: 41, creator: $staff->getKey());
        $this->invoice(number: 42, creator: 999);

        $this->actingAs($staff, 'staff')->get('/admin/invoices')->assertOk()
            ->assertSee('mc-invoice-workspace')->assertSee('Invoices Available for Merging')
            ->assertSee('INV-0041')->assertSee('INV-0040')->assertDontSee('INV-0042')
            ->assertSee(route('staff.invoices.pdf', $newer))
            ->assertSee('href="#invoice-preview"', false);
        $this->get('/admin/invoices/list_invoices/'.$older)->assertOk()
            ->assertSee('aria-current="page"', false)
            ->assertDontSee('INV-0042');
        $this->get('/admin/invoices/list_invoices/'.$newer.'?status=2')->assertOk()
            ->assertSee('outside this list page');
    }

    public function test_invoice_directory_keeps_filter_fields_and_paginated_rows_accessible(): void
    {
        $staff = $this->staff(true);

        for ($number = 1; $number <= 27; $number++) {
            $this->invoice(number: $number);
        }

        $this->actingAs($staff, 'staff')->get('/admin/invoices')->assertOk()
            ->assertSee('class="mc-invoice-filter-field"', false)
            ->assertSee('for="invoice-search"', false)
            ->assertSee('for="invoice-status"', false)
            ->assertSee('<span class="current">Invoices</span>', false)
            ->assertSee('Showing 1 to 25 of 27 entries')
            ->assertSee('Go to page 2');

        $this->get('/admin/invoices?page=2')->assertOk()
            ->assertSee('Showing 26 to 27 of 27 entries');
    }

    public function test_invoice_navigation_preserves_the_filtered_list_context(): void
    {
        $staff = $this->staff();
        $this->permission($staff, 'view');
        $invoice = $this->invoice(number: 71);
        $query = ['q' => 'INV-0071', 'status' => 1, 'client_id' => 1, 'page' => 1];
        $detail = route('staff.invoices.show', ['invoice' => $invoice] + $query);
        $list = route('staff.invoices.index', $query);

        $this->actingAs($staff, 'staff')->get($list)->assertOk()->assertSee('href="'.e($detail).'"', false);
        $this->get($detail)->assertOk()->assertSee('href="'.e($list).'"', false)
            ->assertSee('data-invoice-back', false)->assertSee('INV-0071');
        $this->assertSame(1, DB::connection('legacy')->table('invoices')->count());
        $this->assertSame(0, DB::connection('legacy')->table('invoicepaymentrecords')->count());
    }

    public function test_invoice_preview_normalizes_legacy_line_breaks_without_executing_markup(): void
    {
        $staff = $this->staff();
        $this->permission($staff, 'view');
        $invoice = $this->invoice(number: 50, total: '3760.00');
        DB::connection('legacy')->table('invoices')->where('id', $invoice)->update([
            'clientnote' => 'PAYMENT ADVICE<br />Please pay <script>alert(1)</script>',
            'terms' => 'Terms<br />Second line',
        ]);
        DB::connection('legacy')->table('options')->insert([
            'name' => 'invoice_company_address', 'value' => 'No.21 Jalan TPS<br />Selangor',
        ]);
        DB::connection('legacy')->table('itemable')->insert([
            'rel_id' => $invoice, 'rel_type' => 'invoice', 'description' => 'Custom Pocket Folder',
            'long_description' => 'Pvc plastic Folder<br />1000 PCs<br />Stitch / Glue',
            'qty' => '1000.00', 'rate' => '3.70', 'item_order' => 1,
        ]);

        $this->actingAs($staff, 'staff')->get('/admin/invoices/list_invoices/'.$invoice)->assertOk()
            ->assertSee('RM3,700.00')->assertSee('Pvc plastic Folder')
            ->assertDontSee('&lt;br /&gt;', false)->assertDontSee('<script>', false)
            ->assertSee('PAYMENT ADVICE')->assertSee('Second line')->assertSee('No.21 Jalan TPS');
    }

    public function test_invoice_activity_is_limited_to_selected_visible_invoice_and_escaped(): void
    {
        $staff = $this->staff();
        $this->permission($staff, 'view_own');
        $own = $this->invoice(number: 60, creator: $staff->getKey());
        $other = $this->invoice(number: 61, creator: 999);
        DB::connection('legacy')->table('sales_activity')->insert([
            ['rel_type' => 'invoice', 'rel_id' => $own, 'description' => 'invoice_activity_created', 'full_name' => '<script>Bad</script>', 'date' => '2026-02-01 10:00:00'],
            ['rel_type' => 'invoice', 'rel_id' => $other, 'description' => 'private_activity', 'full_name' => 'Other staff', 'date' => '2026-02-01 10:01:00'],
        ]);

        $this->actingAs($staff, 'staff')->get('/admin/invoices/list_invoices/'.$own)->assertOk()
            ->assertSee('Activity Log')->assertSee('Created the invoice')
            ->assertSee('&lt;script&gt;Bad&lt;/script&gt;', false)
            ->assertDontSee('<script>Bad</script>', false)->assertDontSee('private_activity');
        $this->get('/admin/invoices/list_invoices/'.$other)->assertForbidden();
    }

    public function test_invoice_tabs_show_only_selected_invoice_and_own_reminders(): void
    {
        $staff = $this->staff();
        $other = $this->staff();
        $this->permission($staff, 'view_own');
        $invoice = $this->invoice(number: 65, creator: $staff->getKey());
        $hidden = $this->invoice(number: 66, creator: $other->getKey());
        DB::connection('legacy')->table('reminders')->insert([
            ['rel_type' => 'invoice', 'rel_id' => $invoice, 'staff' => $staff->getKey(), 'creator' => $staff->getKey(), 'description' => 'My reminder', 'date' => '2026-02-02'],
            ['rel_type' => 'invoice', 'rel_id' => $invoice, 'staff' => $other->getKey(), 'creator' => $other->getKey(), 'description' => 'Private reminder', 'date' => '2026-02-02'],
        ]);
        DB::connection('legacy')->table('notes')->insert([
            ['rel_type' => 'invoice', 'rel_id' => $invoice, 'addedfrom' => $staff->getKey(), 'description' => '<script>Note</script>', 'dateadded' => '2026-02-02'],
            ['rel_type' => 'invoice', 'rel_id' => $hidden, 'addedfrom' => $other->getKey(), 'description' => 'Hidden note', 'dateadded' => '2026-02-02'],
        ]);
        DB::connection('legacy')->table('tracked_mails')->insert(['rel_type' => 'invoice', 'rel_id' => $invoice, 'subject' => 'Invoice sent', 'email' => 'customer@example.test', 'date' => '2026-02-02']);
        DB::connection('legacy')->table('views_tracking')->insert(['rel_type' => 'invoice', 'rel_id' => $invoice, 'date' => '2026-02-02', 'view_ip' => '192.0.2.1']);

        $this->actingAs($staff, 'staff')->get('/admin/invoices/list_invoices/'.$invoice)->assertOk()
            ->assertSee('href="#invoice-reminders"', false)->assertSee('href="#invoice-notes"', false)
            ->assertSee('href="#invoice-emails"', false)->assertSee('href="#invoice-views"', false)
            ->assertSee('My reminder')->assertDontSee('Private reminder')
            ->assertSee('<p>Note</p>', false)->assertDontSee('<script>Note</script>', false)
            ->assertSee('Invoice sent')->assertSee('192.0.2.1')->assertDontSee('Hidden note');
        $this->get('/admin/invoices/list_invoices/'.$hidden)->assertForbidden();
    }

    public function test_invoice_note_mutations_are_gated_scoped_and_author_owned(): void
    {
        $staff = $this->staff();
        $other = $this->staff();
        $this->permission($staff, 'view_own');
        $ownInvoice = $this->invoice(number: 67, creator: $staff->getKey());
        $hiddenInvoice = $this->invoice(number: 68, creator: $other->getKey());
        $noteUrl = '/admin/invoices/add_note/'.$ownInvoice;

        $this->actingAs($staff, 'staff')->post($noteUrl, ['description' => 'First line'])->assertStatus(503);
        $this->assertSame(0, DB::connection('legacy')->table('notes')->count());

        config(['legacy.database.writes_enabled' => true, 'legacy.database.read_only' => false]);
        $this->post($noteUrl, ['description' => 'Still gated'])->assertStatus(503);
        config(['legacy.sales.invoice_notes_enabled' => true]);
        $this->post('/admin/invoices/add_note/'.$hiddenInvoice, ['description' => 'No access'])->assertForbidden();
        $this->post($noteUrl, ['description' => ''])->assertSessionHasErrors('description');
        $this->post($noteUrl, ['description' => "First line\nSecond line"])
            ->assertRedirect(route('staff.invoices.show', $ownInvoice).'#invoice-notes');
        $note = DB::connection('legacy')->table('notes')->first();
        $this->assertSame('invoice', $note->rel_type);
        $this->assertSame($ownInvoice, $note->rel_id);
        $this->assertSame($staff->getKey(), $note->addedfrom);
        $this->assertSame('First line<br />'."\n".'Second line', $note->description);
        $this->get('/admin/invoices/list_invoices/'.$ownInvoice)->assertOk()
            ->assertSee('Add note')->assertSee('Edit note');

        $otherNote = DB::connection('legacy')->table('notes')->insertGetId([
            'rel_type' => 'invoice', 'rel_id' => $ownInvoice, 'description' => 'Other author',
            'addedfrom' => $other->getKey(), 'dateadded' => '2026-02-01 10:00:00',
        ]);
        $this->get('/admin/invoices/list_invoices/'.$ownInvoice)->assertOk()
            ->assertSee('Other author')
            ->assertDontSee(route('staff.invoices.notes.update', [$ownInvoice, $otherNote]));
        $this->put('/admin/invoices/notes/'.$ownInvoice.'/'.$otherNote, ['description' => 'Tampered'])->assertForbidden();
        $this->delete('/admin/invoices/notes/'.$ownInvoice.'/'.$otherNote)->assertForbidden();
        $this->put('/admin/invoices/notes/'.$ownInvoice.'/999', ['description' => 'Missing'])->assertNotFound();
        $this->put('/admin/invoices/notes/'.$hiddenInvoice.'/'.$note->id, ['description' => 'Tampered'])->assertForbidden();
        $this->put('/admin/invoices/notes/'.$ownInvoice.'/'.$note->id, ['description' => 'Updated'])
            ->assertRedirect(route('staff.invoices.show', $ownInvoice).'#invoice-notes');
        $this->assertSame('Updated', DB::connection('legacy')->table('notes')->where('id', $note->id)->value('description'));
        $this->delete('/admin/invoices/notes/'.$ownInvoice.'/'.$note->id)
            ->assertRedirect(route('staff.invoices.show', $ownInvoice).'#invoice-notes');
        $this->assertNull(DB::connection('legacy')->table('notes')->where('id', $note->id)->first());
        $this->assertSame('Other author', DB::connection('legacy')->table('notes')->where('id', $otherNote)->value('description'));
    }

    public function test_printable_invoice_is_private_read_only_and_escapes_legacy_content(): void
    {
        $staff = $this->staff();
        $this->permission($staff, 'view_own');
        $invoice = $this->invoice(number: 62, creator: $staff->getKey(), total: '3760.00');
        DB::connection('legacy')->table('invoices')->where('id', $invoice)->update([
            'clientnote' => 'PAYMENT ADVICE<br />Please pay <script>alert(1)</script>',
        ]);
        DB::connection('legacy')->table('itemable')->insert([
            'rel_id' => $invoice, 'rel_type' => 'invoice', 'description' => 'Custom Pocket Folder',
            'long_description' => '1000 PCs<br />Stitch / Glue', 'qty' => '1000.00', 'rate' => '3.70', 'item_order' => 1,
        ]);

        $this->actingAs($staff, 'staff')->get('/admin/invoices/print/'.$invoice)
            ->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertSee('INV-0062')->assertSee('RM3,760.00')->assertSee('RM3,700.00')
            ->assertSee('Custom Pocket Folder')->assertSee('Stitch / Glue')
            ->assertSee('Please pay alert(1)')
            ->assertDontSee('<script>alert(1)</script>', false)
            ->assertDontSee('Activity Log');
        $this->assertSame(1, DB::connection('legacy')->table('invoices')->count());
        $this->assertSame(0, DB::connection('legacy')->table('invoicepaymentrecords')->count());
    }

    public function test_printable_invoice_requires_login_and_row_visibility(): void
    {
        $staff = $this->staff();
        $this->permission($staff, 'view_own');
        $own = $this->invoice(number: 63, creator: $staff->getKey());
        $other = $this->invoice(number: 64, creator: 999);

        $this->get('/admin/invoices/print/'.$own)->assertRedirect();
        $this->actingAs($staff, 'staff')->get('/admin/invoices/print/'.$own)->assertOk();
        $this->get('/admin/invoices/print/'.$other)->assertForbidden();
        $this->get('/admin/invoices/print/99999')->assertNotFound();
    }

    public function test_invoice_pdf_is_generated_privately_without_changing_financial_records(): void
    {
        $staff = $this->staff();
        $this->permission($staff, 'view_own');
        $invoice = $this->invoice(number: 69, creator: $staff->getKey(), total: '3760.00');
        $hidden = $this->invoice(number: 70, creator: 999);
        DB::connection('legacy')->table('invoices')->where('id', $invoice)->update([
            'clientnote' => 'PAYMENT ADVICE<br />Please pay <script>alert(1)</script>',
        ]);
        DB::connection('legacy')->table('itemable')->insert([
            'rel_id' => $invoice, 'rel_type' => 'invoice', 'description' => 'Custom Pocket Folder',
            'long_description' => '1000 PCs<br />Stitch / Glue', 'qty' => '1000.00', 'rate' => '3.70', 'item_order' => 1,
        ]);

        $this->get('/admin/invoices/pdf/'.$invoice)->assertRedirect();
        $this->actingAs($staff, 'staff')->get('/admin/invoices/pdf/'.$hidden)->assertForbidden();
        $response = $this->get('/admin/invoices/pdf/'.$invoice)->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertHeader('Content-Disposition', 'inline; filename="INV-0069.pdf"');
        $this->assertSame('%PDF-', substr((string) $response->getContent(), 0, 5));
        $this->assertGreaterThan(3000, strlen((string) $response->getContent()));
        $this->get('/admin/invoices/pdf/'.$invoice.'?download=1')->assertOk()
            ->assertHeader('Content-Disposition', 'attachment; filename="INV-0069.pdf"');

        $html = view('admin.invoices.pdf', [
            'invoice' => Invoice::query()->with(['customer', 'currencyRecord', 'items.taxes', 'payments', 'appliedCredits'])->findOrFail($invoice),
            'presentation' => app(InvoicePresentation::class),
            'company' => [], 'padding' => 4, 'removeZeroDecimals' => false,
        ])->render();
        $this->assertStringContainsString('Custom Pocket Folder', $html);
        $this->assertStringContainsString('PAYMENT ADVICE', $html);
        $this->assertStringNotContainsString('<script>', $html);
        $this->assertSame(2, DB::connection('legacy')->table('invoices')->count());
        $this->assertSame(0, DB::connection('legacy')->table('invoicepaymentrecords')->count());
    }

    public function test_invoice_attachments_are_listed_and_downloaded_only_for_visible_invoice(): void
    {
        $staff = $this->staff();
        $this->permission($staff, 'view_own');
        $invoice = $this->invoice(number: 71, creator: $staff->getKey());
        $hidden = $this->invoice(number: 72, creator: 999);
        $file = DB::connection('legacy')->table('files')->insertGetId([
            'rel_id' => $invoice, 'rel_type' => 'invoice', 'file_name' => 'brief.txt',
            'dateadded' => '2026-09-25 10:00:00', 'visible_to_customer' => 0,
        ]);
        $privateFile = DB::connection('legacy')->table('files')->insertGetId([
            'rel_id' => $hidden, 'rel_type' => 'invoice', 'file_name' => 'other.txt',
            'dateadded' => '2026-09-25 10:00:00',
        ]);
        $unsafeFile = DB::connection('legacy')->table('files')->insertGetId([
            'rel_id' => $invoice, 'rel_type' => 'invoice', 'file_name' => '../secret.txt',
            'dateadded' => '2026-09-25 10:00:00',
        ]);
        $externalFile = DB::connection('legacy')->table('files')->insertGetId([
            'rel_id' => $invoice, 'rel_type' => 'invoice', 'file_name' => 'cloud.pdf',
            'external' => 'dropbox', 'dateadded' => '2026-09-25 10:00:00',
        ]);
        $root = storage_path('framework/testing/mc-invoice-file-'.bin2hex(random_bytes(8)));
        File::ensureDirectoryExists($root.'/attachments/invoices/'.$invoice);
        File::put($root.'/attachments/invoices/'.$invoice.'/brief.txt', 'Invoice attachment');
        config(['filesystems.disks.local.root' => $root]);
        Storage::forgetDisk('local');

        try {
            $url = route('staff.invoices.attachments.download', [$invoice, $file]);
            $this->get($url)->assertRedirect();
            $this->actingAs($staff, 'staff')->get('/admin/invoices/list_invoices/'.$invoice)->assertOk()
                ->assertSee('href="#invoice-attachments"', false)->assertSee($url)->assertSee('brief.txt')
                ->assertDontSee('other.txt')->assertSee('External file')->assertSee('Unavailable');
            $this->get($url)->assertOk()->assertDownload('brief.txt')
                ->assertHeader('Cache-Control', 'no-store, private')
                ->assertHeader('X-Content-Type-Options', 'nosniff');
            $this->get(route('staff.invoices.attachments.download', [$hidden, $privateFile]))->assertForbidden();
            $this->get(route('staff.invoices.attachments.download', [$invoice, $privateFile]))->assertNotFound();
            $this->get(route('staff.invoices.attachments.download', [$invoice, $unsafeFile]))->assertNotFound();
            $this->get(route('staff.invoices.attachments.download', [$invoice, $externalFile]))->assertNotFound();
        } finally {
            File::deleteDirectory($root);
        }
    }

    public function test_invoice_attachment_upload_and_recoverable_delete_are_scoped_to_editor_and_uploader(): void
    {
        $owner = $this->staff();
        $other = $this->staff();
        $this->permission($owner, 'view_own');
        $this->permission($owner, 'edit_own');
        $this->permission($other, 'view');
        $this->permission($other, 'edit');
        $invoice = $this->invoice(number: 73, creator: $owner->getKey());
        DB::connection('legacy')->table('options')->insert(['name' => 'allowed_files', 'value' => '.txt,.pdf']);
        $root = storage_path('framework/testing/mc-invoice-write-'.bin2hex(random_bytes(8)));
        File::ensureDirectoryExists($root);
        config(['filesystems.disks.local.root' => $root, 'legacy.database.writes_enabled' => true,
            'legacy.database.read_only' => false, 'legacy.sales.invoice_attachments_enabled' => true]);
        Storage::forgetDisk('local');

        try {
            $url = '/admin/invoices/attachments/'.$invoice;
            $this->actingAs($owner, 'staff')->get('/admin/invoices/list_invoices/'.$invoice)
                ->assertOk()->assertSee('Upload attachment');
            $this->post($url, [
                'file' => UploadedFile::fake()->createWithContent('brief.txt', 'Invoice brief'),
                'notification_ack' => '1',
            ])->assertSessionHasNoErrors()->assertRedirect();
            $attachment = DB::connection('legacy')->table('files')->where('rel_type', 'invoice')->first();
            $this->assertSame($invoice, $attachment->rel_id);
            $this->assertSame($owner->getKey(), $attachment->staffid);
            $this->assertSame(0, $attachment->visible_to_customer);
            $this->assertSame('Invoice brief', File::get($root.'/attachments/invoices/'.$invoice.'/'.$attachment->file_name));
            $this->assertDatabaseHas('sales_activity', ['rel_id' => $invoice, 'description' => 'invoice_activity_added_attachment'], 'legacy');
            $this->get($url.'/'.$attachment->id)->assertOk()->assertDownload($attachment->file_name);
            $this->actingAs($other, 'staff')->delete($url.'/'.$attachment->id)->assertNotFound();
            $this->actingAs($owner, 'staff')->delete($url.'/'.$attachment->id)->assertRedirect();
            $this->assertDatabaseMissing('files', ['id' => $attachment->id], 'legacy');
            $this->assertCount(1, File::allFiles($root.'/attachment-trash/invoices/'.$invoice));
        } finally {
            File::deleteDirectory($root);
        }
    }

    public function test_invoice_attachment_upload_requires_cutover_edit_rights_and_allowed_extension(): void
    {
        $viewer = $this->staff();
        $this->permission($viewer, 'view_own');
        $invoice = $this->invoice(number: 74, creator: $viewer->getKey());
        DB::connection('legacy')->table('options')->insert(['name' => 'allowed_files', 'value' => '.pdf']);
        config(['legacy.database.writes_enabled' => true, 'legacy.database.read_only' => false]);
        $url = '/admin/invoices/attachments/'.$invoice;
        $data = ['file' => UploadedFile::fake()->createWithContent('blocked.txt', 'No'), 'notification_ack' => '1'];

        $this->actingAs($viewer, 'staff')->post($url, $data)->assertServiceUnavailable();
        config(['legacy.sales.invoice_attachments_enabled' => true]);
        $this->post($url, $data)->assertForbidden();
        $this->permission($viewer, 'edit_own');
        $this->post($url, $data)->assertSessionHasErrors('file');
        $this->assertDatabaseCount('files', 0, 'legacy');
    }

    public function test_invoice_attachment_database_failure_removes_stored_binary(): void
    {
        $staff = $this->staff(true);
        $invoice = $this->invoice(number: 75, creator: $staff->getKey());
        DB::connection('legacy')->table('options')->insert(['name' => 'allowed_files', 'value' => '.txt']);
        $root = storage_path('framework/testing/mc-invoice-rollback-'.bin2hex(random_bytes(8)));
        File::ensureDirectoryExists($root);
        config(['filesystems.disks.local.root' => $root, 'legacy.database.writes_enabled' => true,
            'legacy.database.read_only' => false, 'legacy.sales.invoice_attachments_enabled' => true]);
        Storage::forgetDisk('local');
        Schema::connection('legacy')->drop('sales_activity');

        try {
            $this->actingAs($staff, 'staff')->post('/admin/invoices/attachments/'.$invoice, [
                'file' => UploadedFile::fake()->createWithContent('brief.txt', 'Temporary'),
                'notification_ack' => '1',
            ])->assertInternalServerError();
            $this->assertDatabaseCount('files', 0, 'legacy');
            $this->assertSame([], Storage::disk('local')->allFiles('attachments/invoices/'.$invoice));
        } finally {
            File::deleteDirectory($root);
        }
    }

    public function test_number_formats_and_negative_balance_are_exact(): void
    {
        $staff = $this->staff(true);
        $invoiceId = $this->invoice(number: 7, status: 6, total: '0.01');
        DB::connection('legacy')->table('invoicepaymentrecords')->insert([
            'invoiceid' => $invoiceId, 'amount' => '0.02', 'date' => '2026-02-02',
        ]);
        $invoice = Invoice::query()->with(['currencyRecord', 'payments', 'appliedCredits'])->findOrFail($invoiceId);
        $presentation = app(InvoicePresentation::class);

        $this->assertSame('INV-DRAFT', $presentation->number($invoice, 4));
        $this->assertSame('-0.01', $presentation->balance($invoice));
        $invoice->status = 1;
        $invoice->number_format = 2;
        $this->assertSame('INV-2026/0007', $presentation->number($invoice, 4));
        $this->assertSame('RM-0.01', $presentation->money($invoice, '-0.01'));
        $this->actingAs($staff, 'staff')->get('/admin/invoices/list_invoices/'.$invoiceId)->assertOk();
    }

    public function test_manual_payment_lifecycle_updates_exact_balances_and_replays_once(): void
    {
        $staff = $this->staff(true);
        $invoice = $this->invoice(number: 80, creator: $staff->getKey(), total: '1000.10');
        $this->enablePaymentWrites();
        DB::connection('legacy')->table('credits')->insert(['invoice_id' => $invoice, 'credit_id' => 1, 'amount' => '100.02', 'date' => '2026-02-02']);
        $form = $this->actingAs($staff, 'staff')->get('/admin/payments/record/'.$invoice)->assertOk();
        $data = $this->manualPaymentData(['amount' => '250.05', 'submission_token' => $form->viewData('submissionToken')]);
        $this->post('/admin/payments/record/'.$invoice, $data)->assertSessionHasNoErrors()->assertRedirect();
        $id = DB::connection('legacy')->table('invoicepaymentrecords')->value('id');
        $this->assertSame(3, Invoice::findOrFail($invoice)->status);
        $this->get('/admin/invoices/list_invoices/'.$invoice)->assertOk()->assertSee('RM650.03')->assertSee('Total Paid')->assertSee('Credits Applied');
        $this->post('/admin/payments/record/'.$invoice, $data)->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame(1, DB::connection('legacy')->table('invoicepaymentrecords')->count());
        $this->put('/admin/payments/payment/'.$id, $this->manualPaymentData(['amount' => '900.08', 'note' => "First\nSecond"]))->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame(2, Invoice::findOrFail($invoice)->status);
        $this->assertSame("First<br />\nSecond", DB::connection('legacy')->table('invoicepaymentrecords')->value('note'));
        $this->get('/admin/payments/payment/'.$id)->assertOk()->assertSee('Save payment')->assertSee('Download receipt');
        $this->delete('/admin/payments/payment/'.$id)->assertSessionHasNoErrors()->assertRedirect('/admin/payments');
        $this->assertSame(0, DB::connection('legacy')->table('invoicepaymentrecords')->count());
        $this->assertSame(3, Invoice::findOrFail($invoice)->status);
        $this->assertTrue(DB::connection('legacy')->table('sales_activity')->where('description', 'invoice_activity_payment_deleted')->exists());
        $this->assertTrue(DB::connection('legacy')->table('activity_log')->where('description', 'like', 'Payment Updated%')->exists());
    }

    public function test_payment_mutations_enforce_cutover_and_capabilities_and_row_visibility(): void
    {
        $staff = $this->staff();
        $invoice = $this->invoice(number: 81, creator: $staff->getKey());
        $hidden = $this->invoice(number: 82, creator: 999);
        $payment = $this->payment($invoice, '10.00');
        $hiddenPayment = $this->payment($hidden, '10.00');
        $this->actingAs($staff, 'staff')->get('/admin/payments/record/'.$invoice)->assertStatus(503);
        $this->enablePaymentWrites();
        $this->permission($staff, 'view_own');
        $this->get('/admin/payments/record/'.$invoice)->assertForbidden();
        foreach (['create', 'edit', 'delete'] as $capability) {
            DB::connection('legacy')->table('staff_permissions')->insert(['staff_id' => $staff->getKey(), 'feature' => 'payments', 'capability' => $capability]);
        }
        $staff->unsetRelation('permissions');
        $this->get('/admin/payments/record/'.$invoice)->assertOk();
        $this->get('/admin/payments/record/'.$hidden)->assertForbidden();
        $this->put('/admin/payments/payment/'.$hiddenPayment, $this->manualPaymentData())->assertForbidden();
        $this->delete('/admin/payments/payment/'.$hiddenPayment)->assertForbidden();
        config(['legacy.database.read_only' => true]);
        $this->put('/admin/payments/payment/'.$payment, $this->manualPaymentData())->assertStatus(503);
        $this->delete('/admin/payments/payment/'.$payment)->assertStatus(503);
    }

    public function test_manual_payment_validation_rejects_overpayment_gateway_and_duplicate_reference(): void
    {
        $staff = $this->staff(true);
        $invoice = $this->invoice(number: 83, creator: $staff->getKey(), total: '100.10');
        $this->enablePaymentWrites();
        $form = $this->actingAs($staff, 'staff')->get('/admin/payments/record/'.$invoice)->assertOk();
        $base = $this->manualPaymentData(['submission_token' => $form->viewData('submissionToken')]);
        foreach (['100.11', '0', '-0.01', '1.001', '1e2', '1000000000'] as $amount) {
            $this->post('/admin/payments/record/'.$invoice, array_replace($base, ['amount' => $amount]))->assertSessionHasErrors('amount');
        }
        $this->post('/admin/payments/record/'.$invoice, array_replace($base, ['paymentmode' => 'stripe']))->assertSessionHasErrors('paymentmode');
        $this->post('/admin/payments/record/'.$invoice, array_replace($base, ['do_not_send_email_template' => '0']))->assertSessionHasErrors('do_not_send_email_template');
        $this->assertSame(0, DB::connection('legacy')->table('invoicepaymentrecords')->count());
        $this->post('/admin/payments/record/'.$invoice, $base)->assertSessionHasNoErrors()->assertRedirect();
        $next = $this->get('/admin/payments/record/'.$invoice)->assertOk();
        $this->post('/admin/payments/record/'.$invoice, array_replace($base, ['submission_token' => $next->viewData('submissionToken')]))->assertSessionHasErrors('transactionid');
        $this->assertSame(1, DB::connection('legacy')->table('invoicepaymentrecords')->count());
    }

    public function test_payment_changes_keep_gateway_draft_and_cancelled_records_untouched(): void
    {
        $staff = $this->staff(true);
        $this->enablePaymentWrites();
        $this->actingAs($staff, 'staff');
        foreach ([5, 6] as $status) {
            $invoice = $this->invoice(number: 90 + $status, status: $status);
            $payment = $this->payment($invoice, '10.00');
            $this->put('/admin/payments/payment/'.$payment, $this->manualPaymentData())->assertSessionHasErrors('amount');
            $this->delete('/admin/payments/payment/'.$payment)->assertSessionHasErrors('amount');
            $this->assertSame($status, Invoice::findOrFail($invoice)->status);
        }
        $invoice = $this->invoice(number: 99);
        $payment = $this->payment($invoice, '10.00');
        DB::connection('legacy')->table('invoicepaymentrecords')->where('id', $payment)->update(['paymentmode' => 'stripe']);
        $this->put('/admin/payments/payment/'.$payment, $this->manualPaymentData())->assertSessionHasErrors('paymentmode');
        $this->delete('/admin/payments/payment/'.$payment)->assertSessionHasErrors('paymentmode');
        $this->assertSame(3, DB::connection('legacy')->table('invoicepaymentrecords')->count());
    }

    public function test_payment_delete_restores_overdue_status_and_audit_failure_rolls_back(): void
    {
        $staff = $this->staff(true);
        $invoice = $this->invoice(number: 84, status: 2);
        DB::connection('legacy')->table('invoices')->where('id', $invoice)->update(['duedate' => '2020-01-01']);
        $payment = $this->payment($invoice, '100.00');
        $this->enablePaymentWrites();
        $this->actingAs($staff, 'staff')->delete('/admin/payments/payment/'.$payment)->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame(4, Invoice::findOrFail($invoice)->status);
        $form = $this->get('/admin/payments/record/'.$invoice)->assertOk();
        Schema::connection('legacy')->drop('activity_log');
        $this->post('/admin/payments/record/'.$invoice, $this->manualPaymentData(['submission_token' => $form->viewData('submissionToken')]))->assertStatus(500);
        $this->assertSame(0, DB::connection('legacy')->table('invoicepaymentrecords')->count());
        $this->assertSame(4, Invoice::findOrFail($invoice)->status);
    }

    public function test_payment_receipt_pdf_requires_row_access_and_excludes_internal_notes(): void
    {
        $staff = $this->staff();
        $this->permission($staff, 'view_own');
        $own = $this->invoice(number: 85, creator: $staff->getKey());
        $hidden = $this->invoice(number: 86, creator: 999);
        $payment = $this->payment($own, '25.05');
        $hiddenPayment = $this->payment($hidden, '10.00');
        $this->get('/admin/payments/pdf/'.$payment)->assertRedirect();
        $this->actingAs($staff, 'staff')->get('/admin/payments/pdf/'.$hiddenPayment)->assertForbidden();
        $response = $this->get('/admin/payments/pdf/'.$payment)->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')->assertHeader('Cache-Control', 'no-store, private')
            ->assertHeader('Content-Disposition', 'inline; filename="PAYMENT-'.$payment.'.pdf"');
        $this->assertStringStartsWith('%PDF-', $response->getContent());
        $this->get('/admin/payments/pdf/'.$payment.'?download=1')->assertHeader('Content-Disposition', 'attachment; filename="PAYMENT-'.$payment.'.pdf"');
        $record = InvoicePayment::with(['invoice.customer', 'invoice.currencyRecord', 'invoice.payments', 'invoice.appliedCredits', 'paymentModeRecord'])->findOrFail($payment);
        $record->note = 'Internal confidential note';
        $record->transactionid = '<script>unsafe</script>';
        $html = view('admin.payments.pdf', ['payment' => $record, 'invoice' => $record->invoice, 'presentation' => app(InvoicePresentation::class), 'padding' => 4, 'company' => []])->render();
        $this->assertStringNotContainsString('Internal confidential note', $html);
        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringContainsString('RM74.95', $html);
    }

    private function enablePaymentWrites(): void
    {
        config(['legacy.database.writes_enabled' => true, 'legacy.database.read_only' => false, 'legacy.sales.payments_enabled' => true]);
    }

    public function test_credit_application_accounts_for_refunds_and_updates_both_documents_once(): void
    {
        $this->prepareCreditApplicationTables();
        $staff = $this->staff(true);
        $invoice = $this->invoice(number: 121, total: '80.05');
        DB::connection('legacy')->table('creditnotes')->insert(['id' => 1, 'clientid' => 1, 'currency' => 1, 'addedfrom' => $staff->getKey(), 'status' => 1, 'total' => '100.10']);
        DB::connection('legacy')->table('creditnote_refunds')->insert(['credit_note_id' => 1, 'amount' => '20.05']);
        $token = (string) Str::uuid();
        $data = ['invoice_id' => $invoice, 'amount' => '80.05', 'submission_token' => $token];
        $this->actingAs($staff, 'staff')->withSession(['credit_application_forms' => [$token => 1]])
            ->post('/admin/credit_notes/1/apply', $data)->assertSessionHasNoErrors()->assertRedirect();
        $this->assertDatabaseHas('creditnotes', ['id' => 1, 'status' => 2], 'legacy');
        $this->assertSame(2, Invoice::findOrFail($invoice)->status);
        $this->assertDatabaseHas('credits', ['credit_id' => 1, 'invoice_id' => $invoice, 'amount' => 80.05, 'staff_id' => $staff->getKey()], 'legacy');
        $this->post('/admin/credit_notes/1/apply', $data)->assertRedirect();
        $this->assertDatabaseCount('credits', 1, 'legacy');
    }

    public function test_credit_application_rejects_overspend_mismatch_and_invisible_invoices(): void
    {
        $this->prepareCreditApplicationTables();
        $staff = $this->staff();
        $this->permission($staff, 'view_own');
        foreach (['view_own', 'edit'] as $capability) {
            DB::connection('legacy')->table('staff_permissions')->insert(['staff_id' => $staff->getKey(), 'feature' => 'credit_notes', 'capability' => $capability]);
        }
        $invoice = $this->invoice(number: 122, creator: $staff->getKey());
        $hidden = $this->invoice(number: 123, creator: 999);
        DB::connection('legacy')->table('creditnotes')->insert(['id' => 1, 'clientid' => 1, 'currency' => 1, 'addedfrom' => $staff->getKey(), 'status' => 1, 'total' => '50.00']);
        $token = (string) Str::uuid();
        $data = ['invoice_id' => $invoice, 'amount' => '50.01', 'submission_token' => $token];
        $this->actingAs($staff, 'staff')->withSession(['credit_application_forms' => [$token => 1]])
            ->post('/admin/credit_notes/1/apply', $data)->assertSessionHasErrors('amount');
        $data['amount'] = '10.00';
        $this->post('/admin/credit_notes/1/apply', array_replace($data, ['invoice_id' => $hidden]))->assertForbidden();
        DB::connection('legacy')->table('creditnotes')->where('id', 1)->update(['currency' => 2]);
        $this->post('/admin/credit_notes/1/apply', $data)->assertSessionHasErrors('invoice_id');
        DB::connection('legacy')->table('creditnotes')->where('id', 1)->update(['currency' => 1, 'status' => 3]);
        $this->post('/admin/credit_notes/1/apply', $data)->assertSessionHasErrors('invoice_id');
        config(['legacy.sales.credits_enabled' => false]);
        $this->post('/admin/credit_notes/1/apply', $data)->assertServiceUnavailable();
        $this->assertDatabaseCount('credits', 0, 'legacy');
    }

    public function test_credit_application_rolls_back_all_records_when_audit_fails(): void
    {
        $this->prepareCreditApplicationTables();
        $staff = $this->staff(true);
        $invoice = $this->invoice(number: 124);
        DB::connection('legacy')->table('creditnotes')->insert(['id' => 1, 'clientid' => 1, 'currency' => 1, 'addedfrom' => $staff->getKey(), 'status' => 1, 'total' => '100.00']);
        Schema::connection('legacy')->drop('activity_log');
        $token = (string) Str::uuid();
        $this->actingAs($staff, 'staff')->withSession(['credit_application_forms' => [$token => 1]])
            ->post('/admin/credit_notes/1/apply', ['invoice_id' => $invoice, 'amount' => '100.00', 'submission_token' => $token])->assertStatus(500);
        $this->assertDatabaseCount('credits', 0, 'legacy');
        $this->assertSame(1, Invoice::findOrFail($invoice)->status);
        $this->assertDatabaseHas('creditnotes', ['id' => 1, 'status' => 1], 'legacy');
    }

    private function prepareCreditApplicationTables(): void
    {
        config(['legacy.database.writes_enabled' => true, 'legacy.database.read_only' => false, 'legacy.sales.credits_enabled' => true]);
        Schema::connection('legacy')->create('creditnotes', function (Blueprint $table): void {
            $table->increments('id');
            $table->integer('clientid');
            $table->integer('currency');
            $table->integer('addedfrom');
            $table->integer('status');
            $table->decimal('total', 11, 2);
        });
        Schema::connection('legacy')->create('creditnote_refunds', function (Blueprint $table): void {
            $table->increments('id');
            $table->integer('credit_note_id');
            $table->decimal('amount', 11, 2);
        });
        Schema::connection('legacy')->table('credits', function (Blueprint $table): void {
            $table->integer('staff_id')->nullable();
            $table->dateTime('date_applied')->nullable();
        });
    }

    public function test_batch_payments_are_atomic_and_cannot_be_replayed(): void
    {
        $staff = $this->staff(true);
        $this->enablePaymentWrites();
        $first = $this->invoice(number: 111, total: '100.00');
        $second = $this->invoice(number: 112, total: '200.00');
        $form = $this->actingAs($staff, 'staff')->get('/admin/payments/batch')->assertOk();
        $data = ['submission_token' => $form->viewData('submissionToken'), 'selected' => [$first, $second],
            'amounts' => [$first => '100.00', $second => '200.01'], 'date' => '2026-09-25',
            'paymentmode' => '1', 'do_not_send_email_template' => '1'];
        $this->post('/admin/payments/batch', $data)->assertSessionHasErrors('amount');
        $this->assertSame(0, DB::connection('legacy')->table('invoicepaymentrecords')->count());
        $this->assertSame(1, Invoice::findOrFail($first)->status);
        $data['amounts'][$second] = '200.00';
        $this->post('/admin/payments/batch', $data)->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame(2, DB::connection('legacy')->table('invoicepaymentrecords')->count());
        $this->assertSame(2, Invoice::findOrFail($first)->status);
        $this->assertSame(2, Invoice::findOrFail($second)->status);
        $this->post('/admin/payments/batch', $data)->assertRedirect();
        $this->assertSame(2, DB::connection('legacy')->table('invoicepaymentrecords')->count());
    }

    public function test_batch_payments_reject_invoices_outside_staff_visibility(): void
    {
        $staff = $this->staff();
        $this->permission($staff, 'view_own');
        DB::connection('legacy')->table('staff_permissions')->insert(['staff_id' => $staff->getKey(), 'feature' => 'payments', 'capability' => 'create']);
        $this->enablePaymentWrites();
        $own = $this->invoice(number: 113, creator: $staff->getKey());
        $hidden = $this->invoice(number: 114, creator: 999);
        $form = $this->actingAs($staff, 'staff')->get('/admin/payments/batch')->assertOk()->assertSee('INV-0113')->assertDontSee('INV-0114');
        $this->post('/admin/payments/batch', [
            'submission_token' => $form->viewData('submissionToken'), 'selected' => [$own, $hidden],
            'amounts' => [$own => '10.00', $hidden => '10.00'], 'date' => '2026-09-25',
            'paymentmode' => '1', 'do_not_send_email_template' => '1',
        ])->assertForbidden();
        $this->assertSame(0, DB::connection('legacy')->table('invoicepaymentrecords')->count());
    }

    private function manualPaymentData(array $overrides = []): array
    {
        return array_replace(['amount' => '10.00', 'date' => '2026-09-25', 'paymentmode' => '1', 'transactionid' => 'BANK-001', 'note' => '', 'do_not_send_email_template' => '1', 'submission_token' => (string) Str::uuid()], $overrides);
    }

    public function test_payment_directory_scopes_own_and_assigned_invoice_payments(): void
    {
        $staff = $this->staff();
        $other = $this->staff();
        $ownInvoice = $this->invoice(number: 31, creator: $staff->getKey());
        $assignedInvoice = $this->invoice(number: 32, creator: $other->getKey(), agent: $staff->getKey());
        $hiddenInvoice = $this->invoice(number: 33, creator: $other->getKey());
        $ownPayment = $this->payment($ownInvoice, '10.00');
        $assignedPayment = $this->payment($assignedInvoice, '20.00');
        $hiddenPayment = $this->payment($hiddenInvoice, '30.00');

        $this->actingAs($staff, 'staff')->get('/admin/payments')->assertForbidden();
        $this->permission($staff, 'view_own');
        $this->get('/admin/payments')->assertOk()->assertSee('INV-0031')->assertDontSee('INV-0032')->assertDontSee('INV-0033');
        $this->get('/admin/payments/payment/'.$ownPayment)->assertOk()->assertSee('Bank Transfer');
        $this->get('/admin/payments/payment/'.$assignedPayment)->assertForbidden();

        DB::connection('legacy')->table('options')->where('name', 'allow_staff_view_invoices_assigned')->update(['value' => '1']);
        $this->get('/admin/payments')->assertOk()->assertSee('INV-0032')->assertDontSee('INV-0033');
        $this->get('/admin/payments/payment/'.$assignedPayment)->assertOk();
        $this->get('/admin/payments/payment/'.$hiddenPayment)->assertForbidden();
    }

    public function test_global_payment_view_does_not_grant_invoice_detail_access(): void
    {
        $staff = $this->staff();
        $invoice = $this->invoice();
        $payment = $this->payment($invoice, '45.20');
        DB::connection('legacy')->table('staff_permissions')->insert([
            'staff_id' => $staff->getKey(), 'feature' => 'payments', 'capability' => 'view',
        ]);

        $this->actingAs($staff, 'staff')->get('/admin/payments')->assertOk()
            ->assertSee('RM45.20')->assertSee('href="'.route('staff.payments.index').'"', false);
        $this->get('/admin/payments/payment/'.$payment)->assertOk()->assertDontSee('Open invoice');
        $this->get('/admin/invoices/list_invoices/'.$invoice)->assertForbidden();
    }

    #[DataProvider('invoiceIssueDates')]
    public function test_invoice_draft_creation_and_issue_are_separately_gated_and_keep_number_sequence(string $today, int $expectedStatus): void
    {
        $this->travelTo(Carbon::parse($today));
        config(['legacy.sales.invoice_drafts_enabled' => false, 'legacy.sales.invoice_issue_enabled' => false]);
        $staff = $this->staff(admin: true);
        $this->actingAs($staff, 'staff')->get('/admin/invoices/invoice')->assertStatus(503);
        config(['legacy.database.writes_enabled' => true, 'legacy.database.read_only' => false,
            'legacy.sales.invoice_drafts_enabled' => true]);
        $this->get('/admin/invoices/invoice')->assertOk()->assertSee('Save draft');
        DB::connection('legacy')->table('taxes')->insert(['id' => 1, 'name' => 'SST', 'taxrate' => '6.00']);

        $data = $this->invoiceDraftData();
        $this->post('/admin/invoices/invoice', array_replace($data, ['intent' => 'issue']))->assertStatus(503);
        $this->assertSame(0, DB::connection('legacy')->table('invoices')->count());

        $this->post('/admin/invoices/invoice', $data)->assertSessionHasNoErrors()->assertRedirect();
        $draft = DB::connection('legacy')->table('invoices')->first();
        $this->assertSame(6, (int) $draft->status);
        $this->assertSame(1000000000, (int) $draft->number);
        $this->assertSame('INV-DRAFT', $draft->formatted_number);
        $this->assertSame('200.00', number_format((float) $draft->subtotal, 2, '.', ''));
        $this->assertSame('10.80', number_format((float) $draft->total_tax, 2, '.', ''));
        $this->assertSame('190.80', number_format((float) $draft->total, 2, '.', ''));
        $this->assertSame('25', DB::connection('legacy')->table('options')->where('name', 'next_invoice_number')->value('value'));
        $this->assertSame(1, DB::connection('legacy')->table('item_tax')->count());

        $this->get('/admin/invoices/invoice/'.$draft->id)->assertOk()->assertSee('SST');
        config(['legacy.sales.invoice_issue_enabled' => true]);
        $this->put('/admin/invoices/invoice/'.$draft->id, array_replace($data, ['intent' => 'issue']))
            ->assertSessionHasNoErrors()->assertRedirect();
        $issued = DB::connection('legacy')->table('invoices')->find($draft->id);
        $this->assertSame('INV-0025', $issued->formatted_number);
        $this->assertSame($expectedStatus, (int) $issued->status);
        $this->assertSame('26', DB::connection('legacy')->table('options')->where('name', 'next_invoice_number')->value('value'));
        $this->put('/admin/invoices/invoice/'.$draft->id, $data)->assertStatus(409);
    }

    /** @return array<string, array{string, int}> */
    public static function invoiceIssueDates(): array
    {
        return [
            'before due date' => ['2026-09-25 12:00:00', 1],
            'after due date' => ['2026-12-08 12:00:00', 4],
        ];
    }

    public function test_invoice_draft_rejects_invalid_customer_tax_and_unauthorized_staff(): void
    {
        config(['legacy.database.writes_enabled' => true, 'legacy.database.read_only' => false,
            'legacy.sales.invoice_drafts_enabled' => true]);
        $staff = $this->staff();
        $this->actingAs($staff, 'staff')->get('/admin/invoices/invoice')->assertForbidden();
        $this->permission($staff, 'create');
        $this->post('/admin/invoices/invoice', array_replace($this->invoiceDraftData(), ['clientid' => 999]))
            ->assertSessionHasErrors('clientid');
        $this->post('/admin/invoices/invoice', array_replace($this->invoiceDraftData(), [
            'items' => [['description' => 'Item', 'qty' => '1', 'rate' => '20', 'tax_ids' => [999]]],
        ]))->assertSessionHasErrors('items.0.tax_ids.0');
        $this->assertSame(0, DB::connection('legacy')->table('invoices')->count());
    }

    public function test_customer_invoice_portal_scopes_permission_customer_and_draft_visibility(): void
    {
        $contact = $this->invoiceContact();
        $own = $this->invoice(number: 201);
        $draft = $this->invoice(number: 202, status: 6);
        $foreign = $this->invoice(number: 203);
        DB::connection('legacy')->table('invoices')->where('id', $foreign)->update(['clientid' => 2]);

        $this->get('/clients/invoices')->assertRedirect();
        $this->actingAs($contact, 'client')->get('/clients/invoices')->assertOk()
            ->assertSee('INV-0201')->assertSee('INV-DRAFT')->assertDontSee('INV-0203');
        $this->get('/clients/invoice/'.$own)->assertOk()->assertSee('INV-0201');
        $this->get('/clients/invoice/'.$foreign)->assertNotFound();
        $this->get('/clients/invoice/'.$foreign.'/pdf')->assertNotFound();

        DB::connection('legacy')->table('options')->insert([
            'name' => 'exclude_invoice_from_client_area_with_draft_status', 'value' => '1',
        ]);
        $this->get('/clients/invoices')->assertOk()->assertDontSee('INV-DRAFT');
        $this->get('/clients/invoice/'.$draft)->assertNotFound();
        $this->get('/clients/invoice/'.$draft.'/pdf')->assertNotFound();
        DB::connection('legacy')->table('contact_permissions')->where('userid', $contact->getKey())->delete();
        $this->get('/clients/invoices')->assertForbidden();
        $this->get('/clients/invoice/'.$own)->assertForbidden();
    }

    public function test_customer_invoice_detail_and_pdf_show_only_customer_document_data(): void
    {
        $contact = $this->invoiceContact();
        $invoice = $this->invoice(number: 204, total: '150.00');
        DB::connection('legacy')->table('invoices')->where('id', $invoice)->update([
            'clientnote' => '<script>bad()</script> Customer note',
            'adminnote' => 'Staff-only secret',
        ]);
        DB::connection('legacy')->table('itemable')->insert([
            'rel_type' => 'invoice', 'rel_id' => $invoice, 'description' => 'Design service',
            'qty' => '1.00', 'rate' => '150.00', 'item_order' => 1,
        ]);
        $this->payment($invoice, '50.00');

        $this->actingAs($contact, 'client')->get('/clients/invoice/'.$invoice)->assertOk()
            ->assertSee('Design service')->assertSee('RM100.00')
            ->assertSee('Customer note')->assertDontSee('<script>', false)->assertDontSee('Staff-only secret');
        $this->get('/clients/invoice/'.$invoice.'/pdf?download=1')->assertOk()
            ->assertHeader('content-type', 'application/pdf')
            ->assertHeader('cache-control', 'no-store, private');
    }

    public function test_customer_invoice_attachment_download_requires_customer_visibility_and_ownership(): void
    {
        $contact = $this->invoiceContact();
        $invoice = $this->invoice(number: 205);
        $foreign = $this->invoice(number: 206);
        DB::connection('legacy')->table('invoices')->where('id', $foreign)->update(['clientid' => 2]);
        $visible = DB::connection('legacy')->table('files')->insertGetId([
            'rel_type' => 'invoice', 'rel_id' => $invoice, 'file_name' => 'shared.txt',
            'visible_to_customer' => 1, 'dateadded' => now(),
        ]);
        $private = DB::connection('legacy')->table('files')->insertGetId([
            'rel_type' => 'invoice', 'rel_id' => $invoice, 'file_name' => 'staff.txt',
            'visible_to_customer' => 0, 'dateadded' => now(),
        ]);
        $root = storage_path('framework/testing/mc-client-invoice-'.bin2hex(random_bytes(8)));
        File::ensureDirectoryExists($root);
        config(['filesystems.disks.local.root' => $root]);
        Storage::forgetDisk('local');
        Storage::disk('local')->put('attachments/invoices/'.$invoice.'/shared.txt', 'Shared document');
        Storage::disk('local')->put('attachments/invoices/'.$invoice.'/staff.txt', 'Staff secret');
        try {
            $this->actingAs($contact, 'client')->get('/clients/invoice/'.$invoice)
                ->assertOk()->assertSee('shared.txt')->assertDontSee('staff.txt');
            $this->get('/clients/invoice/'.$invoice.'/attachments/'.$visible.'/download')->assertOk();
            $this->get('/clients/invoice/'.$invoice.'/attachments/'.$private.'/download')->assertNotFound();
            $this->get('/clients/invoice/'.$foreign.'/attachments/'.$visible.'/download')->assertNotFound();
        } finally {
            File::deleteDirectory($root);
        }
    }

    private function invoiceContact(): Contact
    {
        if (! Schema::connection('legacy')->hasTable('contacts')) {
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
        }
        $id = DB::connection('legacy')->table('contacts')->insertGetId([
            'userid' => 1, 'firstname' => 'Client', 'lastname' => 'Contact',
            'email' => uniqid('invoice', true).'@example.test', 'active' => 1,
        ]);
        DB::connection('legacy')->table('contact_permissions')->insert(['userid' => $id, 'permission_id' => 1]);

        return Contact::query()->findOrFail($id);
    }

    private function invoiceDraftData(): array
    {
        return [
            'intent' => 'draft', 'clientid' => 1, 'currency' => 1,
            'date' => '2026-09-25', 'duedate' => '2026-10-10',
            'discount_type' => 'before_tax', 'discount_percent' => '10',
            'discount_total' => '0', 'adjustment' => '0',
            'items' => [['description' => 'Service', 'long_description' => 'Details', 'qty' => '2',
                'rate' => '100', 'tax_ids' => [1]]],
        ];
    }

    private function staff(bool $admin = false): Staff
    {
        $id = DB::connection('legacy')->table('staff')->insertGetId([
            'firstname' => 'Staff', 'lastname' => 'Member', 'email' => uniqid('sales', true).'@example.test',
            'password' => 'unused', 'admin' => $admin,
        ]);

        return Staff::query()->findOrFail($id);
    }

    private function permission(Staff $staff, string $capability): void
    {
        DB::connection('legacy')->table('staff_permissions')->insert([
            'staff_id' => $staff->getKey(), 'feature' => 'invoices', 'capability' => $capability,
        ]);
    }

    private function invoice(int $number = 1, ?int $creator = null, int $agent = 0, int $status = 1, string $total = '100.00'): int
    {
        return DB::connection('legacy')->table('invoices')->insertGetId([
            'clientid' => 1, 'currency' => 1, 'addedfrom' => $creator ?? 999,
            'sale_agent' => $agent, 'number' => $number, 'prefix' => 'INV-',
            'number_format' => 1, 'formatted_number' => 'INV-'.str_pad((string) $number, 4, '0', STR_PAD_LEFT),
            'status' => $status, 'date' => '2026-02-01', 'subtotal' => $total, 'total' => $total,
        ]);
    }

    private function payment(int $invoiceId, string $amount): int
    {
        return DB::connection('legacy')->table('invoicepaymentrecords')->insertGetId([
            'invoiceid' => $invoiceId, 'amount' => $amount, 'date' => '2026-02-02',
            'paymentmode' => '1', 'transactionid' => 'TX-'.$invoiceId,
        ]);
    }
}
