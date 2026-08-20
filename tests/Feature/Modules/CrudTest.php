<?php

namespace Tests\Feature\Modules;

use App\Models\Category;
use App\Models\Customer;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Warehouse;
use App\Support\Permissions;
use Database\Seeders\ChartOfAccountsSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CrudTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
        $this->seed(ChartOfAccountsSeeder::class);
    }

    private function userWithRole(string $role): User
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole($role);

        return $user;
    }

    public function test_a_product_can_be_created_edited_and_deleted(): void
    {
        $admin = $this->userWithRole(Permissions::ADMIN);

        $this->actingAs($admin)->post(route('products.store'), [
            'name' => 'Test Widget',
            'sku' => 'SKU-TEST',
            'tracking_type' => 'batch',
            'selling_price' => 50,
            'cost_price' => 20,
            'reorder_level' => 10,
            'is_active' => true,
        ])->assertRedirect();

        $product = Product::where('sku', 'SKU-TEST')->firstOrFail();
        $this->assertSame('batch', $product->tracking_type);

        $this->actingAs($admin)->put(route('products.update', $product), [
            'name' => 'Renamed Widget',
            'sku' => 'SKU-TEST',
            'tracking_type' => 'none',
            'selling_price' => 60,
        ])->assertRedirect();

        $this->assertSame('Renamed Widget', $product->fresh()->name);

        $this->actingAs($admin)
            ->delete(route('products.destroy', $product))
            ->assertRedirect();

        $this->assertSame(0, Product::count());
    }

    public function test_duplicate_product_skus_are_rejected(): void
    {
        $admin = $this->userWithRole(Permissions::ADMIN);

        Product::create([
            'sku' => 'SKU-DUP', 'name' => 'First', 'tracking_type' => 'none',
            'cost_price' => 1, 'selling_price' => 2, 'reorder_level' => 0, 'is_active' => true,
        ]);

        $this->actingAs($admin)->post(route('products.store'), [
            'name' => 'Second',
            'sku' => 'SKU-DUP',
            'tracking_type' => 'none',
            'selling_price' => 5,
        ])->assertSessionHasErrors('sku');

        $this->assertSame(1, Product::count());
    }

    public function test_a_category_still_holding_products_cannot_be_deleted(): void
    {
        $admin = $this->userWithRole(Permissions::ADMIN);
        $category = Category::create(['name' => 'Drinks', 'slug' => 'drinks']);

        Product::create([
            'sku' => 'SKU-C', 'name' => 'Cola', 'category_id' => $category->id,
            'tracking_type' => 'none', 'cost_price' => 1, 'selling_price' => 2,
            'reorder_level' => 0, 'is_active' => true,
        ]);

        $this->actingAs($admin)
            ->delete(route('categories.destroy', $category))
            ->assertSessionHasErrors('record');

        $this->assertSame(1, Category::count());
    }

    public function test_a_warehouse_holding_stock_cannot_be_deleted(): void
    {
        $admin = $this->userWithRole(Permissions::ADMIN);

        $warehouse = Warehouse::create(['name' => 'Depot', 'code' => 'WH-D', 'is_active' => true]);
        $product = Product::create([
            'sku' => 'SKU-W', 'name' => 'Thing', 'tracking_type' => 'none',
            'cost_price' => 1, 'selling_price' => 2, 'reorder_level' => 0, 'is_active' => true,
        ]);

        DB::table('product_stocks')->insert([
            'product_id' => $product->id, 'warehouse_id' => $warehouse->id,
            'quantity' => 5, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs($admin)
            ->delete(route('warehouses.destroy', $warehouse))
            ->assertSessionHasErrors('record');

        $this->assertSame(1, Warehouse::count());
    }

    public function test_suppliers_and_customers_can_be_managed(): void
    {
        $admin = $this->userWithRole(Permissions::ADMIN);

        $this->actingAs($admin)->post(route('suppliers.store'), [
            'name' => 'New Supplier', 'company' => 'NS Ltd', 'is_active' => true,
        ])->assertRedirect();

        $this->actingAs($admin)->post(route('customers.store'), [
            'name' => 'New Customer', 'credit_limit' => 5000, 'is_active' => true,
        ])->assertRedirect();

        $this->assertSame(1, Supplier::count());
        $this->assertSame(1, Customer::count());

        $customer = Customer::firstOrFail();

        $this->actingAs($admin)->put(route('customers.update', $customer), [
            'name' => 'Renamed Customer', 'credit_limit' => 0, 'is_active' => true,
        ])->assertRedirect();

        $this->assertSame('Renamed Customer', $customer->fresh()->name);
    }

    public function test_an_expense_posts_a_balanced_journal_entry(): void
    {
        $admin = $this->userWithRole(Permissions::ADMIN);
        $category = ExpenseCategory::create(['name' => 'Rent']);

        $this->actingAs($admin)->post(route('expenses.store'), [
            'expense_category_id' => $category->id,
            'amount' => 45000,
            'spent_at' => today()->toDateString(),
            'note' => 'Monthly rent',
        ])->assertRedirect();

        $expense = Expense::firstOrFail();

        $entry = DB::table('journal_entries')
            ->where('source_type', Expense::class)
            ->where('source_id', $expense->id)
            ->first();

        $this->assertNotNull($entry, 'The expense did not post a journal entry.');

        $lines = DB::table('journal_lines')->where('journal_entry_id', $entry->id)->get();

        $this->assertEqualsWithDelta(
            (float) $lines->sum('debit'),
            (float) $lines->sum('credit'),
            0.01,
        );
    }

    public function test_deleting_an_expense_removes_its_journal_entry(): void
    {
        $admin = $this->userWithRole(Permissions::ADMIN);
        $category = ExpenseCategory::create(['name' => 'Utilities']);

        $this->actingAs($admin)->post(route('expenses.store'), [
            'expense_category_id' => $category->id,
            'amount' => 1200,
            'spent_at' => today()->toDateString(),
        ]);

        $expense = Expense::firstOrFail();

        $this->actingAs($admin)
            ->delete(route('expenses.destroy', $expense))
            ->assertRedirect();

        $this->assertSame(0, Expense::count());
        $this->assertSame(0, DB::table('journal_entries')->where('source_type', Expense::class)->count());
    }

    public function test_system_accounts_are_protected_from_deletion(): void
    {
        $admin = $this->userWithRole(Permissions::ADMIN);
        $account = DB::table('accounts')->where('code', '1010')->first();

        $this->actingAs($admin)
            ->delete(route('accounting.accounts.destroy', $account->id))
            ->assertSessionHasErrors('record');

        $this->assertDatabaseHas('accounts', ['code' => '1010']);
    }

    public function test_a_storekeeper_can_add_products_but_not_customers(): void
    {
        $keeper = $this->userWithRole(Permissions::STOREKEEPER);

        $this->actingAs($keeper)->post(route('products.store'), [
            'name' => 'Keeper Widget',
            'sku' => 'SKU-K',
            'tracking_type' => 'none',
            'selling_price' => 10,
        ])->assertRedirect();

        $this->assertSame(1, Product::count());

        $this->actingAs($keeper)->post(route('customers.store'), [
            'name' => 'Nope',
        ])->assertForbidden();
    }

    public function test_an_auditor_cannot_change_anything(): void
    {
        $auditor = $this->userWithRole(Permissions::AUDITOR);

        $this->actingAs($auditor)->post(route('products.store'), [
            'name' => 'Nope', 'sku' => 'SKU-N', 'tracking_type' => 'none', 'selling_price' => 1,
        ])->assertForbidden();

        $this->actingAs($auditor)->post(route('suppliers.store'), [
            'name' => 'Nope',
        ])->assertForbidden();

        $this->assertSame(0, Product::count());
        $this->assertSame(0, Supplier::count());
    }
}
