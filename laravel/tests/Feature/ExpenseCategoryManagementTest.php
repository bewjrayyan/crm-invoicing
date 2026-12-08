<?php

namespace Tests\Feature;

use App\Models\ExpenseCategory;
use App\Models\Staff;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ExpenseCategoryManagementTest extends TestCase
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
        Schema::connection('legacy')->create('expenses_categories', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('name', 300);
            $table->text('description')->nullable();
        });
        Schema::connection('legacy')->create('expenses', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('category');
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

    public function test_category_index_is_administrator_only(): void
    {
        $this->get('/admin/expenses/categories')->assertRedirect(route('staff.login'));
        $this->actingAs($this->staff(false), 'staff')->get('/admin/expenses/categories')->assertForbidden();
    }

    public function test_administrator_can_create_and_update_category(): void
    {
        $staff = $this->staff();
        $this->actingAs($staff, 'staff')->post('/admin/expenses/category', ['name' => 'Travel', 'description' => "Air\nRail"])
            ->assertSessionHas('status', 'Expense category added successfully.');
        $category = ExpenseCategory::query()->firstOrFail();
        $this->assertSame("Air<br />\nRail", $category->description);
        $this->assertDatabaseHas('activity_log', ['description' => 'New Expense Category Added [ID: 1]'], 'legacy');

        $this->post('/admin/expenses/category', ['id' => $category->getKey(), 'name' => 'Transport', 'description' => ''])
            ->assertSessionHas('status', 'Expense category updated successfully.');
        $this->assertDatabaseHas('expenses_categories', ['id' => 1, 'name' => 'Transport', 'description' => null], 'legacy');
        $this->assertDatabaseHas('activity_log', ['description' => 'Expense Category Updated [ID: 1]'], 'legacy');
    }

    public function test_inline_creation_preserves_legacy_staff_option_and_json_contract(): void
    {
        DB::connection('legacy')->table('options')->insert(['name' => 'staff_members_create_inline_expense_categories', 'value' => '1']);

        $this->actingAs($this->staff(false), 'staff')->postJson('/admin/expenses/category', ['name' => 'Meals'])
            ->assertOk()
            ->assertJson(['success' => true, 'id' => 1, 'name' => 'Meals']);
    }

    public function test_non_admin_inline_creation_is_forbidden_when_option_is_disabled(): void
    {
        DB::connection('legacy')->table('options')->insert(['name' => 'staff_members_create_inline_expense_categories', 'value' => '0']);
        $this->actingAs($this->staff(false), 'staff')->postJson('/admin/expenses/category', ['name' => 'Meals'])->assertForbidden();
    }

    public function test_page_escapes_existing_content(): void
    {
        $category = $this->category(['name' => '<script>x</script>', 'description' => '<img src=x>']);
        $this->actingAs($this->staff(), 'staff')->get('/admin/expenses/categories')
            ->assertOk()->assertSee('&lt;script&gt;', false)->assertDontSee($category->name, false)->assertDontSee($category->description, false);
    }

    public function test_referenced_category_is_protected_and_unused_category_is_deleted(): void
    {
        $staff = $this->staff();
        $referenced = $this->category();
        $unused = $this->category(['name' => 'Meals']);
        DB::connection('legacy')->table('expenses')->insert(['category' => $referenced->getKey()]);

        $this->actingAs($staff, 'staff')->delete(route('staff.expense-categories.destroy', $referenced))->assertSessionHasErrors('expense_category');
        $this->delete(route('staff.expense-categories.destroy', $unused))->assertSessionHas('status', 'Expense category deleted.');
        $this->assertDatabaseHas('expenses_categories', ['id' => $referenced->getKey()], 'legacy');
        $this->assertDatabaseMissing('expenses_categories', ['id' => $unused->getKey()], 'legacy');
        $this->assertDatabaseHas('activity_log', ['description' => 'Expense Category Deleted [2]'], 'legacy');
    }

    /** @param array<string, mixed> $attributes */
    private function category(array $attributes = []): ExpenseCategory
    {
        $category = new ExpenseCategory;
        $category->forceFill(array_replace(['name' => 'Travel', 'description' => null], $attributes));
        $category->save();

        return $category;
    }

    private function staff(bool $admin = true): Staff
    {
        $staff = new Staff;
        $staff->forceFill([
            'firstname' => 'Staff', 'lastname' => 'User', 'email' => uniqid('staff-', true).'@example.com',
            'password' => Hash::make('password'), 'active' => true, 'admin' => $admin, 'two_factor_auth_enabled' => false,
        ]);
        $staff->save();

        return $staff;
    }
}
