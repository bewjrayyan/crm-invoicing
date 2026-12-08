<?php

namespace Tests\Feature;

use App\Contracts\DepartmentMailbox;
use App\Infrastructure\Legacy\CodeIgniterEncrypter;
use App\Models\Department;
use App\Models\Staff;
use App\ValueObjects\MailboxCredentials;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class DepartmentManagementTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.connections.legacy' => [
                'driver' => 'sqlite',
                'database' => ':memory:',
                'prefix' => 'tbl',
                'foreign_key_constraints' => true,
            ],
            'legacy.enabled' => true,
            'legacy.database.connection' => 'legacy',
            'legacy.database.read_only' => false,
            'legacy.database.writes_enabled' => true,
            'legacy.encryption_key' => '12345678901234567890123456789012',
        ]);
        DB::purge('legacy');

        Schema::connection('legacy')->create('staff', function (Blueprint $table): void {
            $table->increments('staffid');
            $table->string('firstname');
            $table->string('lastname');
            $table->string('email', 100);
            $table->string('password');
            $table->boolean('active')->default(true);
            $table->boolean('admin')->default(false);
            $table->boolean('two_factor_auth_enabled')->default(false);
        });
        Schema::connection('legacy')->create('departments', function (Blueprint $table): void {
            $table->increments('departmentid');
            $table->string('name', 100);
            $table->string('imap_username', 191)->nullable();
            $table->string('email', 100)->nullable();
            $table->boolean('email_from_header')->default(false);
            $table->string('host', 150)->nullable();
            $table->text('password')->nullable();
            $table->string('encryption', 3)->nullable();
            $table->string('folder', 191)->default('INBOX');
            $table->integer('delete_after_import')->default(0);
            $table->text('calendar_id')->nullable();
            $table->boolean('hidefromclient')->default(false);
            $table->integer('manager_id')->default(0);
            $table->integer('parent_id')->default(0);
        });
        Schema::connection('legacy')->create('tickets', function (Blueprint $table): void {
            $table->increments('ticketid');
            $table->unsignedInteger('department');
        });
        Schema::connection('legacy')->create('staff_departments', function (Blueprint $table): void {
            $table->increments('staffdepartmentid');
            $table->unsignedInteger('staffid');
            $table->unsignedInteger('departmentid');
        });
        Schema::connection('legacy')->create('activity_log', function (Blueprint $table): void {
            $table->increments('id');
            $table->text('description');
            $table->dateTime('date');
            $table->string('staffid', 100)->nullable();
        });
    }

    public function test_guests_are_redirected_and_non_administrators_are_forbidden(): void
    {
        $this->get('/admin/departments')->assertRedirect(route('staff.login'));

        $this->actingAs($this->createStaff(admin: false), 'staff')
            ->get('/admin/departments')
            ->assertForbidden();
    }

    public function test_department_page_escapes_data_and_never_exposes_encrypted_password(): void
    {
        $staff = $this->createStaff();
        $department = $this->createDepartment([
            'name' => '<script>alert(1)</script>',
            'password' => 'encrypted-secret-value',
        ]);

        $this->actingAs($staff, 'staff')->get('/admin/departments')
            ->assertOk()
            ->assertSee('&lt;script&gt;', escape: false)
            ->assertDontSee('<script>alert(1)</script>', escape: false)
            ->assertDontSee($department->getRawOriginal('password'));
    }

    public function test_administrator_can_create_department_with_ci_compatible_encryption_and_activity_log(): void
    {
        $staff = $this->createStaff();

        $this->actingAs($staff, 'staff')
            ->post('/admin/departments/department', $this->validPayload())
            ->assertRedirect(route('staff.departments.index'))
            ->assertSessionHas('status', 'Department added successfully.');

        $department = Department::query()->firstOrFail();
        $this->assertNotSame('mail-secret', $department->getRawOriginal('password'));
        $this->assertSame('mail-secret', app(CodeIgniterEncrypter::class)->decrypt($department->getRawOriginal('password')));
        $this->assertDatabaseHas('departments', [
            'name' => 'Support',
            'folder' => 'INBOX',
            'hidefromclient' => true,
            'delete_after_import' => true,
        ], 'legacy');
        $this->assertDatabaseHas('activity_log', [
            'description' => 'New Department Added [Support, ID: 1]',
            'staffid' => (string) $staff->getKey(),
        ], 'legacy');
    }

    public function test_encrypter_reads_a_known_codeigniter_payload_and_rejects_tampering(): void
    {
        $encrypter = app(CodeIgniterEncrypter::class);
        $payload = 'ce226a1a95e6d8536dacb64f266fdd663d555654fd1dbfdb403f3ebd7a3f24bf9e39e5fdcd30ea13b8ee2a90b61dfbf874a9e48905b57002b2982422e140ebccAAECAwQFBgcICQoLDA0OD/Dog6+13T9VPJL/e3xOJVg=';

        $this->assertSame('mail-secret', $encrypter->decrypt($payload));

        $this->expectException(\RuntimeException::class);
        $encrypter->decrypt('0'.substr($payload, 1));
    }

    public function test_blank_password_on_update_preserves_existing_ciphertext(): void
    {
        $staff = $this->createStaff();
        $encrypted = app(CodeIgniterEncrypter::class)->encrypt('keep-me');
        $department = $this->createDepartment(['password' => $encrypted]);

        $this->actingAs($staff, 'staff')->post('/admin/departments/department', array_replace(
            $this->validPayload(),
            ['id' => $department->getKey(), 'name' => 'Customer Care', 'password' => ''],
        ))->assertSessionHas('status', 'Department updated successfully.');

        $this->assertSame($encrypted, $department->fresh()->getRawOriginal('password'));
        $this->assertDatabaseHas('activity_log', [
            'description' => 'Department Updated [Name: Customer Care, ID: 1]',
        ], 'legacy');
    }

    public function test_duplicate_email_is_rejected_and_email_exists_endpoint_keeps_legacy_boolean_contract(): void
    {
        $staff = $this->createStaff();
        $department = $this->createDepartment();

        $this->actingAs($staff, 'staff')
            ->from('/admin/departments')
            ->post('/admin/departments/department', array_replace($this->validPayload(), ['name' => 'Sales']))
            ->assertSessionHasErrors('email');

        $this->postJson('/admin/departments/email_exists', ['email' => 'support@example.com'])
            ->assertOk()
            ->assertContent('false');
        $this->postJson('/admin/departments/email_exists', [
            'departmentid' => $department->getKey(),
            'email' => 'support@example.com',
        ])->assertContent('true');
    }

    public function test_referenced_department_cannot_be_deleted_but_unused_department_can(): void
    {
        $staff = $this->createStaff();
        $referenced = $this->createDepartment();
        $unused = $this->createDepartment(['name' => 'Sales', 'email' => 'sales@example.com']);
        DB::connection('legacy')->table('tickets')->insert(['department' => $referenced->getKey()]);

        $this->actingAs($staff, 'staff')->delete(route('staff.departments.destroy', $referenced))
            ->assertSessionHasErrors('department');
        $this->delete(route('staff.departments.destroy', $unused))
            ->assertSessionHas('status', 'Department deleted.');

        $this->assertDatabaseHas('departments', ['departmentid' => $referenced->getKey()], 'legacy');
        $this->assertDatabaseMissing('departments', ['departmentid' => $unused->getKey()], 'legacy');
        $this->assertDatabaseHas('activity_log', [
            'description' => 'Department Deleted [ID: '.$unused->getKey().']',
        ], 'legacy');
    }

    public function test_mailbox_endpoints_use_the_adapter_and_saved_password_without_returning_it(): void
    {
        $staff = $this->createStaff();
        $department = $this->createDepartment([
            'password' => app(CodeIgniterEncrypter::class)->encrypt('saved-secret'),
        ]);
        $fake = new class implements DepartmentMailbox
        {
            public ?MailboxCredentials $credentials = null;

            public function folders(MailboxCredentials $credentials): array
            {
                $this->credentials = $credentials;

                return ['INBOX', 'Support'];
            }

            public function assertConnection(MailboxCredentials $credentials, string $folder): void
            {
                $this->credentials = $credentials;
            }
        };
        $this->app->instance(DepartmentMailbox::class, $fake);

        $response = $this->actingAs($staff, 'staff')->postJson('/admin/departments/folders', [
            'departmentid' => $department->getKey(),
            'email' => 'support@example.com',
            'host' => 'imap.example.com',
            'encryption' => 'ssl',
        ]);

        $response->assertOk()->assertExactJson(['INBOX', 'Support'])->assertDontSee('saved-secret');
        $this->assertSame('saved-secret', $fake->credentials?->password);
        $this->assertSame('support@example.com', $fake->credentials?->username);
    }

    /** @return array<string, mixed> */
    private function validPayload(): array
    {
        return [
            'name' => 'Support',
            'calendar_id' => 'calendar@example.com',
            'hidefromclient' => '1',
            'email' => 'support@example.com',
            'imap_username' => '',
            'host' => 'imap.example.com',
            'password' => 'mail-secret',
            'encryption' => 'ssl',
            'folder' => 'INBOX',
            'delete_after_import' => '1',
        ];
    }

    /** @param array<string, mixed> $attributes */
    private function createDepartment(array $attributes = []): Department
    {
        $department = new Department;
        $department->forceFill(array_replace([
            'name' => 'Support',
            'email' => 'support@example.com',
            'folder' => 'INBOX',
            'password' => null,
            'encryption' => '',
            'hidefromclient' => false,
            'delete_after_import' => false,
        ], $attributes));
        $department->save();

        return $department;
    }

    private function createStaff(bool $admin = true): Staff
    {
        $staff = new Staff;
        $staff->forceFill([
            'firstname' => 'Admin',
            'lastname' => 'User',
            'email' => uniqid('admin-', true).'@example.com',
            'password' => Hash::make('password'),
            'active' => true,
            'admin' => $admin,
            'two_factor_auth_enabled' => false,
        ]);
        $staff->save();

        return $staff;
    }
}
