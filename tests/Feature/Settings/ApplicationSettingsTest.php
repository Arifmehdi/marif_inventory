<?php

namespace Tests\Feature\Settings;

use App\Facades\Setting;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\Sale;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Warehouse;
use App\Settings\SettingSchema;
use App\Support\Permissions;
use Database\Seeders\ChartOfAccountsSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/**
 * The settings screen is only worth having if the values actually change how
 * the application behaves, so these tests save a setting and then check the
 * behaviour it controls.
 */
class ApplicationSettingsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
        $this->seed(ChartOfAccountsSeeder::class);

        Setting::flush();
    }

    private function userWithRole(string $role): User
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole($role);

        return $user;
    }

    private function tradingFixtures(): array
    {
        $warehouse = Warehouse::create(['name' => 'Main', 'code' => 'WH-1', 'is_active' => true]);
        $product = Product::create([
            'sku' => 'SKU-1', 'name' => 'Widget', 'tracking_type' => 'none',
            'cost_price' => 10, 'selling_price' => 25, 'reorder_level' => 0, 'is_active' => true,
        ]);
        $supplier = Supplier::create(['name' => 'Acme', 'is_active' => true]);

        return [$warehouse, $product, $supplier];
    }

    // ------------------------------------------------------------- access

    public function test_an_admin_can_open_every_settings_group(): void
    {
        $admin = $this->userWithRole(Permissions::ADMIN);

        foreach (array_keys(SettingSchema::groups()) as $group) {
            $this->actingAs($admin)
                ->get(route('settings.application', ['group' => $group]))
                ->assertOk()
                ->assertInertia(fn (AssertableInertia $page) => $page
                    ->component('admin/settings')
                    ->where('group', $group)
                    ->where('canEdit', true)
                    ->has('definition.fields')
                );
        }
    }

    public function test_a_role_that_may_only_view_cannot_save(): void
    {
        // Manager holds settings.view but not settings.manage.
        $manager = $this->userWithRole(Permissions::MANAGER);

        $this->actingAs($manager)
            ->get(route('settings.application', ['group' => 'sales']))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('canEdit', false));

        $this->actingAs($manager)
            ->put(route('settings.application.update', ['group' => 'sales']), [
                'values' => ['tax_rate' => 99, 'invoice_prefix' => 'X', 'pos_prefix' => 'Y', 'purchase_prefix' => 'Z'],
            ])
            ->assertForbidden();
    }

    public function test_a_seller_cannot_reach_the_settings_screen_at_all(): void
    {
        $this->actingAs($this->userWithRole(Permissions::SALES))
            ->get(route('settings.application', ['group' => 'company']))
            ->assertForbidden();
    }

    public function test_an_unknown_group_is_a_404(): void
    {
        $this->actingAs($this->userWithRole(Permissions::ADMIN))
            ->get(route('settings.application', ['group' => 'nonsense']))
            ->assertNotFound();
    }

    // ------------------------------------------------------------ storage

    public function test_defaults_apply_before_anything_is_saved(): void
    {
        $this->assertSame(5.0, Setting::float('sales.tax_rate'));
        $this->assertSame('1010', Setting::string('accounting.cash_account'));
        $this->assertFalse(Setting::bool('inventory.allow_negative_stock'));
        $this->assertSame(0, DB::table('settings')->count());
    }

    public function test_saving_persists_values_with_their_types_intact(): void
    {
        $this->actingAs($this->userWithRole(Permissions::ADMIN))
            ->put(route('settings.application.update', ['group' => 'inventory']), [
                'values' => [
                    'expiry_warning_days' => 45,
                    'default_warehouse_id' => null,
                    'allow_negative_stock' => true,
                ],
            ])->assertRedirect();

        Setting::flush();

        // Numbers come back as numbers and booleans as booleans, not "1".
        $this->assertSame(45, Setting::int('inventory.expiry_warning_days'));
        $this->assertTrue(Setting::bool('inventory.allow_negative_stock'));
    }

    // ---------------------------------------------------------- behaviour

    public function test_changing_the_tax_rate_changes_what_new_documents_charge(): void
    {
        [$warehouse, $product, $supplier] = $this->tradingFixtures();
        $admin = $this->userWithRole(Permissions::ADMIN);

        $this->actingAs($admin)->put(route('settings.application.update', ['group' => 'sales']), [
            'values' => [
                'tax_rate' => 20,
                'default_payment_method' => 'cash',
                'invoice_prefix' => 'INV',
                'pos_prefix' => 'POS',
                'purchase_prefix' => 'PO',
            ],
        ])->assertRedirect();

        Setting::flush();

        $this->actingAs($admin)->post(route('purchases.store'), [
            'supplier_id' => $supplier->id,
            'warehouse_id' => $warehouse->id,
            'purchase_date' => today()->toDateString(),
            'receive_now' => true,
            'items' => [['product_id' => $product->id, 'quantity' => 10, 'unit_cost' => 10]],
        ])->assertRedirect();

        $purchase = Purchase::firstOrFail();

        // 100 subtotal at 20% tax, not the 5% default.
        $this->assertEqualsWithDelta(100.0, (float) $purchase->subtotal, 0.01);
        $this->assertEqualsWithDelta(20.0, (float) $purchase->tax_total, 0.01);
        $this->assertEqualsWithDelta(120.0, (float) $purchase->grand_total, 0.01);
    }

    public function test_changing_the_document_prefix_changes_new_references(): void
    {
        [$warehouse, $product, $supplier] = $this->tradingFixtures();
        $admin = $this->userWithRole(Permissions::ADMIN);

        $this->actingAs($admin)->put(route('settings.application.update', ['group' => 'sales']), [
            'values' => [
                'tax_rate' => 5,
                'default_payment_method' => 'cash',
                'invoice_prefix' => 'BILL',
                'pos_prefix' => 'TILL',
                'purchase_prefix' => 'BUY',
            ],
        ])->assertRedirect();

        Setting::flush();

        $this->actingAs($admin)->post(route('purchases.store'), [
            'supplier_id' => $supplier->id,
            'warehouse_id' => $warehouse->id,
            'purchase_date' => today()->toDateString(),
            'receive_now' => true,
            'items' => [['product_id' => $product->id, 'quantity' => 5, 'unit_cost' => 10]],
        ])->assertRedirect();

        $this->assertSame('BUY-000001', Purchase::firstOrFail()->reference);

        $this->actingAs($admin)->post(route('sales.store'), [
            'warehouse_id' => $warehouse->id,
            'sale_date' => today()->toDateString(),
            'channel' => 'pos',
            'items' => [['product_id' => $product->id, 'quantity' => 1, 'unit_price' => 25]],
        ])->assertRedirect();

        $this->assertSame('TILL-000001', Sale::firstOrFail()->reference);
    }

    public function test_allowing_negative_stock_lets_an_oversold_sale_through(): void
    {
        [$warehouse, $product] = $this->tradingFixtures();
        $admin = $this->userWithRole(Permissions::ADMIN);
        Customer::create(['name' => 'Buyer', 'is_active' => true]);

        $payload = [
            'warehouse_id' => $warehouse->id,
            'sale_date' => today()->toDateString(),
            'channel' => 'pos',
            'items' => [['product_id' => $product->id, 'quantity' => 5, 'unit_price' => 25]],
        ];

        // Nothing in stock, so the default setting refuses it.
        $this->actingAs($admin)->post(route('sales.store'), $payload)
            ->assertSessionHasErrors('items');
        $this->assertSame(0, Sale::count());

        $this->actingAs($admin)->put(route('settings.application.update', ['group' => 'inventory']), [
            'values' => [
                'expiry_warning_days' => 30,
                'default_warehouse_id' => null,
                'allow_negative_stock' => true,
            ],
        ])->assertRedirect();

        Setting::flush();

        $this->actingAs($admin)->post(route('sales.store'), $payload)
            ->assertSessionHasNoErrors();

        $this->assertSame(1, Sale::count());
    }

    public function test_changing_the_currency_symbol_flows_through_to_the_screens(): void
    {
        $admin = $this->userWithRole(Permissions::ADMIN);

        $this->actingAs($admin)->put(route('settings.application.update', ['group' => 'localisation']), [
            'values' => [
                'currency_symbol' => 'US$',
                'currency_code' => 'USD',
                'timezone' => 'UTC',
                'date_format' => 'j M Y',
            ],
        ])->assertRedirect();

        Setting::flush();

        $this->actingAs($admin)
            ->get(route('products.index'))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('currency', 'US$'));

        $this->actingAs($admin)
            ->get(route('dashboard'))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('dashboard.currency', 'US$'));
    }

    public function test_the_business_name_replaces_the_application_name(): void
    {
        $admin = $this->userWithRole(Permissions::ADMIN);

        $this->actingAs($admin)->put(route('settings.application.update', ['group' => 'company']), [
            'values' => [
                'name' => 'Karim Traders',
                'legal_name' => 'Karim Traders Ltd',
                'email' => null,
                'phone' => null,
                'address' => null,
                'tax_number' => null,
            ],
        ])->assertRedirect();

        Setting::flush();

        $this->actingAs($admin)
            ->get(route('dashboard'))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('name', 'Karim Traders'));
    }

    public function test_changing_the_cash_account_changes_where_a_payment_posts(): void
    {
        [$warehouse, $product, $supplier] = $this->tradingFixtures();
        $admin = $this->userWithRole(Permissions::ADMIN);

        // Point "cash" at the bank account instead.
        $this->actingAs($admin)->put(route('settings.application.update', ['group' => 'accounting']), [
            'values' => [
                'cash_account' => '1020',
                'bank_account' => '1020',
                'receivable_account' => '1100',
                'payable_account' => '2100',
                'inventory_account' => '1200',
                'cogs_account' => '5100',
                'sales_account' => '4100',
                'tax_account' => '2200',
                'writeoff_account' => '5600',
            ],
        ])->assertRedirect();

        Setting::flush();

        $this->actingAs($admin)->post(route('purchases.store'), [
            'supplier_id' => $supplier->id,
            'warehouse_id' => $warehouse->id,
            'purchase_date' => today()->toDateString(),
            'receive_now' => true,
            'paid_total' => 105,
            'items' => [['product_id' => $product->id, 'quantity' => 10, 'unit_cost' => 10]],
        ])->assertRedirect();

        $bankId = DB::table('accounts')->where('code', '1020')->value('id');
        $cashId = DB::table('accounts')->where('code', '1010')->value('id');

        $this->assertTrue(
            DB::table('journal_lines')->where('account_id', $bankId)->exists(),
            'The payment should have posted against the configured account.',
        );
        $this->assertFalse(
            DB::table('journal_lines')->where('account_id', $cashId)->exists(),
            'Nothing should have posted to the account that was configured away.',
        );
    }
}
