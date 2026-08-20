<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Permissions;
use Database\Seeders\ChartOfAccountsSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class RoleDashboardTest extends TestCase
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

    /**
     * A minimal trading set: one warehouse, one product, and sales belonging
     * to a given user so the per-seller figures can be checked exactly.
     */
    private function seedTrading(int $sellerId, float $grandTotal, float $costTotal): void
    {
        $warehouseId = DB::table('warehouses')->insertGetId([
            'name' => 'Test Warehouse', 'code' => 'WH-T', 'is_active' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $productId = DB::table('products')->insertGetId([
            'sku' => 'SKU-T1', 'name' => 'Test Product', 'tracking_type' => 'none',
            'cost_price' => 10, 'selling_price' => 20, 'reorder_level' => 100,
            'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);

        DB::table('product_stocks')->insert([
            'product_id' => $productId, 'warehouse_id' => $warehouseId,
            'quantity' => 5, // deliberately below the reorder level
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $saleId = DB::table('sales')->insertGetId([
            'reference' => 'INV-T1', 'customer_id' => null, 'warehouse_id' => $warehouseId,
            'user_id' => $sellerId, 'status' => 'completed', 'channel' => 'invoice',
            'sale_date' => today()->toDateString(),
            'subtotal' => $grandTotal, 'tax_total' => 0, 'discount_total' => 0,
            'grand_total' => $grandTotal, 'paid_total' => $grandTotal, 'cost_total' => $costTotal,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        DB::table('sale_items')->insert([
            'sale_id' => $saleId, 'product_id' => $productId,
            'quantity' => 1, 'unit_price' => $grandTotal, 'unit_cost' => $costTotal,
            'line_total' => $grandTotal, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_each_role_gets_its_own_dashboard(): void
    {
        $expected = [
            Permissions::ADMIN => ['Revenue (30d)', 'Gross profit (30d)', 'Stock value', 'Active staff'],
            Permissions::MANAGER => ['Revenue (30d)', 'Orders (30d)', 'Average basket', 'Stock value'],
            Permissions::ACCOUNTANT => ['Revenue (30d)', 'Expenses (30d)', 'Net result (30d)', 'Cash & bank'],
            Permissions::STOREKEEPER => ['Units on hand', 'Below reorder level', 'Expiring in 30 days', 'Transfers in transit'],
            Permissions::SALES => ['Sold today', 'Sold (30d)', 'Orders (30d)', 'Average basket'],
            Permissions::AUDITOR => ['Revenue (30d)', 'Journal entries', 'Unbalanced entries', 'Stock value'],
        ];

        foreach ($expected as $role => $labels) {
            $this->actingAs($this->userWithRole($role))
                ->get(route('dashboard'))
                ->assertInertia(fn (AssertableInertia $page) => $page
                    ->component('dashboard')
                    ->where('dashboard.role', $role)
                    ->has('dashboard.cards', 4)
                    ->where('dashboard.cards.0.label', $labels[0])
                    ->where('dashboard.cards.3.label', $labels[3])
                    ->has('dashboard.lists')
                );
        }
    }

    public function test_storekeeper_gets_stock_lists_and_no_sales_chart(): void
    {
        $this->actingAs($this->userWithRole(Permissions::STOREKEEPER))
            ->get(route('dashboard'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('dashboard.salesTrend', null)
                ->has('dashboard.lists.Low stock')
                ->has('dashboard.lists.Expiring soon')
                ->missing('dashboard.trialBalance')
            );
    }

    public function test_accountant_and_auditor_get_a_balanced_trial_balance(): void
    {
        foreach ([Permissions::ACCOUNTANT, Permissions::AUDITOR] as $role) {
            $this->actingAs($this->userWithRole($role))
                ->get(route('dashboard'))
                ->assertInertia(fn (AssertableInertia $page) => $page
                    ->where('dashboard.trialBalance.balanced', true)
                    ->has('dashboard.trialBalance.rows')
                );
        }
    }

    public function test_sales_dashboard_only_counts_the_signed_in_sellers_own_sales(): void
    {
        $mine = $this->userWithRole(Permissions::SALES);
        $theirs = $this->userWithRole(Permissions::SALES);

        $this->seedTrading($theirs->id, grandTotal: 999.00, costTotal: 100.00);

        // JSON collapses whole floats to ints, so compare numerically.
        $money = fn (float $expected) => fn ($value) => abs((float) $value - $expected) < 0.001;

        // The other seller's invoice must not appear in my figures.
        $this->actingAs($mine)
            ->get(route('dashboard'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('dashboard.cards.0.value', $money(0.0))
                ->where('dashboard.cards.2.value', 0)
            );

        $this->actingAs($theirs)
            ->get(route('dashboard'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('dashboard.cards.0.value', $money(999.0))
                ->where('dashboard.cards.2.value', 1)
            );
    }

    public function test_admin_revenue_and_profit_reflect_the_underlying_sales(): void
    {
        $admin = $this->userWithRole(Permissions::ADMIN);
        $this->seedTrading($admin->id, grandTotal: 500.00, costTotal: 200.00);

        $money = fn (float $expected) => fn ($value) => abs((float) $value - $expected) < 0.001;

        $this->actingAs($admin)
            ->get(route('dashboard'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('dashboard.cards.0.value', $money(500.0))   // revenue
                ->where('dashboard.cards.1.value', $money(300.0))   // gross profit
            );
    }

    public function test_low_stock_products_surface_on_the_storekeeper_dashboard(): void
    {
        $keeper = $this->userWithRole(Permissions::STOREKEEPER);
        $this->seedTrading($keeper->id, grandTotal: 100.00, costTotal: 50.00);

        $this->actingAs($keeper)
            ->get(route('dashboard'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('dashboard.lists.Low stock', 1)
                ->where('dashboard.lists.Low stock.0.label', 'Test Product')
                ->where('dashboard.lists.Low stock.0.tone', 'warning')
            );
    }

    public function test_product_lists_carry_a_thumbnail_and_other_lists_do_not(): void
    {
        $keeper = $this->userWithRole(Permissions::STOREKEEPER);
        $this->seedTrading($keeper->id, grandTotal: 100.00, costTotal: 50.00);

        DB::table('products')->update([
            'image_path' => 'products/x.webp',
            'thumbnail_path' => 'products/x_thumb.webp',
        ]);

        $this->actingAs($keeper)
            ->get(route('dashboard'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                // Low stock is product-based, so every row gets a thumbnail.
                ->has('dashboard.lists.Low stock.0.image')
                ->where(
                    'dashboard.lists.Low stock.0.image',
                    fn ($url) => is_string($url) && str_contains($url, 'x_thumb.webp'),
                )
                // Stock by warehouse is not, so it carries no image key at all.
                ->missing('dashboard.lists.Stock by warehouse.0.image')
            );
    }

    public function test_a_product_without_a_photo_still_appears_with_a_null_image(): void
    {
        $keeper = $this->userWithRole(Permissions::STOREKEEPER);
        $this->seedTrading($keeper->id, grandTotal: 100.00, costTotal: 50.00);

        $this->actingAs($keeper)
            ->get(route('dashboard'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('dashboard.lists.Low stock', 1)
                ->where('dashboard.lists.Low stock.0.image', null)
            );
    }

    public function test_sales_trend_always_covers_the_full_window(): void
    {
        $this->actingAs($this->userWithRole(Permissions::ADMIN))
            ->get(route('dashboard'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('dashboard.salesTrend', 30)
                ->where('dashboard.salesTrend.29.date', today()->toDateString())
            );
    }
}
