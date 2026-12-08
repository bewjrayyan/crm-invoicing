<?php

namespace Tests\Feature;

use App\Application\Sales\SalesDocumentPresentation;
use App\Models\Contact;
use App\Models\SalesItem;
use App\Models\Staff;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

final class SalesDocumentsDirectoryTest extends TestCase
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
            $table->unsignedInteger('leadid')->nullable();
        });
        Schema::connection('legacy')->create('countries', function (Blueprint $table): void {
            $table->increments('country_id');
            $table->string('short_name');
        });
        Schema::connection('legacy')->create('currencies', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('name');
            $table->string('symbol');
            $table->boolean('isdefault')->default(false);
            $table->string('decimal_separator')->nullable();
            $table->string('thousand_separator')->nullable();
            $table->string('placement')->nullable();
        });
        Schema::connection('legacy')->create('estimates', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('hash')->nullable();
            $table->unsignedInteger('clientid');
            $table->unsignedInteger('currency');
            $table->unsignedInteger('addedfrom');
            $table->unsignedInteger('sale_agent')->default(0);
            $table->unsignedInteger('number');
            $table->string('prefix')->nullable();
            $table->unsignedInteger('number_format')->default(1);
            $table->string('formatted_number')->nullable();
            $table->string('reference_no')->nullable();
            $table->unsignedInteger('status');
            $table->date('date');
            $table->date('expirydate')->nullable();
            $table->decimal('subtotal', 11, 2);
            $table->decimal('total_tax', 11, 2)->default(0);
            $table->decimal('total', 11, 2);
            $table->decimal('discount_total', 11, 2)->nullable();
            $table->decimal('adjustment', 11, 2)->nullable();
            $table->string('deleted_customer_name')->nullable();
            $table->text('clientnote')->nullable();
            $table->text('terms')->nullable();
            $table->text('billing_street')->nullable();
            $table->string('billing_city')->nullable();
            $table->string('billing_state')->nullable();
            $table->string('billing_zip')->nullable();
            $table->string('billing_country')->nullable();
            $table->text('shipping_street')->nullable();
            $table->string('shipping_city')->nullable();
            $table->string('shipping_state')->nullable();
            $table->string('shipping_zip')->nullable();
            $table->string('shipping_country')->nullable();
            $table->boolean('include_shipping')->default(false);
            $table->boolean('show_shipping_on_estimate')->default(false);
            $table->string('acceptance_firstname')->nullable();
            $table->string('acceptance_lastname')->nullable();
            $table->string('acceptance_email')->nullable();
            $table->dateTime('acceptance_date')->nullable();
            $table->string('acceptance_ip')->nullable();
        });
        Schema::connection('legacy')->create('proposals', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('hash')->nullable();
            $table->string('subject')->nullable();
            $table->text('content')->nullable();
            $table->string('proposal_to')->nullable();
            $table->unsignedInteger('addedfrom');
            $table->unsignedInteger('assigned')->nullable();
            $table->unsignedInteger('currency');
            $table->unsignedInteger('status');
            $table->string('rel_type')->nullable();
            $table->unsignedInteger('rel_id')->nullable();
            $table->date('date');
            $table->date('open_till')->nullable();
            $table->decimal('subtotal', 11, 2);
            $table->decimal('total_tax', 11, 2)->default(0);
            $table->decimal('total', 11, 2)->nullable();
        });
        Schema::connection('legacy')->create('itemable', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('rel_id');
            $table->string('rel_type');
            $table->text('description');
            $table->text('long_description')->nullable();
            $table->decimal('qty', 11, 2);
            $table->decimal('rate', 11, 2);
            $table->string('unit')->nullable();
            $table->unsignedInteger('item_order')->default(1);
        });
        Schema::connection('legacy')->create('item_tax', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('itemid');
            $table->string('rel_type');
            $table->string('taxname');
            $table->decimal('taxrate', 11, 2);
        });

        DB::connection('legacy')->table('options')->insert([
            ['name' => 'number_padding_prefixes', 'value' => '4'],
            ['name' => 'proposal_number_prefix', 'value' => 'PRO-'],
            ['name' => 'allow_staff_view_estimates_assigned', 'value' => '0'],
            ['name' => 'allow_staff_view_proposals_assigned', 'value' => '0'],
        ]);
        DB::connection('legacy')->table('clients')->insert(['userid' => 1, 'company' => 'Acme']);
        DB::connection('legacy')->table('countries')->insert(['country_id' => 133, 'short_name' => 'Malaysia']);
        DB::connection('legacy')->table('currencies')->insert([
            'id' => 1, 'name' => 'MYR', 'symbol' => 'RM', 'isdefault' => true,
            'decimal_separator' => '.', 'thousand_separator' => ',', 'placement' => 'before',
        ]);
    }

    public function test_estimate_visibility_and_filters(): void
    {
        $staff = $this->staff();
        $other = $this->staff();
        $own = $this->estimate(11, $staff->getKey());
        $assigned = $this->estimate(12, $other->getKey(), $staff->getKey());
        $hidden = $this->estimate(13, $other->getKey());

        $this->get('/admin/estimates')->assertRedirect();
        $this->actingAs($staff, 'staff')->get('/admin/estimates')->assertForbidden();
        $this->permission($staff, 'estimates', 'view_own');
        $this->get('/admin/estimates')->assertOk()->assertSee('EST-0011')->assertDontSee('EST-0012')->assertDontSee('EST-0013');
        $this->get('/admin/estimates/list_estimates/'.$own)->assertOk()->assertSee('RM100.25');
        $this->get('/admin/estimates/list_estimates/'.$assigned)->assertForbidden();
        $this->get('/admin/estimates/pdf/'.$assigned)->assertForbidden();
        $this->get('/admin/estimates/attachments/'.$assigned.'/999')->assertForbidden();

        DB::connection('legacy')->table('options')->where('name', 'allow_staff_view_estimates_assigned')->update(['value' => '1']);
        $this->get('/admin/estimates?status=2')->assertOk()->assertSee('EST-0012');
        $this->get('/admin/estimates/list_estimates/'.$assigned)->assertOk();
        $this->get('/admin/estimates/list_estimates/'.$hidden)->assertForbidden();
        $this->get('/admin/estimates?status=8')->assertSessionHasErrors('status');
    }

    public function test_customer_estimates_require_permission_and_hide_drafts_when_configured(): void
    {
        $visible = $this->estimate(41, 1);
        $draft = $this->estimate(42, 1);
        DB::connection('legacy')->table('estimates')->where('id', $draft)->update(['status' => 1]);
        $other = $this->estimate(43, 1);
        DB::connection('legacy')->table('estimates')->where('id', $other)->update(['clientid' => 2]);
        $contact = $this->customerContact();

        $this->get('/clients/estimates')->assertRedirect();
        $this->actingAs($contact, 'client')->get('/clients/estimates')->assertForbidden();
        $this->grantContact($contact, 2);
        $this->get('/clients/estimates')->assertOk()->assertSee('EST-0041')->assertSee('EST-0042')
            ->assertDontSee('EST-0043');
        $this->get('/clients/estimate/'.$visible)->assertOk()->assertSee('RM100.25')
            ->assertSee('View PDF')->assertSee('Download PDF');
        $this->get('/clients/estimate/'.$other)->assertNotFound();
        DB::connection('legacy')->table('options')->insert([
            'name' => 'exclude_estimate_from_client_area_with_draft_status', 'value' => '1',
        ]);
        $this->get('/clients/estimates')->assertOk()->assertDontSee('EST-0042');
        $this->get('/clients/estimates/1')->assertOk()->assertDontSee('EST-0042');
        $this->get('/clients/estimate/'.$draft)->assertNotFound();
    }

    public function test_customer_can_download_only_owned_estimate_pdf(): void
    {
        $estimate = $this->estimate(51, 1);
        $other = $this->estimate(52, 1);
        DB::connection('legacy')->table('estimates')->where('id', $other)->update(['clientid' => 2]);
        DB::connection('legacy')->table('itemable')->insert([
            'rel_id' => $estimate,
            'rel_type' => 'estimate',
            'description' => 'Consulting services',
            'qty' => '1.00',
            'rate' => '100.25',
            'item_order' => 1,
        ]);
        $contact = $this->customerContact();
        $this->grantContact($contact, 2);

        $response = $this->actingAs($contact, 'client')->get('/clients/estimate/'.$estimate.'/pdf')
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('Content-Disposition', 'inline; filename="EST-0051.pdf"')
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->assertStringStartsWith('%PDF-', (string) $response->getContent());
        $this->assertGreaterThan(1000, strlen((string) $response->getContent()));
        $this->get('/clients/estimate/'.$other.'/pdf')->assertNotFound();
        $this->get('/clients/estimate/'.$estimate.'/pdf?download=1')
            ->assertHeader('Content-Disposition', 'attachment; filename="EST-0051.pdf"');
    }

    public function test_sales_document_pdf_line_totals_round_using_integer_cents(): void
    {
        $presentation = new SalesDocumentPresentation;
        $positive = new SalesItem;
        $positive->setAttribute('rate', '0.01');
        $positive->setAttribute('qty', '0.50');
        $negative = new SalesItem;
        $negative->setAttribute('rate', '-0.01');
        $negative->setAttribute('qty', '0.50');

        $this->assertSame('0.01', $presentation->lineTotal($positive));
        $this->assertSame('-0.01', $presentation->lineTotal($negative));
    }

    public function test_customer_proposals_include_linked_lead_but_never_other_customers(): void
    {
        DB::connection('legacy')->table('clients')->where('userid', 1)->update(['leadid' => 55]);
        $customerProposal = $this->proposal('Customer proposal', 1);
        DB::connection('legacy')->table('proposals')->where('id', $customerProposal)
            ->update(['rel_type' => 'customer', 'rel_id' => 1]);
        $leadProposal = $this->proposal('Lead proposal', 1);
        DB::connection('legacy')->table('proposals')->where('id', $leadProposal)
            ->update(['rel_type' => 'lead', 'rel_id' => 55]);
        $otherProposal = $this->proposal('Private proposal', 1);
        DB::connection('legacy')->table('proposals')->where('id', $otherProposal)
            ->update(['rel_type' => 'customer', 'rel_id' => 2]);
        $draft = $this->proposal('Draft proposal', 1);
        DB::connection('legacy')->table('proposals')->where('id', $draft)
            ->update(['rel_type' => 'lead', 'rel_id' => 55, 'status' => 6]);
        $contact = $this->customerContact();

        $this->actingAs($contact, 'client')->get('/clients/proposals')->assertForbidden();
        $this->grantContact($contact, 4);
        $this->get('/clients/proposals')->assertOk()->assertSee('Customer proposal')
            ->assertSee('Lead proposal')->assertDontSee('Private proposal')->assertSee('Draft proposal');
        $this->get('/clients/proposal/'.$customerProposal)->assertOk()
            ->assertDontSee('<script>Unsafe</script>', false);
        $pdf = $this->get('/clients/proposal/'.$customerProposal.'/pdf')
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('Content-Disposition', 'inline; filename="PRO-0001.pdf"')
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->assertStringStartsWith('%PDF-', (string) $pdf->getContent());
        $this->get('/clients/proposal/'.$otherProposal.'/pdf')->assertNotFound();
        $this->get('/clients/proposal/'.$otherProposal)->assertNotFound();
        DB::connection('legacy')->table('options')->insert([
            'name' => 'exclude_proposal_from_client_area_with_draft_status', 'value' => '1',
        ]);
        $this->get('/clients/proposals')->assertOk()->assertDontSee('Draft proposal');
        $this->get('/clients/proposal/'.$draft)->assertNotFound();
        $this->get('/clients/proposal/'.$leadProposal)->assertOk();
        DB::connection('legacy')->table('contacts')->where('id', $contact->getKey())->update(['active' => 0]);
        $contact->refresh();
        $this->get('/clients/proposals')->assertForbidden();
    }

    public function test_estimate_and_proposal_hash_links_are_read_only_public_views(): void
    {
        $estimate = $this->estimate(61, 1);
        $proposal = $this->proposal('Shared proposal', 1);
        DB::connection('legacy')->table('estimates')->where('id', $estimate)->update([
            'hash' => '0123456789abcdef0123456789abcdef',
        ]);
        DB::connection('legacy')->table('proposals')->where('id', $proposal)->update([
            'hash' => 'fedcba9876543210fedcba9876543210',
        ]);

        $this->get('/estimate/'.$estimate.'/0123456789abcdef0123456789abcdef')
            ->assertOk()
            ->assertSee('EST-0061')
            ->assertDontSee('All estimates')
            ->assertDontSee('View PDF')
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->get('/proposal/'.$proposal.'/fedcba9876543210fedcba9876543210')
            ->assertOk()
            ->assertSee('Shared proposal')
            ->assertDontSee('All proposals')
            ->assertDontSee('View PDF')
            ->assertDontSee('<script>Unsafe</script>', false)
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->get('/estimate/'.$estimate.'/invalid')->assertNotFound();
        $this->get('/proposal/'.$proposal.'/invalid')->assertNotFound();
        $this->assertSame(2, DB::connection('legacy')->table('estimates')->where('id', $estimate)->value('status'));
        $this->assertSame(1, DB::connection('legacy')->table('proposals')->where('id', $proposal)->value('status'));
    }

    public function test_public_estimate_link_honors_legacy_login_and_customer_ownership_option(): void
    {
        $estimate = $this->estimate(62, 1);
        $hash = '1234567890abcdef1234567890abcdef';
        DB::connection('legacy')->table('estimates')->where('id', $estimate)->update(['hash' => $hash]);
        DB::connection('legacy')->table('options')->insert([
            'name' => 'view_estimate_only_logged_in',
            'value' => '1',
        ]);

        $this->get('/estimate/'.$estimate.'/'.$hash)->assertRedirect(route('client.login'));
        $this->get('/estimate/'.$estimate.'/incorrect-hash')->assertRedirect(route('client.login'));

        $contact = $this->customerContact();
        $this->actingAs($contact, 'client')->get('/estimate/'.$estimate.'/'.$hash)->assertOk();

        $otherContact = $this->customerContact(2);
        $this->actingAs($otherContact, 'client')->get('/estimate/'.$estimate.'/'.$hash)->assertNotFound();
    }

    public function test_authorized_staff_details_expose_existing_public_hash_links(): void
    {
        $staff = $this->staff();
        $this->permission($staff, 'estimates', 'view');
        $this->permission($staff, 'proposals', 'view');
        $estimate = $this->estimate(63, $staff->getKey());
        $proposal = $this->proposal('Staff share link', $staff->getKey());
        $estimateHash = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';
        $proposalHash = 'bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb';
        DB::connection('legacy')->table('estimates')->where('id', $estimate)->update(['hash' => $estimateHash]);
        DB::connection('legacy')->table('proposals')->where('id', $proposal)->update(['hash' => $proposalHash]);

        $this->actingAs($staff, 'staff')->get('/admin/estimates/list_estimates/'.$estimate)
            ->assertOk()
            ->assertSee(route('public.sales.estimates.show', ['estimateId' => $estimate, 'hash' => $estimateHash]), false);
        $this->get('/admin/proposals/list_proposals/'.$proposal)
            ->assertOk()
            ->assertSee(route('public.sales.proposals.show', ['proposalId' => $proposal, 'hash' => $proposalHash]), false);
    }

    public function test_proposal_visibility_and_escaped_content(): void
    {
        $staff = $this->staff();
        $other = $this->staff();
        $own = $this->proposal('Own proposal', $staff->getKey());
        $assigned = $this->proposal('Assigned proposal', $other->getKey(), $staff->getKey());
        $hidden = $this->proposal('Hidden proposal', $other->getKey());

        $this->get('/admin/proposals')->assertRedirect();
        $this->actingAs($staff, 'staff')->get('/admin/proposals')->assertForbidden();
        $this->permission($staff, 'proposals', 'view_own');
        $this->get('/admin/proposals')->assertOk()->assertSee('Own proposal')->assertDontSee('Assigned proposal')->assertDontSee('Hidden proposal');
        $this->get('/admin/proposals/list_proposals/'.$own)->assertOk()->assertSee('&lt;script&gt;Unsafe&lt;/script&gt;', false)->assertDontSee('<script>Unsafe</script>', false);
        $this->get('/admin/proposals/list_proposals/'.$assigned)->assertForbidden();

        DB::connection('legacy')->table('options')->where('name', 'allow_staff_view_proposals_assigned')->update(['value' => '1']);
        $this->get('/admin/proposals?q=Assigned')->assertOk()->assertSee('Assigned proposal')->assertDontSee('Own proposal');
        $this->get('/admin/proposals/list_proposals/'.$assigned)->assertOk();
        $this->get('/admin/proposals/list_proposals/'.$hidden)->assertForbidden();
        $this->get('/admin/proposals?status=9')->assertSessionHasErrors('status');
    }

    public function test_global_sales_view_shows_items_and_tax_without_leaking_html(): void
    {
        $staff = $this->staff();
        $this->permission($staff, 'estimates', 'view');
        $this->permission($staff, 'proposals', 'view');
        $estimate = $this->estimate(24, 999);
        $proposal = $this->proposal('Global proposal', 999);
        $estimateItem = DB::connection('legacy')->table('itemable')->insertGetId([
            'rel_id' => $estimate, 'rel_type' => 'estimate', 'description' => '<script>Estimate</script>',
            'qty' => '1.00', 'rate' => '100.25', 'item_order' => 1,
        ]);
        $proposalItem = DB::connection('legacy')->table('itemable')->insertGetId([
            'rel_id' => $proposal, 'rel_type' => 'proposal', 'description' => 'Proposal item',
            'qty' => '2.00', 'rate' => '125.00', 'item_order' => 1,
        ]);
        DB::connection('legacy')->table('item_tax')->insert([
            ['itemid' => $estimateItem, 'rel_type' => 'estimate', 'taxname' => 'SST', 'taxrate' => '6.00'],
            ['itemid' => $proposalItem, 'rel_type' => 'proposal', 'taxname' => 'VAT', 'taxrate' => '8.00'],
        ]);

        $this->actingAs($staff, 'staff')->get('/admin/estimates/list_estimates/'.$estimate)->assertOk()
            ->assertSee('&lt;script&gt;Estimate&lt;/script&gt;', false)->assertDontSee('<script>Estimate</script>', false)
            ->assertSee('SST');
        $this->get('/admin/proposals/list_proposals/'.$proposal)->assertOk()->assertSee('Proposal item')->assertSee('VAT');
        $this->get('/admin/proposals?status=1')->assertOk()->assertSee('Global proposal');
    }

    public function test_estimate_detail_renders_scoped_read_only_workspace_pdf_and_private_attachments(): void
    {
        Storage::fake('local');
        $staff = $this->staff();
        $this->permission($staff, 'estimates', 'view');
        $estimate = $this->estimate(25, $staff->getKey());
        $otherEstimate = $this->estimate(26, $staff->getKey());
        DB::connection('legacy')->table('estimates')->where('id', $estimate)->update([
            'status' => 4,
            'discount_total' => '10.00',
            'adjustment' => '2.00',
            'billing_street' => '12 Main St<br />Suite 3',
            'billing_city' => 'Kuala Lumpur',
            'billing_country' => '133',
            'include_shipping' => true,
            'show_shipping_on_estimate' => true,
            'shipping_street' => 'Warehouse Road',
            'shipping_country' => '133',
            'acceptance_firstname' => 'Aminah',
            'acceptance_lastname' => 'Rahman',
            'acceptance_email' => 'aminah@example.test',
            'acceptance_date' => '2026-02-02 10:00:00',
            'acceptance_ip' => '192.0.2.10',
            'clientnote' => 'Please confirm<br />the listed items.',
            'terms' => 'Valid for 30 days.',
        ]);
        $item = DB::connection('legacy')->table('itemable')->insertGetId([
            'rel_id' => $estimate, 'rel_type' => 'estimate', 'description' => 'Consulting',
            'long_description' => '<p>First line</p><p>Second line<br />extra</p>',
            'qty' => '2.00', 'rate' => '100.25', 'item_order' => 1,
        ]);
        DB::connection('legacy')->table('item_tax')->insert([
            'itemid' => $item, 'rel_type' => 'estimate', 'taxname' => 'SST', 'taxrate' => '6.00',
        ]);

        Schema::connection('legacy')->create('sales_activity', function (Blueprint $table): void {
            $table->increments('id');
            $table->text('description');
            $table->string('full_name');
            $table->dateTime('date');
            $table->unsignedInteger('rel_id');
            $table->string('rel_type');
        });
        Schema::connection('legacy')->create('tasks', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('name');
            $table->unsignedInteger('status');
            $table->date('duedate')->nullable();
            $table->dateTime('dateadded')->nullable();
            $table->string('rel_type');
            $table->unsignedInteger('rel_id');
            $table->unsignedInteger('addedfrom');
            $table->boolean('is_added_from_contact')->default(false);
            $table->boolean('is_public')->default(false);
        });
        Schema::connection('legacy')->create('reminders', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('rel_type');
            $table->unsignedInteger('rel_id');
            $table->unsignedInteger('staff');
            $table->unsignedInteger('creator');
            $table->text('description');
            $table->dateTime('date');
            $table->boolean('isnotified')->default(false);
        });
        Schema::connection('legacy')->create('notes', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('rel_type');
            $table->unsignedInteger('rel_id');
            $table->text('description');
            $table->dateTime('dateadded');
            $table->unsignedInteger('addedfrom');
        });
        Schema::connection('legacy')->create('tracked_mails', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('rel_type');
            $table->unsignedInteger('rel_id');
            $table->string('subject');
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
            $table->string('rel_type');
            $table->unsignedInteger('rel_id');
            $table->string('file_name');
            $table->boolean('external')->default(false);
            $table->dateTime('dateadded')->nullable();
            $table->boolean('visible_to_customer')->default(false);
            $table->unsignedInteger('staffid')->default(0);
        });
        DB::connection('legacy')->table('sales_activity')->insert([
            'description' => 'invoice_activity_estimate_activity_added_item', 'full_name' => 'Sales Rep',
            'date' => '2026-02-01 09:00:00', 'rel_id' => $estimate, 'rel_type' => 'estimate',
        ]);
        DB::connection('legacy')->table('tasks')->insert([
            ['name' => 'Prepare estimate', 'status' => 4, 'duedate' => '2026-02-05', 'dateadded' => '2026-02-01 08:00:00', 'rel_type' => 'estimate', 'rel_id' => $estimate, 'addedfrom' => $staff->getKey(), 'is_added_from_contact' => false, 'is_public' => false],
            ['name' => 'Private unrelated task', 'status' => 4, 'duedate' => null, 'dateadded' => null, 'rel_type' => 'estimate', 'rel_id' => $estimate, 'addedfrom' => $staff->getKey() + 1, 'is_added_from_contact' => false, 'is_public' => false],
            ['name' => 'Other estimate task', 'status' => 4, 'duedate' => null, 'dateadded' => null, 'rel_type' => 'estimate', 'rel_id' => $otherEstimate, 'addedfrom' => $staff->getKey(), 'is_added_from_contact' => false, 'is_public' => false],
        ]);
        DB::connection('legacy')->table('reminders')->insert([
            ['rel_type' => 'estimate', 'rel_id' => $estimate, 'staff' => $staff->getKey(), 'creator' => 0, 'description' => 'Call customer', 'date' => '2026-02-03 09:00:00', 'isnotified' => false],
            ['rel_type' => 'estimate', 'rel_id' => $estimate, 'staff' => $staff->getKey() + 1, 'creator' => $staff->getKey() + 1, 'description' => 'Private reminder', 'date' => '2026-02-03 09:00:00', 'isnotified' => false],
        ]);
        DB::connection('legacy')->table('notes')->insert([
            ['rel_type' => 'estimate', 'rel_id' => $estimate, 'description' => 'Estimate note', 'dateadded' => '2026-02-01 09:00:00', 'addedfrom' => $staff->getKey()],
            ['rel_type' => 'estimate', 'rel_id' => $otherEstimate, 'description' => 'Other estimate note', 'dateadded' => '2026-02-01 09:00:00', 'addedfrom' => $staff->getKey()],
        ]);
        DB::connection('legacy')->table('tracked_mails')->insert([
            'rel_type' => 'estimate', 'rel_id' => $estimate, 'subject' => 'Estimate sent',
            'email' => 'client@example.test', 'date' => '2026-02-01 09:00:00',
        ]);
        DB::connection('legacy')->table('views_tracking')->insert([
            'rel_type' => 'estimate', 'rel_id' => $estimate, 'date' => '2026-02-01 10:00:00', 'view_ip' => '192.0.2.11',
        ]);
        $attachment = DB::connection('legacy')->table('files')->insertGetId([
            'rel_type' => 'estimate', 'rel_id' => $estimate, 'file_name' => 'estimate.pdf',
            'dateadded' => '2026-02-01 10:00:00', 'staffid' => $staff->getKey(),
        ]);
        Storage::disk('local')->put('attachments/estimates/'.$estimate.'/estimate.pdf', 'private estimate file');

        $response = $this->actingAs($staff, 'staff')->get('/admin/estimates/list_estimates/'.$estimate);
        $response->assertOk()
            ->assertSee('data-estimate-tabs', false)
            ->assertSee('class="mc-estimate-workspace"', false)
            ->assertSee('class="mc-estimate-document-stage"', false)
            ->assertSee('id="estimate-details-tab" href="#estimate-details"', false)
            ->assertSee('data-estimate-fullscreen', false)
            ->assertSee('data-estimate-zoom-target', false)
            ->assertSee('title="Estimate-to-invoice conversion is not migrated yet"', false)
            ->assertSee('id="estimate-preview" class="mc-invoice-paper"', false)
            ->assertSee('aria-controls="estimate-details"', false)
            ->assertSee('id="estimate-activity" class="mc-estimate-related" data-estimate-panel hidden', false)
            ->assertSee('ESTIMATE')
            ->assertSee('First line')
            ->assertSee('Second line')
            ->assertSee('extra')
            ->assertDontSee('&lt;br /&gt;', false)
            ->assertSee('Kuala Lumpur')
            ->assertSee('Malaysia')
            ->assertSee('Warehouse Road')
            ->assertSee('Estimate note')
            ->assertDontSee('Other estimate note')
            ->assertSee('Call customer')
            ->assertDontSee('Private reminder')
            ->assertSee('Prepare estimate')
            ->assertDontSee('Private unrelated task')
            ->assertSee('Estimate sent')
            ->assertSee('Added item')
            ->assertSee('192.0.2.11')
            ->assertSee('Aminah Rahman')
            ->assertSee(route('staff.estimates.attachments.download', ['estimate' => $estimate, 'attachment' => $attachment]), false);

        $pdf = $this->get('/admin/estimates/pdf/'.$estimate)->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-', (string) $pdf->getContent());
        $this->get('/admin/estimates/attachments/'.$estimate.'/'.$attachment)
            ->assertDownload('estimate.pdf')->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->get('/admin/estimates/attachments/'.$estimate.'/9999')->assertNotFound();
    }

    public function test_assigned_only_access_is_limited_to_assigned_records(): void
    {
        $staff = $this->staff();
        $other = $this->staff();
        $assignedEstimate = $this->estimate(31, $other->getKey(), $staff->getKey());
        $hiddenEstimate = $this->estimate(32, $other->getKey());
        $assignedProposal = $this->proposal('Assigned only', $other->getKey(), $staff->getKey());
        $hiddenProposal = $this->proposal('Not assigned', $other->getKey());
        DB::connection('legacy')->table('options')->where('name', 'allow_staff_view_estimates_assigned')->update(['value' => '1']);
        DB::connection('legacy')->table('options')->where('name', 'allow_staff_view_proposals_assigned')->update(['value' => '1']);

        $this->actingAs($staff, 'staff')->get('/admin/estimates')->assertOk()->assertSee('EST-0031')->assertDontSee('EST-0032');
        $this->get('/admin/estimates/list_estimates/'.$assignedEstimate)->assertOk();
        $this->get('/admin/estimates/list_estimates/'.$hiddenEstimate)->assertForbidden();
        $this->get('/admin/proposals')->assertOk()->assertSee('Assigned only')->assertDontSee('Not assigned');
        $this->get('/admin/proposals/list_proposals/'.$assignedProposal)->assertOk();
        $this->get('/admin/proposals/list_proposals/'.$hiddenProposal)->assertForbidden();
    }

    private function staff(): Staff
    {
        $id = DB::connection('legacy')->table('staff')->insertGetId([
            'firstname' => 'Sales', 'lastname' => 'Staff', 'email' => uniqid('sales', true).'@example.test',
            'password' => 'unused', 'admin' => false,
        ]);

        return Staff::query()->findOrFail($id);
    }

    private function customerContact(int $customerId = 1): Contact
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
            'userid' => $customerId, 'firstname' => 'Client', 'lastname' => 'Contact',
            'email' => uniqid('sales-client', true).'@example.test', 'active' => 1,
        ]);

        return Contact::query()->findOrFail($id);
    }

    private function grantContact(Contact $contact, int $permissionId): void
    {
        DB::connection('legacy')->table('contact_permissions')->insert([
            'userid' => $contact->getKey(), 'permission_id' => $permissionId,
        ]);
    }

    private function permission(Staff $staff, string $feature, string $capability): void
    {
        DB::connection('legacy')->table('staff_permissions')->insert([
            'staff_id' => $staff->getKey(), 'feature' => $feature, 'capability' => $capability,
        ]);
    }

    private function estimate(int $number, int $creator, int $agent = 0): int
    {
        return DB::connection('legacy')->table('estimates')->insertGetId([
            'clientid' => 1, 'currency' => 1, 'addedfrom' => $creator, 'sale_agent' => $agent,
            'number' => $number, 'prefix' => 'EST-', 'number_format' => 1,
            'formatted_number' => 'EST-'.str_pad((string) $number, 4, '0', STR_PAD_LEFT),
            'status' => 2, 'date' => '2026-02-01', 'subtotal' => '100.25', 'total' => '100.25',
        ]);
    }

    private function proposal(string $subject, int $creator, int $assignee = 0): int
    {
        return DB::connection('legacy')->table('proposals')->insertGetId([
            'subject' => $subject, 'content' => '<script>Unsafe</script>', 'proposal_to' => 'Client',
            'addedfrom' => $creator, 'assigned' => $assignee, 'currency' => 1, 'status' => 1,
            'date' => '2026-02-01', 'subtotal' => '250.00', 'total' => '250.00',
        ]);
    }
}
