<?php

namespace Tests\Feature\Modules;

use App\Models\Customer;
use App\Models\JournalEntry;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\Sale;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Warehouse;
use App\Support\Permissions;
use App\Support\Sequence;
use Database\Seeders\ChartOfAccountsSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Document references were previously derived from the table's auto-increment
 * id, which collided as soon as existing rows carried reference numbers that
 * ran ahead of their ids — exactly what the demo data produced.
 */
class ReferenceSequenceTest extends TestCase
{
    use RefreshDatabase;

    private Warehouse $warehouse;

    private Product $product;

    private Supplier $supplier;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
        $this->seed(ChartOfAccountsSeeder::class);

        $this->warehouse = Warehouse::create(['name' => 'Main', 'code' => 'WH-1', 'is_active' => true]);
        $this->product = Product::create([
            'sku' => 'SKU-1', 'name' => 'Widget', 'tracking_type' => 'none',
            'cost_price' => 10, 'selling_price' => 25, 'reorder_level' => 0, 'is_active' => true,
        ]);
        $this->supplier = Supplier::create(['name' => 'Acme', 'is_active' => true]);
    }

    private function admin(): User
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole(Permissions::ADMIN);

        return $user;
    }

    /**
     * Reproduce the shape of the seeded data: a handful of rows whose
     * reference numbers are far higher than their ids.
     */
    private function seedAheadOfIds(): void
    {
        foreach ([1500, 1546, 3060] as $i => $number) {
            JournalEntry::create([
                'reference' => sprintf('JV-%06d', $number),
                'entry_date' => today(),
                'narration' => 'Pre-existing entry '.$i,
                'is_manual' => true,
            ]);
        }
    }

    public function test_next_reference_ignores_ids_and_follows_the_highest_reference(): void
    {
        $this->seedAheadOfIds();

        // Three rows, so ids are 1..3, but the numbering is already at 3060.
        $this->assertSame(3, JournalEntry::count());
        $this->assertSame('JV-003061', Sequence::next('journal_entries', 'JV'));
    }

    public function test_a_purchase_paid_in_full_does_not_collide_with_existing_references(): void
    {
        $this->seedAheadOfIds();

        // This is the exact flow that failed: the goods-received entry and the
        // payment entry are posted back to back inside one transaction.
        $this->actingAs($this->admin())->post(route('purchases.store'), [
            'supplier_id' => $this->supplier->id,
            'warehouse_id' => $this->warehouse->id,
            'purchase_date' => today()->toDateString(),
            'receive_now' => true,
            'paid_total' => 105,
            'items' => [
                ['product_id' => $this->product->id, 'quantity' => 10, 'unit_cost' => 10],
            ],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $purchase = Purchase::firstOrFail();

        $this->assertEqualsWithDelta(105.0, (float) $purchase->paid_total, 0.01);

        // Both new entries continue on from 3060, not from the row ids.
        $newRefs = JournalEntry::where('reference', '>', 'JV-003060')
            ->orderBy('reference')
            ->pluck('reference')
            ->all();

        $this->assertSame(['JV-003061', 'JV-003062'], $newRefs);
    }

    public function test_every_reference_stays_unique_across_a_run_of_documents(): void
    {
        $this->seedAheadOfIds();

        $admin = $this->admin();
        $customer = Customer::create(['name' => 'Buyer', 'is_active' => true]);

        for ($i = 0; $i < 3; $i++) {
            $this->actingAs($admin)->post(route('purchases.store'), [
                'supplier_id' => $this->supplier->id,
                'warehouse_id' => $this->warehouse->id,
                'purchase_date' => today()->toDateString(),
                'receive_now' => true,
                'paid_total' => 105,
                'items' => [['product_id' => $this->product->id, 'quantity' => 10, 'unit_cost' => 10]],
            ])->assertSessionHasNoErrors();

            $this->actingAs($admin)->post(route('sales.store'), [
                'customer_id' => $customer->id,
                'warehouse_id' => $this->warehouse->id,
                'sale_date' => today()->toDateString(),
                'channel' => 'invoice',
                'paid_total' => 0,
                'items' => [['product_id' => $this->product->id, 'quantity' => 2, 'unit_price' => 25]],
            ])->assertSessionHasNoErrors();
        }

        $this->assertSame(3, Purchase::count());
        $this->assertSame(3, Sale::count());

        foreach (['journal_entries', 'purchases', 'sales', 'payments'] as $table) {
            $total = DB::table($table)->count();
            $distinct = DB::table($table)->distinct()->count('reference');

            $this->assertSame($distinct, $total, "Duplicate references found in {$table}.");
        }
    }

    public function test_numbering_continues_correctly_past_the_padded_width(): void
    {
        JournalEntry::create([
            'reference' => 'JV-999999',
            'entry_date' => today(),
            'narration' => 'Last padded number',
            'is_manual' => true,
        ]);

        $next = Sequence::next('journal_entries', 'JV');
        $this->assertSame('JV-1000000', $next);

        JournalEntry::create([
            'reference' => $next,
            'entry_date' => today(),
            'narration' => 'Beyond the padding',
            'is_manual' => true,
        ]);

        // Plain string ordering would pick JV-999999 again here.
        $this->assertSame('JV-1000001', Sequence::next('journal_entries', 'JV'));
    }

    public function test_prefixes_sharing_a_table_are_numbered_independently(): void
    {
        DB::table('payments')->insert([
            ['reference' => 'RCP-002898', 'direction' => 'in', 'method' => 'cash', 'amount' => 1, 'paid_at' => today(), 'created_at' => now(), 'updated_at' => now()],
            ['reference' => 'PAY-000201', 'direction' => 'out', 'method' => 'cash', 'amount' => 1, 'paid_at' => today(), 'created_at' => now(), 'updated_at' => now()],
        ]);

        // RCP and PAY live in the same table but must not share a counter.
        $this->assertSame('RCP-002899', Sequence::next('payments', 'RCP'));
        $this->assertSame('PAY-000202', Sequence::next('payments', 'PAY'));
    }

    public function test_the_first_reference_of_a_prefix_starts_at_one(): void
    {
        $this->assertSame('JV-000001', Sequence::next('journal_entries', 'JV'));
        $this->assertSame('PO-000001', Sequence::next('purchases', 'PO'));
    }
}
