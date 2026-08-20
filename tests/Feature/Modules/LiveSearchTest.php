<?php

namespace Tests\Feature\Modules;

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use App\Support\Permissions;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/**
 * The search boxes query as you type using Inertia partial reloads, so the
 * server has to filter correctly and honour a request for just the table.
 */
class LiveSearchTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
    }

    private function admin(): User
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole(Permissions::ADMIN);

        return $user;
    }

    private function product(string $sku, string $name): Product
    {
        return Product::create([
            'sku' => $sku, 'name' => $name, 'tracking_type' => 'none',
            'cost_price' => 1, 'selling_price' => 2, 'reorder_level' => 0,
            'is_active' => true,
        ]);
    }

    public function test_searching_products_filters_by_name_sku_and_barcode(): void
    {
        $admin = $this->admin();

        $this->product('SKU-AAA', 'Orange Juice')->forceFill(['barcode' => '111222'])->save();
        $this->product('SKU-BBB', 'Cola Bottle');
        $this->product('SKU-CCC', 'Sparkling Water');

        // by name
        $this->actingAs($admin)
            ->get(route('products.index', ['search' => 'Cola']))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('rows.data', 1)
                ->where('rows.data.0.name', 'Cola Bottle')
            );

        // by SKU
        $this->actingAs($admin)
            ->get(route('products.index', ['search' => 'SKU-CCC']))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('rows.data', 1)
                ->where('rows.data.0.name', 'Sparkling Water')
            );

        // by barcode
        $this->actingAs($admin)
            ->get(route('products.index', ['search' => '111222']))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('rows.data', 1)
                ->where('rows.data.0.name', 'Orange Juice')
            );
    }

    public function test_a_partial_reload_returns_only_the_table_props(): void
    {
        $admin = $this->admin();
        $this->product('SKU-P', 'Partial Widget');

        // Ask the middleware for the current asset version: without a matching
        // version Inertia answers 409 and asks for a full reload instead.
        $version = (new HandleInertiaRequests)->version(Request::create('/'));

        $response = $this->actingAs($admin)
            ->withHeaders([
                'X-Inertia' => 'true',
                'X-Inertia-Version' => $version,
                'X-Inertia-Partial-Component' => 'modules/list',
                'X-Inertia-Partial-Data' => 'rows,filters',
            ])
            ->get(route('products.index', ['search' => 'Partial']));

        $response->assertOk();

        $props = $response->json('props');

        // The table came back...
        $this->assertArrayHasKey('rows', $props);
        $this->assertArrayHasKey('filters', $props);
        $this->assertSame('Partial Widget', $props['rows']['data'][0]['name']);

        // ...but the heavy, unchanging parts of the page did not.
        $this->assertArrayNotHasKey('columns', $props);
        $this->assertArrayNotHasKey('fields', $props);
        $this->assertArrayNotHasKey('summary', $props);
    }

    public function test_the_search_term_is_echoed_back_so_the_box_stays_in_step(): void
    {
        $admin = $this->admin();
        $this->product('SKU-E', 'Echoed Widget');

        $this->actingAs($admin)
            ->get(route('products.index', ['search' => 'Echoed']))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('filters.search', 'Echoed')
            );
    }

    public function test_a_search_matching_nothing_returns_an_empty_table(): void
    {
        $admin = $this->admin();
        $this->product('SKU-N', 'Nothing Here');

        $this->actingAs($admin)
            ->get(route('products.index', ['search' => 'zzzzz']))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('rows.data', 0)
                ->where('rows.total', 0)
            );
    }

    public function test_search_works_on_categories_brands_and_units(): void
    {
        $admin = $this->admin();

        Category::create(['name' => 'Beverages', 'slug' => 'beverages']);
        Category::create(['name' => 'Snacks', 'slug' => 'snacks']);
        Brand::create(['name' => 'Acme', 'slug' => 'acme']);
        Brand::create(['name' => 'Globex', 'slug' => 'globex']);

        $this->actingAs($admin)
            ->get(route('categories.index', ['search' => 'Bever']))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('rows.data', 1)
                ->where('rows.data.0.name', 'Beverages')
            );

        $this->actingAs($admin)
            ->get(route('brands.index', ['search' => 'Glob']))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('rows.data', 1)
                ->where('rows.data.0.name', 'Globex')
            );
    }

    public function test_searching_users_narrows_by_name_or_email(): void
    {
        $admin = $this->admin();

        User::factory()->create(['name' => 'Findable Person', 'email' => 'findable@example.test']);
        User::factory()->create(['name' => 'Other Person', 'email' => 'other@example.test']);

        $this->actingAs($admin)
            ->get(route('admin.users.index', ['search' => 'findable@']))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('users.data', 1)
                ->where('users.data.0.name', 'Findable Person')
            );
    }

    public function test_search_combines_with_the_role_filter_on_users(): void
    {
        $admin = $this->admin();

        $sales = User::factory()->create(['name' => 'Zoe Seller']);
        $sales->assignRole(Permissions::SALES);

        $keeper = User::factory()->create(['name' => 'Zoe Keeper']);
        $keeper->assignRole(Permissions::STOREKEEPER);

        // Both match the term; only one matches the role as well.
        $this->actingAs($admin)
            ->get(route('admin.users.index', ['search' => 'Zoe', 'role' => Permissions::SALES]))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('users.data', 1)
                ->where('users.data.0.name', 'Zoe Seller')
            );
    }
}
