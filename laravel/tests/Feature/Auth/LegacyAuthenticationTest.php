<?php

namespace Tests\Feature\Auth;

use App\Infrastructure\Legacy\CodeIgniterEncrypter;
use App\Models\Contact;
use App\Models\Staff;
use App\Notifications\LegacyPasswordResetNotification;
use App\Notifications\PasswordChangedNotification;
use App\Notifications\StaffTwoFactorCodeNotification;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class LegacyAuthenticationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // The application boots with the production read-only listener attached.
        // Recreate only this in-memory test connection so fixtures can be loaded.
        config([
            'database.connections.legacy' => [
                'driver' => 'sqlite',
                'database' => ':memory:',
                'prefix' => 'tbl',
                'foreign_key_constraints' => true,
            ],
            'legacy.enabled' => true,
            'legacy.url' => 'https://legacy.example.test',
            'legacy.database.connection' => 'legacy',
            'legacy.database.read_only' => false,
            'legacy.database.writes_enabled' => true,
            'legacy.encryption_key' => '12345678901234567890123456789012',
        ]);
        DB::purge('legacy');

        Schema::connection('legacy')->create('contacts', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('userid');
            $table->string('firstname');
            $table->string('lastname');
            $table->string('email', 100)->index();
            $table->string('password')->nullable();
            $table->string('new_pass_key', 32)->nullable();
            $table->dateTime('new_pass_key_requested')->nullable();
            $table->dateTime('last_password_change')->nullable();
            $table->string('last_ip', 40)->nullable();
            $table->dateTime('last_login')->nullable();
            $table->boolean('active')->default(true);
        });

        Schema::connection('legacy')->create('staff', function (Blueprint $table): void {
            $table->increments('staffid');
            $table->string('firstname');
            $table->string('lastname');
            $table->string('email', 100)->index();
            $table->string('password');
            $table->string('new_pass_key', 32)->nullable();
            $table->dateTime('new_pass_key_requested')->nullable();
            $table->dateTime('last_password_change')->nullable();
            $table->string('last_ip', 40)->nullable();
            $table->dateTime('last_login')->nullable();
            $table->boolean('active')->default(true);
            $table->boolean('admin')->default(false);
            $table->boolean('two_factor_auth_enabled')->default(false);
            $table->string('two_factor_auth_code', 100)->nullable();
            $table->dateTime('two_factor_auth_code_requested')->nullable();
            $table->text('google_auth_secret')->nullable();
        });

        Schema::connection('legacy')->create('staff_permissions', function (Blueprint $table): void {
            $table->unsignedInteger('staff_id');
            $table->string('feature', 40);
            $table->string('capability', 100);
        });

        Schema::connection('legacy')->create('activity_log', function (Blueprint $table): void {
            $table->increments('id');
            $table->text('description');
            $table->dateTime('date');
            $table->string('staffid', 100)->nullable();
        });

        Schema::connection('legacy')->create('announcements', function (Blueprint $table): void {
            $table->increments('announcementid');
            $table->string('name');
            $table->text('message')->nullable();
            $table->boolean('showtousers');
            $table->boolean('showtostaff');
            $table->boolean('showname');
            $table->dateTime('dateadded');
            $table->string('userid');
        });

        Schema::connection('legacy')->create('dismissed_announcements', function (Blueprint $table): void {
            $table->increments('dismissedannouncementid');
            $table->integer('announcementid');
            $table->boolean('staff');
            $table->integer('userid');
        });
    }

    public function test_login_pages_render_their_expected_forms(): void
    {
        $this->get('/authentication/login')
            ->assertOk()
            ->assertSee('Sign in to your account')
            ->assertDontSee('mc-adminator-auth')
            ->assertSee('name="email"', escape: false)
            ->assertSee('name="_token"', escape: false);

        $this->get('/admin/authentication')
            ->assertOk()
            ->assertSee('Sign in to the workspace')
            ->assertSee('mc-adminator-auth')
            ->assertSee('name="password"', escape: false);
    }

    public function test_password_reset_request_is_generic_and_stores_a_token_for_an_active_identity(): void
    {
        Notification::fake();
        $staff = $this->createStaff();

        $this->post('/admin/authentication/forgot_password', [
            'email' => ' STAFF@EXAMPLE.TEST ',
        ])->assertRedirect()
            ->assertSessionHas('status', 'If an active account matches that email, a password reset link has been sent.');

        $staff->refresh();
        $this->assertNotNull($staff->new_pass_key_requested);
        $this->assertSame(32, strlen((string) $staff->new_pass_key));
        Notification::assertSentTo($staff, LegacyPasswordResetNotification::class);

        $this->post('/admin/authentication/forgot_password', [
            'email' => 'missing@example.test',
        ])->assertRedirect()
            ->assertSessionHas('status', 'If an active account matches that email, a password reset link has been sent.');
    }

    public function test_staff_can_use_a_valid_password_reset_link_and_the_change_is_audited(): void
    {
        Notification::fake();
        $staff = $this->createStaff([
            'new_pass_key' => 'valid-staff-token',
            'new_pass_key_requested' => now(),
        ]);

        $this->get('/admin/authentication/reset_password/1/'.$staff->getKey().'/valid-staff-token')
            ->assertOk()
            ->assertSee('Choose a new password');

        $this->post('/admin/authentication/reset_password/1/'.$staff->getKey().'/valid-staff-token', [
            'password' => 'new-secure-password',
            'passwordr' => 'new-secure-password',
        ])->assertRedirect(route('staff.login'))
            ->assertSessionHas('status', 'Your password has been reset. You can now sign in.');

        $staff->refresh();
        $this->assertTrue(Hash::check('new-secure-password', $staff->password));
        $this->assertNull($staff->new_pass_key);
        $this->assertNull($staff->new_pass_key_requested);
        $this->assertNotNull($staff->last_password_change);
        $this->assertDatabaseHas('activity_log', [
            'description' => 'User Reseted Password [User ID: '.$staff->getKey().', Is Staff Member: Yes, IP: 127.0.0.1]',
            'staffid' => '0',
        ], 'legacy');
        Notification::assertSentTo($staff, PasswordChangedNotification::class);

        $this->post('/admin/authentication', [
            'email' => $staff->email,
            'password' => 'new-secure-password',
        ])->assertRedirect(route('staff.dashboard'));
        $this->assertAuthenticatedAs($staff, 'staff');
    }

    public function test_client_can_reset_a_password_using_the_legacy_compatible_url(): void
    {
        $contact = $this->createContact([
            'new_pass_key' => 'valid-client-token',
            'new_pass_key_requested' => now(),
        ]);

        $this->post('/authentication/reset_password/0/'.$contact->getKey().'/valid-client-token', [
            'password' => 'new-client-password',
            'passwordr' => 'new-client-password',
        ])->assertRedirect(route('client.login'));

        $contact->refresh();
        $this->assertTrue(Hash::check('new-client-password', $contact->password));
        $this->assertDatabaseHas('activity_log', [
            'description' => 'User Reseted Password [User ID: '.$contact->getKey().', Is Staff Member: No, IP: 127.0.0.1]',
        ], 'legacy');
    }

    public function test_expired_or_cross_guard_password_reset_links_are_rejected(): void
    {
        $staff = $this->createStaff([
            'new_pass_key' => 'expired-token',
            'new_pass_key_requested' => now()->subHours(2),
        ]);

        $this->get('/admin/authentication/reset_password/1/'.$staff->getKey().'/expired-token')
            ->assertRedirect(route('staff.login'))
            ->assertSessionHasErrors('email');

        $this->get('/admin/authentication/reset_password/0/'.$staff->getKey().'/expired-token')
            ->assertNotFound();

        $this->assertTrue(Hash::check('correct-password', $staff->fresh()->password));
    }

    public function test_initial_password_link_has_a_48_hour_lifetime_and_legacy_activity_log(): void
    {
        $contact = $this->createContact([
            'password' => null,
            'new_pass_key' => 'new-contact-token',
            'new_pass_key_requested' => now()->subHours(47),
        ]);

        $url = '/authentication/set_password/0/'.$contact->getKey().'/new-contact-token';
        $this->get($url)->assertOk()->assertSee('Set your password');
        $this->post($url, [
            'password' => 'first-secure-password',
            'passwordr' => 'first-secure-password',
        ])->assertRedirect(route('client.login'));

        $this->assertTrue(Hash::check('first-secure-password', $contact->fresh()->password));
        $this->assertDatabaseHas('activity_log', [
            'description' => 'User Set Password [User ID: '.$contact->getKey().', Is Staff Member: No, IP: 127.0.0.1]',
        ], 'legacy');

        $this->get($url)->assertRedirect(route('client.login'));
    }

    public function test_initial_password_link_expires_after_48_hours(): void
    {
        $contact = $this->createContact([
            'new_pass_key' => 'expired-set-token',
            'new_pass_key_requested' => now()->subHours(49),
        ]);

        $this->get('/authentication/set_password/0/'.$contact->getKey().'/expired-set-token')
            ->assertRedirect(route('client.login'))
            ->assertSessionHasErrors('email');
    }

    public function test_password_reset_requires_confirmation_and_eight_characters(): void
    {
        $contact = $this->createContact([
            'new_pass_key' => 'validation-token',
            'new_pass_key_requested' => now(),
        ]);

        $this->from('/authentication/reset_password/0/'.$contact->getKey().'/validation-token')
            ->post('/authentication/reset_password/0/'.$contact->getKey().'/validation-token', [
                'password' => 'short',
                'passwordr' => 'different',
            ])->assertRedirect('/authentication/reset_password/0/'.$contact->getKey().'/validation-token')
            ->assertSessionHasErrors('password');

        $this->assertTrue(Hash::check('correct-password', $contact->fresh()->password));
    }

    public function test_client_login_normalizes_email_and_establishes_legacy_compatible_session_keys(): void
    {
        $contact = $this->createContact();

        $response = $this->post('/authentication/login', [
            'email' => ' CLIENT@EXAMPLE.TEST ',
            'password' => 'correct-password',
        ]);

        $response->assertRedirect(route('client.dashboard'));
        $response->assertSessionHas('client_logged_in', true);
        $response->assertSessionHas('client_user_id', 41);
        $response->assertSessionHas('contact_user_id', $contact->getKey());
        $this->assertAuthenticatedAs($contact, 'client');
        $this->assertGuest('staff');
        $this->assertSame('127.0.0.1', $contact->fresh()->last_ip);
        $this->assertNotNull($contact->fresh()->last_login);
    }

    public function test_staff_login_establishes_staff_session_without_writing_legacy_login_metadata(): void
    {
        $staff = $this->createStaff();

        $response = $this->post('/admin/authentication', [
            'email' => 'staff@example.test',
            'password' => 'correct-password',
        ]);

        $response->assertRedirect(route('staff.dashboard'));
        $response->assertSessionHas('staff_logged_in', true);
        $response->assertSessionHas('staff_user_id', $staff->getKey());
        $this->assertAuthenticatedAs($staff, 'staff');
        $this->assertGuest('client');
        $this->assertSame('127.0.0.1', $staff->fresh()->last_ip);
        $this->assertDatabaseHas('activity_log', [
            'description' => 'User Successfully Logged In [User Id: '.$staff->getKey().', Is Staff Member: Yes, IP: 127.0.0.1]',
        ], 'legacy');
    }

    public function test_staff_login_accepts_legacy_phpass_bcrypt_2a_hashes_on_php_84(): void
    {
        $bcrypt = Hash::make('correct-password');
        $legacyHash = '$2a$'.substr($bcrypt, 4);
        $staff = $this->createStaff(['password' => $legacyHash, 'admin' => true]);

        $this->post('/admin/authentication', [
            'email' => 'staff@example.test',
            'password' => 'correct-password',
        ])->assertRedirect(route('staff.dashboard'));

        $this->assertAuthenticatedAs($staff, 'staff');

        $this->get('/admin')
            ->assertOk()
            ->assertSee('mc-adminator')
            ->assertSee('aria-controls="admin-sidebar" aria-expanded="false" data-admin-menu-toggle', false)
            ->assertSee('data-admin-menu-backdrop', false)
            ->assertSee('Designed by')
            ->assertSee('Colorlib')
            ->assertSee('My To Do Items')
            ->assertSee('Customers');
    }

    public function test_admin_dashboard_displays_live_legacy_summary_without_exposing_global_totals_to_staff(): void
    {
        Schema::connection('legacy')->create('invoices', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('status');
        });
        Schema::connection('legacy')->create('projects', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('name');
            $table->unsignedInteger('status');
            $table->date('start_date');
            $table->date('project_created');
        });
        Schema::connection('legacy')->create('tasks', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('status');
        });
        Schema::connection('legacy')->create('leads', function (Blueprint $table): void {
            $table->increments('id');
            $table->boolean('junk');
            $table->unsignedInteger('status');
        });

        DB::connection('legacy')->table('invoices')->insert([['status' => 1], ['status' => 2], ['status' => 6]]);
        DB::connection('legacy')->table('projects')->insert(['name' => 'Visible Project', 'status' => 2, 'start_date' => '2026-01-01', 'project_created' => '2026-01-01']);
        DB::connection('legacy')->table('tasks')->insert(['status' => 1]);
        DB::connection('legacy')->table('leads')->insert(['junk' => 0, 'status' => 1]);

        $admin = $this->createStaff(['admin' => true]);
        $this->actingAs($admin, 'staff')->get('/admin')
            ->assertOk()
            ->assertSee('Invoice status')
            ->assertSee('Visible Project')
            ->assertSee('Draft')
            ->assertSee('Financial totals are unavailable');

        $staff = $this->createStaff(['email' => 'other@example.test']);
        DB::connection('legacy')->table('staff_permissions')->insert([
            ['staff_id' => $staff->getKey(), 'feature' => 'invoices', 'capability' => 'view'],
            ['staff_id' => $staff->getKey(), 'feature' => 'customers', 'capability' => 'view'],
        ]);
        $this->actingAs($staff, 'staff')->get('/admin')
            ->assertOk()
            ->assertDontSee('Visible Project')
            ->assertDontSee('Invoice status')
            ->assertDontSee('Active customers');
    }

    public function test_admin_dashboard_uses_base_currency_and_applies_invoice_payments_and_credits(): void
    {
        $this->travelTo(Carbon::parse('2026-03-15 12:00:00', 'UTC'));

        Schema::connection('legacy')->create('options', function (Blueprint $table): void {
            $table->string('name')->primary();
            $table->text('value')->nullable();
        });
        Schema::connection('legacy')->create('currencies', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('symbol');
            $table->string('name');
            $table->string('decimal_separator')->nullable();
            $table->string('thousand_separator')->nullable();
            $table->string('placement')->nullable();
            $table->boolean('isdefault')->default(false);
        });
        Schema::connection('legacy')->create('invoices', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('clientid');
            $table->unsignedInteger('number');
            $table->date('date');
            $table->date('duedate')->nullable();
            $table->unsignedInteger('currency');
            $table->decimal('total', 12, 2);
            $table->unsignedInteger('status');
        });
        Schema::connection('legacy')->create('invoicepaymentrecords', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('invoiceid');
            $table->decimal('amount', 12, 2);
            $table->date('date');
            $table->string('paymentmode')->nullable();
        });
        Schema::connection('legacy')->create('payment_modes', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('name');
        });
        Schema::connection('legacy')->create('credits', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('invoice_id');
            $table->decimal('amount', 12, 2);
        });
        Schema::connection('legacy')->create('clients', function (Blueprint $table): void {
            $table->increments('userid');
            $table->string('company');
            $table->boolean('active')->default(true);
        });
        Schema::connection('legacy')->create('leads_status', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('name');
            $table->unsignedInteger('statusorder');
        });
        Schema::connection('legacy')->create('leads', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('status');
            $table->boolean('junk')->default(false);
            $table->boolean('lost')->default(false);
            $table->dateTime('date_converted')->nullable();
            $table->unsignedInteger('client_id')->default(0);
        });
        Schema::connection('legacy')->create('estimates', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('number');
            $table->string('formatted_number')->nullable();
            $table->date('date');
            $table->unsignedInteger('clientid');
            $table->unsignedInteger('status');
        });
        DB::connection('legacy')->table('options')->insert(['name' => 'default_timezone', 'value' => 'UTC']);
        DB::connection('legacy')->table('currencies')->insert([
            ['id' => 1, 'symbol' => 'RM', 'name' => 'Malaysian Ringgit', 'decimal_separator' => '.', 'thousand_separator' => ',', 'placement' => 'before', 'isdefault' => true],
            ['id' => 2, 'symbol' => '$', 'name' => 'US Dollar', 'decimal_separator' => '.', 'thousand_separator' => ',', 'placement' => 'before', 'isdefault' => false],
        ]);
        DB::connection('legacy')->table('clients')->insert([
            ['userid' => 11, 'company' => 'Acme Studio', 'active' => true],
        ]);
        DB::connection('legacy')->table('leads_status')->insert([
            ['id' => 1, 'name' => 'New', 'statusorder' => 1],
            ['id' => 2, 'name' => 'Qualified', 'statusorder' => 2],
        ]);
        DB::connection('legacy')->table('leads')->insert([
            ['status' => 1, 'junk' => false, 'lost' => false, 'date_converted' => null, 'client_id' => 0],
            ['status' => 2, 'junk' => false, 'lost' => false, 'date_converted' => '2026-03-10 12:00:00', 'client_id' => 11],
            ['status' => 2, 'junk' => false, 'lost' => true, 'date_converted' => null, 'client_id' => 0],
        ]);
        DB::connection('legacy')->table('estimates')->insert([
            ['number' => 701, 'formatted_number' => 'EST-0701', 'date' => '2026-03-14', 'clientid' => 11, 'status' => 2],
            ['number' => 702, 'formatted_number' => 'EST-0702', 'date' => '2026-03-13', 'clientid' => 11, 'status' => 4],
            ['number' => 703, 'formatted_number' => 'EST-0703', 'date' => '2025-12-01', 'clientid' => 11, 'status' => 5],
        ]);
        DB::connection('legacy')->table('payment_modes')->insert([
            ['id' => 1, 'name' => 'Bank transfer'],
            ['id' => 2, 'name' => 'Card'],
        ]);
        DB::connection('legacy')->table('activity_log')->insert([
            ['description' => 'Invoice payment recorded', 'date' => '2026-03-14 09:00:00'],
        ]);
        DB::connection('legacy')->table('invoices')->insert([
            ['id' => 1, 'clientid' => 11, 'number' => 501, 'date' => '2026-03-03', 'duedate' => '2026-03-10', 'currency' => 1, 'total' => 100, 'status' => 3],
            ['id' => 2, 'clientid' => 11, 'number' => 502, 'date' => '2026-02-03', 'duedate' => '2026-03-01', 'currency' => 1, 'total' => 200, 'status' => 1],
            ['id' => 3, 'clientid' => 11, 'number' => 503, 'date' => '2026-03-05', 'duedate' => '2026-03-20', 'currency' => 2, 'total' => 900, 'status' => 1],
            ['id' => 4, 'clientid' => 11, 'number' => 504, 'date' => '2026-03-06', 'duedate' => '2026-03-20', 'currency' => 1, 'total' => 1000, 'status' => 6],
            ['id' => 5, 'clientid' => 11, 'number' => 505, 'date' => '2026-03-07', 'duedate' => '2026-03-20', 'currency' => 1, 'total' => 500, 'status' => 5],
            ['id' => 6, 'clientid' => 11, 'number' => 506, 'date' => '2025-11-01', 'duedate' => '2025-11-01', 'currency' => 1, 'total' => 50, 'status' => 4],
        ]);
        DB::connection('legacy')->table('invoicepaymentrecords')->insert([
            ['invoiceid' => 1, 'amount' => 30, 'date' => '2026-03-04', 'paymentmode' => '1'],
            ['invoiceid' => 2, 'amount' => 100, 'date' => '2026-02-10', 'paymentmode' => '2'],
        ]);
        DB::connection('legacy')->table('credits')->insert([
            ['invoice_id' => 1, 'amount' => 20],
            ['invoice_id' => 2, 'amount' => 25],
        ]);

        $this->actingAs($this->createStaff(['admin' => true]), 'staff')->get('/admin')
            ->assertOk()
            ->assertSee('RM100.00')
            ->assertSee('RM30.00')
            ->assertSee('RM175.00')
            ->assertSee('RM125.00')
            ->assertSee('Invoice #506')
            ->assertSee('Acme Studio')
            ->assertSee('Estimate status')
            ->assertSee('EST-0701')
            ->assertSee('EST-0702')
            ->assertSee('Sent')
            ->assertDontSee('Contract status')
            ->assertDontSee('Spring renewal')
            ->assertSee('Lead pipeline')
            ->assertSee('New')
            ->assertSee('Bank transfer')
            ->assertSee('Card')
            ->assertSee('Invoice payment recorded')
            ->assertDontSee('RM1,000.00')
            ->assertDontSee('$900.00');
    }

    public function test_dashboard_displays_only_visible_unnotified_goal_progress(): void
    {
        Schema::connection('legacy')->create('options', function (Blueprint $table): void {
            $table->string('name')->primary();
            $table->text('value')->nullable();
        });
        Schema::connection('legacy')->create('goals', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('goal_type');
            $table->unsignedInteger('staff_id')->default(0);
            $table->unsignedInteger('contract_type')->default(0);
            $table->date('start_date');
            $table->date('end_date');
            $table->unsignedInteger('achievement');
            $table->boolean('notified')->default(false);
            $table->boolean('notify_when_achieve')->default(false);
            $table->boolean('notify_when_fail')->default(false);
            $table->string('subject');
        });
        Schema::connection('legacy')->create('invoicepaymentrecords', function (Blueprint $table): void {
            $table->increments('id');
            $table->date('date');
            $table->decimal('amount', 12, 2);
            $table->unsignedInteger('invoiceid');
        });
        Schema::connection('legacy')->create('leads', function (Blueprint $table): void {
            $table->increments('id');
            $table->date('date_converted');
            $table->unsignedInteger('status');
            $table->unsignedInteger('assigned')->default(0);
            $table->unsignedInteger('addedfrom')->default(0);
        });
        Schema::connection('legacy')->create('clients', function (Blueprint $table): void {
            $table->increments('userid');
            $table->unsignedInteger('leadid')->nullable();
            $table->date('datecreated');
            $table->unsignedInteger('addedfrom')->default(0);
        });

        DB::connection('legacy')->table('options')->insert(['name' => 'default_timezone', 'value' => 'UTC']);
        DB::connection('legacy')->table('invoicepaymentrecords')->insert([
            'date' => '2026-03-10',
            'amount' => 50,
            'invoiceid' => 1,
        ]);
        $leadId = DB::connection('legacy')->table('leads')->insertGetId([
            'date_converted' => '2026-03-11',
            'status' => 1,
        ]);
        DB::connection('legacy')->table('clients')->insert([
            ['leadid' => $leadId, 'datecreated' => '2026-03-11'],
            ['leadid' => null, 'datecreated' => '2026-03-12'],
        ]);

        DB::connection('legacy')->table('goals')->insert([
            ['goal_type' => 1, 'start_date' => '2026-03-01', 'end_date' => '2026-03-31', 'achievement' => 100, 'notified' => false, 'subject' => 'Invoice <goal>'],
            ['goal_type' => 2, 'start_date' => '2026-03-01', 'end_date' => '2026-03-31', 'achievement' => 2, 'notified' => false, 'subject' => 'Lead goal'],
            ['goal_type' => 4, 'start_date' => '2026-03-01', 'end_date' => '2026-03-31', 'achievement' => 4, 'notified' => false, 'subject' => 'Customer goal'],
            ['goal_type' => 5, 'start_date' => '2026-03-01', 'end_date' => '2026-03-31', 'achievement' => 2, 'notified' => false, 'subject' => 'Contract goal'],
            ['goal_type' => 6, 'start_date' => '2026-03-01', 'end_date' => '2026-03-31', 'achievement' => 2, 'notified' => false, 'subject' => 'Estimate goal'],
            ['goal_type' => 99, 'start_date' => '2026-03-01', 'end_date' => '2026-03-31', 'achievement' => 2, 'notified' => false, 'subject' => 'Unsupported goal'],
            ['goal_type' => 4, 'start_date' => '2026-03-01', 'end_date' => '2026-03-31', 'achievement' => 2, 'notified' => true, 'subject' => 'Notified goal'],
        ]);

        $staff = $this->createStaff();
        DB::connection('legacy')->table('staff_permissions')->insert([
            ['staff_id' => $staff->getKey(), 'feature' => 'invoices', 'capability' => 'view'],
            ['staff_id' => $staff->getKey(), 'feature' => 'customers', 'capability' => 'view'],
        ]);

        $this->actingAs($staff, 'staff')->get('/admin')
            ->assertOk()
            ->assertSee('Goals')
            ->assertSee('Total income')
            ->assertSee('Converted leads')
            ->assertSee('New customers including lead conversions')
            ->assertSee('Invoice &lt;goal&gt;', false)
            ->assertSee('50.00%', false)
            ->assertDontSee('Contract goal')
            ->assertDontSee('Estimate goal')
            ->assertDontSee('Unsupported goal')
            ->assertDontSee('Notified goal')
            ->assertDontSee(route('staff.goals.index'), false);
    }

    public function test_malformed_legacy_hash_is_rejected_without_an_internal_server_error(): void
    {
        $this->createStaff(['password' => 'not-a-supported-password-hash']);

        $this->from('/admin/authentication')->post('/admin/authentication', [
            'email' => 'staff@example.test',
            'password' => 'correct-password',
        ])->assertRedirect('/admin/authentication')
            ->assertSessionHasErrors(['email' => 'Invalid email address or password.']);

        $this->assertGuest('staff');
    }

    public function test_invalid_credentials_return_one_generic_error_and_do_not_authenticate(): void
    {
        $this->createContact();

        $this->from('/authentication/login')
            ->post('/authentication/login', [
                'email' => 'client@example.test',
                'password' => 'wrong-password',
            ])
            ->assertRedirect('/authentication/login')
            ->assertSessionHasErrors(['email' => 'Invalid email address or password.']);

        $this->assertGuest('client');
    }

    public function test_inactive_accounts_are_rejected_with_the_legacy_distinction(): void
    {
        $this->createContact(['active' => false]);

        $this->from('/authentication/login')
            ->post('/authentication/login', [
                'email' => 'client@example.test',
                'password' => 'correct-password',
            ])
            ->assertRedirect('/authentication/login')
            ->assertSessionHasErrors(['email' => 'This account is inactive.']);

        $this->assertGuest('client');
    }

    public function test_staff_email_two_factor_challenge_completes_in_laravel(): void
    {
        Notification::fake();
        $staff = $this->createStaff(['two_factor_auth_enabled' => 1]);

        $this->post('/admin/authentication', [
            'email' => 'staff@example.test',
            'password' => 'correct-password',
        ])->assertRedirect(route('staff.two-factor.create', ['type' => 'email']))
            ->assertSessionHas('_two_factor_auth_established', true)
            ->assertSessionHas('tfa_staffid', $staff->getKey());

        $staff->refresh();
        $this->assertNotNull($staff->two_factor_auth_code_requested);
        Notification::assertSentTo($staff, StaffTwoFactorCodeNotification::class);

        $this->post('/admin/authentication/two_factor/email', ['code' => 'incorrect'])
            ->assertRedirect()
            ->assertSessionHasErrors('code');

        $this->post('/admin/authentication/two_factor/email', [
            'code' => $staff->two_factor_auth_code,
        ])->assertRedirect(route('staff.dashboard'));

        $this->assertAuthenticatedAs($staff, 'staff');
        $this->assertNull($staff->fresh()->two_factor_auth_code);
    }

    public function test_staff_authenticator_app_challenge_accepts_the_legacy_encrypted_secret(): void
    {
        $secret = (new Google2FA)->generateSecretKey();
        $staff = $this->createStaff([
            'two_factor_auth_enabled' => 2,
            'google_auth_secret' => app(CodeIgniterEncrypter::class)->encrypt($secret),
        ]);

        $this->post('/admin/authentication', [
            'email' => 'staff@example.test',
            'password' => 'correct-password',
        ])->assertRedirect(route('staff.two-factor.create', ['type' => 'app']));

        $this->post('/admin/authentication/two_factor/app', [
            'code' => (new Google2FA)->getCurrentOtp($secret),
        ])->assertRedirect(route('staff.dashboard'));

        $this->assertAuthenticatedAs($staff, 'staff');
    }

    public function test_protected_areas_redirect_to_the_correct_identity_login(): void
    {
        $this->get('/client-area')->assertRedirect(route('client.login'));
        $this->get('/admin')->assertRedirect(route('staff.login'));
    }

    public function test_authenticated_names_are_escaped_in_portal_views(): void
    {
        $contact = $this->createContact([
            'firstname' => '<script>alert("xss")</script>',
        ]);

        $this->actingAs($contact, 'client')
            ->get('/client-area')
            ->assertOk()
            ->assertSee('&lt;script&gt;', escape: false)
            ->assertDontSee('<script>alert("xss")</script>', escape: false);
    }

    public function test_logout_invalidates_the_client_guard_session(): void
    {
        $contact = $this->createContact();

        $this->actingAs($contact, 'client')
            ->withSession([
                'client_logged_in' => true,
                'client_user_id' => 41,
                'contact_user_id' => $contact->getKey(),
            ])
            ->post('/logout')
            ->assertRedirect(route('client.login'))
            ->assertSessionMissing('client_logged_in');

        $this->assertGuest('client');
    }

    public function test_login_validation_rejects_missing_credentials(): void
    {
        $this->from('/authentication/login')
            ->post('/authentication/login')
            ->assertRedirect('/authentication/login')
            ->assertSessionHasErrors(['email', 'password']);
    }

    public function test_login_is_rate_limited_after_five_attempts(): void
    {
        foreach (range(1, 5) as $attempt) {
            $this->post('/authentication/login', [
                'email' => 'limited@example.test',
                'password' => 'wrong-password',
            ])->assertRedirect();
        }

        $this->post('/authentication/login', [
            'email' => 'limited@example.test',
            'password' => 'wrong-password',
        ])->assertTooManyRequests();
    }

    public function test_staff_capability_middleware_matches_legacy_feature_permissions(): void
    {
        Route::middleware(['web', 'auth:staff', 'staff.can:view,invoices'])
            ->get('/authorization-probe', fn (): string => 'allowed');

        $staff = $this->createStaff();

        $this->actingAs($staff, 'staff')
            ->get('/authorization-probe')
            ->assertForbidden();

        DB::connection('legacy')->table('staff_permissions')->insert([
            'staff_id' => $staff->getKey(),
            'feature' => 'invoices',
            'capability' => 'view',
        ]);

        $this->get('/authorization-probe')
            ->assertOk()
            ->assertSee('allowed');
    }

    public function test_admin_staff_bypass_capability_checks_like_the_legacy_application(): void
    {
        Route::middleware(['web', 'auth:staff', 'staff.can:delete,customers'])
            ->get('/admin-authorization-probe', fn (): string => 'allowed');

        $staff = $this->createStaff(['admin' => true]);

        $this->actingAs($staff, 'staff')
            ->get('/admin-authorization-probe')
            ->assertOk();
    }

    public function test_capability_can_be_checked_without_a_feature_for_legacy_parity(): void
    {
        $staff = $this->createStaff();

        DB::connection('legacy')->table('staff_permissions')->insert([
            'staff_id' => $staff->getKey(),
            'feature' => 'custom-module',
            'capability' => 'custom_unique_capability',
        ]);

        $this->assertTrue($staff->canPerform('custom_unique_capability'));
        $this->assertFalse($staff->canPerform('custom_unique_capability', 'other-module'));
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function createContact(array $attributes = []): Contact
    {
        $id = DB::connection('legacy')->table('contacts')->insertGetId(array_merge([
            'userid' => 41,
            'firstname' => 'Client',
            'lastname' => 'Example',
            'email' => 'client@example.test',
            'password' => Hash::make('correct-password'),
            'active' => true,
        ], $attributes));

        return Contact::query()->findOrFail($id);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function createStaff(array $attributes = []): Staff
    {
        $id = DB::connection('legacy')->table('staff')->insertGetId(array_merge([
            'firstname' => 'Staff',
            'lastname' => 'Example',
            'email' => 'staff@example.test',
            'password' => Hash::make('correct-password'),
            'active' => true,
            'admin' => false,
            'two_factor_auth_enabled' => false,
        ], $attributes));

        return Staff::query()->findOrFail($id);
    }
}
