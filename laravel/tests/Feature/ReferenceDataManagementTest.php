<?php

namespace Tests\Feature;

use App\Models\ContractType;
use App\Models\Currency;
use App\Models\Staff;
use App\Models\Tax;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ReferenceDataManagementTest extends TestCase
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

        Schema::connection('legacy')->create('currencies', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('symbol', 10);
            $table->string('name', 100);
            $table->string('decimal_separator', 5)->nullable();
            $table->string('thousand_separator', 5)->nullable();
            $table->string('placement', 10)->nullable();
            $table->boolean('isdefault')->default(false);
        });

        Schema::connection('legacy')->create('taxes', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('name', 100);
            $table->decimal('taxrate', 11, 2);
        });

        Schema::connection('legacy')->create('activity_log', function (Blueprint $table): void {
            $table->increments('id');
            $table->text('description');
            $table->dateTime('date');
            $table->string('staffid', 100)->nullable();
        });

        Schema::connection('legacy')->create('items', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('tax')->nullable();
            $table->unsignedInteger('tax2')->nullable();
        });

        Schema::connection('legacy')->create('expenses', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('currency')->nullable();
            $table->unsignedInteger('tax')->nullable();
            $table->unsignedInteger('tax2')->nullable();
        });

        Schema::connection('legacy')->create('subscriptions', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('currency')->nullable();
            $table->unsignedInteger('tax_id')->nullable();
            $table->unsignedInteger('tax_id_2')->nullable();
        });

        Schema::connection('legacy')->create('options', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('name', 150)->index();
            $table->text('value');
            $table->boolean('autoload')->default(true);
        });

        Schema::connection('legacy')->create('contracts_types', function (Blueprint $table): void {
            $table->increments('id');
            $table->text('name');
        });

        Schema::connection('legacy')->create('contracts', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('contract_type')->nullable();
        });
    }

    public function test_guests_are_redirected_and_non_administrators_are_forbidden(): void
    {
        $this->get('/admin/currencies')->assertRedirect(route('staff.login'));

        $staff = $this->createStaff(admin: false);

        $this->actingAs($staff, 'staff')
            ->get('/admin/currencies')
            ->assertForbidden();
    }

    public function test_reference_pages_render_escaped_legacy_data_for_administrators(): void
    {
        $staff = $this->createStaff();
        $this->createCurrency(['name' => '<USD']);
        $this->createTax(['name' => '<script>alert("xss")</script>']);

        $this->actingAs($staff, 'staff')
            ->get('/admin/currencies')
            ->assertSee('&lt;USD', escape: false)
            ->assertDontSee('<USD', escape: false);

        $this->get('/admin/taxes')
            ->assertSee('&lt;script&gt;', escape: false)
            ->assertDontSee('<script>alert("xss")</script>', escape: false);
    }

    public function test_write_routes_are_unavailable_until_the_domain_cutover_is_enabled(): void
    {
        config(['legacy.database.writes_enabled' => false]);
        $staff = $this->createStaff();

        $this->actingAs($staff, 'staff')
            ->post('/admin/currencies/manage', $this->validCurrencyPayload())
            ->assertServiceUnavailable();

        $this->assertDatabaseMissing('currencies', ['name' => 'USD'], 'legacy');
    }

    public function test_administrator_can_create_an_uppercase_currency_with_activity_log(): void
    {
        $staff = $this->createStaff();

        $this->actingAs($staff, 'staff')
            ->post('/admin/currencies/manage', $this->validCurrencyPayload() + ['isdefault' => true])
            ->assertRedirect(route('staff.currencies.index'))
            ->assertSessionHas('status', 'Currency added successfully.');

        $this->assertDatabaseHas('currencies', [
            'name' => 'USD',
            'symbol' => '$',
            'isdefault' => false,
        ], 'legacy');
        $this->assertDatabaseHas('activity_log', [
            'description' => 'New Currency Added [ID: USD]',
            'staffid' => (string) $staff->getKey(),
        ], 'legacy');
    }

    public function test_currency_validation_rejects_an_invalid_iso_code_and_separator(): void
    {
        $staff = $this->createStaff();

        $this->actingAs($staff, 'staff')
            ->from('/admin/currencies')
            ->post('/admin/currencies/manage', array_replace($this->validCurrencyPayload(), [
                'name' => 'USDD',
                'decimal_separator' => ';',
            ]))
            ->assertRedirect('/admin/currencies')
            ->assertSessionHasErrors(['name', 'decimal_separator']);
    }

    public function test_currency_cannot_be_deleted_when_default_or_referenced(): void
    {
        $staff = $this->createStaff();
        $default = $this->createCurrency(['isdefault' => true]);
        $referenced = $this->createCurrency(['name' => 'EUR', 'symbol' => '€']);
        DB::connection('legacy')->table('expenses')->insert(['currency' => $referenced->getKey()]);

        $this->actingAs($staff, 'staff')
            ->delete(route('staff.currencies.destroy', $default))
            ->assertSessionHasErrors('currency');

        $this->delete(route('staff.currencies.destroy', $referenced))
            ->assertSessionHasErrors('currency');

        $this->assertDatabaseHas('currencies', ['id' => $default->getKey()], 'legacy');
        $this->assertDatabaseHas('currencies', ['id' => $referenced->getKey()], 'legacy');
    }

    public function test_unused_non_default_currency_can_be_deleted(): void
    {
        $staff = $this->createStaff();
        $currency = $this->createCurrency();

        $this->actingAs($staff, 'staff')
            ->delete(route('staff.currencies.destroy', $currency))
            ->assertRedirect(route('staff.currencies.index'))
            ->assertSessionHas('status', 'Currency deleted.');

        $this->assertDatabaseMissing('currencies', ['id' => $currency->getKey()], 'legacy');
        $this->assertDatabaseHas('activity_log', [
            'description' => 'Currency Deleted ['.$currency->getKey().']',
        ], 'legacy');
    }

    public function test_base_currency_change_is_blocked_after_transactions_exist(): void
    {
        $staff = $this->createStaff();
        $base = $this->createCurrency(['isdefault' => true]);
        $target = $this->createCurrency(['name' => 'EUR', 'symbol' => '€']);
        DB::connection('legacy')->table('expenses')->insert(['currency' => $base->getKey()]);

        $this->actingAs($staff, 'staff')
            ->post(route('staff.currencies.make-base', $target))
            ->assertSessionHasErrors('currency');

        $this->assertDatabaseHas('currencies', ['id' => $base->getKey(), 'isdefault' => true], 'legacy');
        $this->assertDatabaseHas('currencies', ['id' => $target->getKey(), 'isdefault' => false], 'legacy');
    }

    public function test_base_currency_can_change_before_transactions_exist(): void
    {
        $staff = $this->createStaff();
        $base = $this->createCurrency(['isdefault' => true]);
        $target = $this->createCurrency(['name' => 'EUR', 'symbol' => '€']);

        $this->actingAs($staff, 'staff')
            ->post(route('staff.currencies.make-base', $target))
            ->assertSessionHas('status', 'Base currency updated.');

        $this->assertDatabaseHas('currencies', ['id' => $base->getKey(), 'isdefault' => false], 'legacy');
        $this->assertDatabaseHas('currencies', ['id' => $target->getKey(), 'isdefault' => true], 'legacy');
    }

    public function test_administrator_can_create_tax_and_duplicate_or_pipe_names_are_rejected(): void
    {
        $staff = $this->createStaff();

        $this->actingAs($staff, 'staff')
            ->post('/admin/taxes/manage', ['name' => 'SST', 'taxrate' => '6.00'])
            ->assertSessionHas('status', 'Tax added successfully.');

        $this->assertDatabaseHas('taxes', ['name' => 'SST', 'taxrate' => 6], 'legacy');
        $this->assertDatabaseHas('activity_log', ['description' => 'New Tax Added [ID: 1, SST]'], 'legacy');

        $this->from('/admin/taxes')
            ->post('/admin/taxes/manage', ['name' => 'SST', 'taxrate' => '8'])
            ->assertSessionHasErrors('name');

        $this->from('/admin/taxes')
            ->post('/admin/taxes/manage', ['name' => 'Service|Tax', 'taxrate' => '8'])
            ->assertSessionHasErrors('name');
    }

    public function test_tax_used_by_expenses_cannot_be_edited(): void
    {
        $staff = $this->createStaff();
        $tax = $this->createTax();
        DB::connection('legacy')->table('expenses')->insert(['tax' => $tax->getKey()]);

        $this->actingAs($staff, 'staff')
            ->post('/admin/taxes/manage', [
                'taxid' => $tax->getKey(),
                'name' => 'SST Updated',
                'taxrate' => '8.00',
            ])
            ->assertSessionHasErrors('tax');

        $this->assertDatabaseHas('taxes', ['id' => $tax->getKey(), 'name' => 'SST'], 'legacy');
    }

    public function test_tax_update_preserves_serialized_default_tax_setting(): void
    {
        $staff = $this->createStaff();
        $tax = $this->createTax();
        DB::connection('legacy')->table('options')->insert([
            'name' => 'default_tax',
            'value' => serialize(['SST|6.00']),
            'autoload' => true,
        ]);

        $this->actingAs($staff, 'staff')
            ->post('/admin/taxes/manage', [
                'taxid' => $tax->getKey(),
                'name' => 'SST',
                'taxrate' => '8.00',
            ])
            ->assertSessionHas('status', 'Tax updated successfully.');

        $value = DB::connection('legacy')->table('options')->where('name', 'default_tax')->value('value');
        $this->assertSame(['SST|8.00'], unserialize($value, ['allowed_classes' => false]));
    }

    public function test_tax_delete_preserves_referenced_rows_and_deletes_unused_rows(): void
    {
        $staff = $this->createStaff();
        $referenced = $this->createTax();
        $unused = $this->createTax(['name' => 'VAT', 'taxrate' => '10.00']);
        DB::connection('legacy')->table('subscriptions')->insert(['tax_id' => $referenced->getKey()]);

        $this->actingAs($staff, 'staff')
            ->delete(route('staff.taxes.destroy', $referenced))
            ->assertSessionHasErrors('tax');

        $this->delete(route('staff.taxes.destroy', $unused))
            ->assertSessionHas('status', 'Tax deleted.');

        $this->assertDatabaseHas('taxes', ['id' => $referenced->getKey()], 'legacy');
        $this->assertDatabaseMissing('taxes', ['id' => $unused->getKey()], 'legacy');
    }

    public function test_contract_type_index_shows_escaped_names_and_linked_contract_counts(): void
    {
        $staff = $this->createStaff();
        $contractType = $this->createContractType(['name' => '<script>Support</script>']);
        DB::connection('legacy')->table('contracts')->insert(['contract_type' => $contractType->getKey()]);

        $this->actingAs($staff, 'staff')
            ->get('/admin/contracts/types')
            ->assertSee('&lt;script&gt;Support&lt;/script&gt;', escape: false)
            ->assertDontSee('<script>Support</script>', escape: false)
            ->assertSee('1 linked contracts');
    }

    public function test_administrator_can_create_and_update_a_contract_type_with_activity_logs(): void
    {
        $staff = $this->createStaff();

        $this->actingAs($staff, 'staff')
            ->post('/admin/contracts/type', ['name' => 'Maintenance'])
            ->assertSessionHas('status', 'Contract type added successfully.');

        $contractType = ContractType::query()->where('name', 'Maintenance')->firstOrFail();

        $this->post('/admin/contracts/type', [
            'id' => $contractType->getKey(),
            'name' => 'Managed services',
        ])->assertSessionHas('status', 'Contract type updated successfully.');

        $this->assertDatabaseHas('contracts_types', [
            'id' => $contractType->getKey(),
            'name' => 'Managed services',
        ], 'legacy');
        $this->assertDatabaseHas('activity_log', [
            'description' => 'New Contract Type Added [Maintenance]',
        ], 'legacy');
        $this->assertDatabaseHas('activity_log', [
            'description' => 'Contract Type Updated [Managed services, ID:'.$contractType->getKey().']',
        ], 'legacy');
    }

    public function test_contract_type_name_is_required(): void
    {
        $staff = $this->createStaff();

        $this->actingAs($staff, 'staff')
            ->from('/admin/contracts/types')
            ->post('/admin/contracts/type', ['name' => ''])
            ->assertRedirect('/admin/contracts/types')
            ->assertSessionHasErrors('name');
    }

    public function test_contract_type_delete_preserves_referenced_rows_and_deletes_unused_rows(): void
    {
        $staff = $this->createStaff();
        $referenced = $this->createContractType();
        $unused = $this->createContractType(['name' => 'Unused']);
        DB::connection('legacy')->table('contracts')->insert(['contract_type' => $referenced->getKey()]);

        $this->actingAs($staff, 'staff')
            ->delete(route('staff.contract-types.destroy', $referenced))
            ->assertSessionHasErrors('contract_type');

        $this->delete(route('staff.contract-types.destroy', $unused))
            ->assertSessionHas('status', 'Contract type deleted.');

        $this->assertDatabaseHas('contracts_types', ['id' => $referenced->getKey()], 'legacy');
        $this->assertDatabaseMissing('contracts_types', ['id' => $unused->getKey()], 'legacy');
        $this->assertDatabaseHas('activity_log', [
            'description' => 'Contract Deleted ['.$unused->getKey().']',
        ], 'legacy');
    }

    private function createStaff(bool $admin = true): Staff
    {
        $id = DB::connection('legacy')->table('staff')->insertGetId([
            'firstname' => 'Admin',
            'lastname' => 'User',
            'email' => 'admin@example.test',
            'password' => Hash::make('correct-password'),
            'active' => true,
            'admin' => $admin,
            'two_factor_auth_enabled' => false,
        ]);

        return Staff::query()->findOrFail($id);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function createCurrency(array $attributes = []): Currency
    {
        $id = DB::connection('legacy')->table('currencies')->insertGetId(array_merge([
            'name' => 'USD',
            'symbol' => '$',
            'decimal_separator' => '.',
            'thousand_separator' => ',',
            'placement' => 'before',
            'isdefault' => false,
        ], $attributes));

        return Currency::query()->findOrFail($id);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function createTax(array $attributes = []): Tax
    {
        $id = DB::connection('legacy')->table('taxes')->insertGetId(array_merge([
            'name' => 'SST',
            'taxrate' => '6.00',
        ], $attributes));

        return Tax::query()->findOrFail($id);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function createContractType(array $attributes = []): ContractType
    {
        $id = DB::connection('legacy')->table('contracts_types')->insertGetId(array_merge([
            'name' => 'Support',
        ], $attributes));

        return ContractType::query()->findOrFail($id);
    }

    /**
     * @return array<string, string>
     */
    private function validCurrencyPayload(): array
    {
        return [
            'name' => 'usd',
            'symbol' => '$',
            'decimal_separator' => '.',
            'thousand_separator' => ',',
            'placement' => 'before',
        ];
    }
}
