<?php

namespace Tests\Feature\Modules;

use App\Models\Customer;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\Sale;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Warehouse;
use App\Support\Permissions;
use Database\Seeders\ChartOfAccountsSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The transactional heart: purchases and sales must move stock and leave the
 * ledger balanced, and reversing them must undo both.
 */
class DocumentFlowTest extends TestCase
{
    use RefreshDatabase;

    private Warehouse $warehouse;

    private Product $product;

    private Supplier $supplier;

    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
        $this->seed(ChartOfAccountsSeeder::class);

        $this->warehouse = Warehouse::create([
            'name' => 'Main', 'code' => 'WH-1', 'is_active' => true,
        ]);

        $this->product = Product::create([
            'sku' => 'SKU-1', 'name' => 'Widget', 'tracking_type' => 'none',
            'cost_price' => 10, 'selling_price' => 25, 'reorder_level' => 5,
            'is_active' => true,
        ]);

        $this->supplier = Supplier::create(['name' => 'Acme Supply', 'is_active' => true]);
        $this->customer = Customer::create(['name' => 'Jane Buyer', 'is_active' => true]);
    }

    private function admin(): User
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole(Permissions::ADMIN);

        return $user;
    }

    private function onHand(): float
    {
        return (float) DB::table('product_stocks')
            ->where('product_id', $this->product->id)
            ->where('warehouse_id', $this->warehouse->id)
            ->sum('quantity');
    }

    private function assertLedgerBalanced(): void
    {
        $debit = (float) DB::table('journal_lines')->sum('debit');
        $credit = (float) DB::table('journal_lines')->sum('credit');

        $this->assertEqualsWithDelta($debit, $credit, 0.01, 'The ledger is out of balance.');

        $unbalanced = DB::select(
            'SELECT journal_entry_id FROM journal_lines GROUP BY journal_entry_id HAVING ABS(SUM(debit) - SUM(credit)) > 0.01'
        );

        $this->assertCount(0, $unbalanced, 'An individual journal entry is out of balance.');
    }

    private function createPurchase(int $qty = 100, float $cost = 12.0): Purchase
    {
        $this->actingAs($this->admin())->post(route('purchases.store'), [
            'supplier_id' => $this->supplier->id,
            'warehouse_id' => $this->warehouse->id,
            'purchase_date' => today()->toDateString(),
            'receive_now' => true,
            'paid_total' => 0,
            'items' => [
                ['product_id' => $this->product->id, 'quantity' => $qty, 'unit_cost' => $cost],
            ],
        ])->assertRedirect();

        return Purchase::latest('id')->firstOrFail();
    }

    public function test_receiving_a_purchase_adds_stock_and_posts_a_balanced_entry(): void
    {
        $this->assertSame(0.0, $this->onHand());

        $purchase = $this->createPurchase(qty: 100, cost: 12.0);

        $this->assertSame('received', $purchase->status);
        $this->assertSame(100.0, $this->onHand());

        // 100 x 12 = 1200 subtotal, 5% tax = 60, total 1260.
        $this->assertEqualsWithDelta(1200.0, (float) $purchase->subtotal, 0.01);
        $this->assertEqualsWithDelta(1260.0, (float) $purchase->grand_total, 0.01);

        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $this->product->id,
            'type' => 'purchase',
        ]);

        $this->assertLedgerBalanced();
    }

    public function test_a_purchase_saved_as_an_order_does_not_move_stock_until_received(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('purchases.store'), [
            'supplier_id' => $this->supplier->id,
            'warehouse_id' => $this->warehouse->id,
            'purchase_date' => today()->toDateString(),
            'receive_now' => false,
            'items' => [
                ['product_id' => $this->product->id, 'quantity' => 40, 'unit_cost' => 10],
            ],
        ])->assertRedirect();

        $purchase = Purchase::latest('id')->firstOrFail();

        $this->assertSame('ordered', $purchase->status);
        $this->assertSame(0.0, $this->onHand());

        $this->actingAs($admin)
            ->post(route('purchases.receive', $purchase))
            ->assertRedirect();

        $this->assertSame('received', $purchase->fresh()->status);
        $this->assertSame(40.0, $this->onHand());
        $this->assertLedgerBalanced();
    }

    public function test_a_purchase_cannot_be_received_twice(): void
    {
        $purchase = $this->createPurchase();

        $this->actingAs($this->admin())
            ->post(route('purchases.receive', $purchase))
            ->assertSessionHasErrors('record');

        $this->assertSame(100.0, $this->onHand());
    }

    public function test_completing_a_sale_issues_stock_and_posts_revenue_and_cost(): void
    {
        $this->createPurchase(qty: 100, cost: 12.0);

        $this->actingAs($this->admin())->post(route('sales.store'), [
            'customer_id' => $this->customer->id,
            'warehouse_id' => $this->warehouse->id,
            'sale_date' => today()->toDateString(),
            'channel' => 'invoice',
            'paid_total' => 0,
            'items' => [
                ['product_id' => $this->product->id, 'quantity' => 10, 'unit_price' => 25],
            ],
        ])->assertRedirect();

        $sale = Sale::latest('id')->firstOrFail();

        $this->assertSame(90.0, $this->onHand());

        // Cost is the weighted average at the time of issue, which is 12.
        $this->assertEqualsWithDelta(120.0, (float) $sale->cost_total, 0.01);
        $this->assertEqualsWithDelta(250.0, (float) $sale->subtotal, 0.01);

        // Two entries: the revenue side and the cost of sale.
        $this->assertSame(2, DB::table('journal_entries')
            ->where('source_type', Sale::class)
            ->where('source_id', $sale->id)
            ->count());

        $this->assertLedgerBalanced();
    }

    public function test_a_sale_is_refused_when_there_is_not_enough_stock(): void
    {
        $this->createPurchase(qty: 5, cost: 10.0);

        $this->actingAs($this->admin())->post(route('sales.store'), [
            'warehouse_id' => $this->warehouse->id,
            'sale_date' => today()->toDateString(),
            'channel' => 'pos',
            'items' => [
                ['product_id' => $this->product->id, 'quantity' => 50, 'unit_price' => 25],
            ],
        ])->assertSessionHasErrors('items');

        // The whole thing rolls back: no sale, and the stock is untouched.
        $this->assertSame(0, Sale::count());
        $this->assertSame(5.0, $this->onHand());
        $this->assertLedgerBalanced();
    }

    public function test_deleting_a_sale_returns_the_stock_and_unwinds_the_postings(): void
    {
        $this->createPurchase(qty: 100, cost: 12.0);

        $admin = $this->admin();

        $this->actingAs($admin)->post(route('sales.store'), [
            'warehouse_id' => $this->warehouse->id,
            'sale_date' => today()->toDateString(),
            'channel' => 'pos',
            'paid_total' => 0,
            'items' => [
                ['product_id' => $this->product->id, 'quantity' => 30, 'unit_price' => 25],
            ],
        ]);

        $sale = Sale::latest('id')->firstOrFail();
        $this->assertSame(70.0, $this->onHand());

        $this->actingAs($admin)
            ->delete(route('sales.destroy', $sale))
            ->assertRedirect(route('sales.index'));

        $this->assertSame(100.0, $this->onHand());
        $this->assertSame(0, Sale::count());
        $this->assertSame(0, DB::table('journal_entries')->where('source_type', Sale::class)->count());
        $this->assertLedgerBalanced();
    }

    public function test_paying_at_creation_time_is_counted_once_not_twice(): void
    {
        // The document used to be created carrying the paid amount and then
        // have the same amount added again by the payment record.
        $this->actingAs($this->admin())->post(route('purchases.store'), [
            'supplier_id' => $this->supplier->id,
            'warehouse_id' => $this->warehouse->id,
            'purchase_date' => today()->toDateString(),
            'receive_now' => true,
            'paid_total' => 105,
            'items' => [
                ['product_id' => $this->product->id, 'quantity' => 10, 'unit_cost' => 10],
            ],
        ])->assertRedirect();

        $purchase = Purchase::latest('id')->firstOrFail();

        $this->assertEqualsWithDelta(105.0, (float) $purchase->grand_total, 0.01);
        $this->assertEqualsWithDelta(105.0, (float) $purchase->paid_total, 0.01);
        $this->assertSame(1, $purchase->payments()->count());
        $this->assertLedgerBalanced();
    }

    public function test_a_sale_paid_at_the_counter_is_counted_once(): void
    {
        $this->createPurchase(qty: 100, cost: 10.0);

        $this->actingAs($this->admin())->post(route('sales.store'), [
            'warehouse_id' => $this->warehouse->id,
            'sale_date' => today()->toDateString(),
            'channel' => 'pos',
            'paid_total' => 262.50, // 10 x 25 = 250 + 5% tax
            'items' => [
                ['product_id' => $this->product->id, 'quantity' => 10, 'unit_price' => 25],
            ],
        ])->assertRedirect();

        $sale = Sale::latest('id')->firstOrFail();

        $this->assertEqualsWithDelta(262.50, (float) $sale->grand_total, 0.01);
        $this->assertEqualsWithDelta(262.50, (float) $sale->paid_total, 0.01);
        $this->assertSame(1, $sale->payments()->count());
        $this->assertLedgerBalanced();
    }

    public function test_a_partial_payment_at_creation_leaves_the_rest_outstanding(): void
    {
        $this->actingAs($this->admin())->post(route('purchases.store'), [
            'supplier_id' => $this->supplier->id,
            'warehouse_id' => $this->warehouse->id,
            'purchase_date' => today()->toDateString(),
            'receive_now' => true,
            'paid_total' => 50,
            'items' => [
                ['product_id' => $this->product->id, 'quantity' => 10, 'unit_cost' => 10],
            ],
        ])->assertRedirect();

        $purchase = Purchase::latest('id')->firstOrFail();

        $this->assertEqualsWithDelta(50.0, (float) $purchase->paid_total, 0.01);
        $this->assertEqualsWithDelta(55.0, (float) $purchase->grand_total - (float) $purchase->paid_total, 0.01);
    }

    public function test_recording_a_payment_moves_the_balance_and_stays_balanced(): void
    {
        $purchase = $this->createPurchase(qty: 10, cost: 10.0); // total 105.00

        $this->actingAs($this->admin())->post(route('payments.store'), [
            'payable_type' => 'purchase',
            'payable_id' => $purchase->id,
            'amount' => 105.00,
            'method' => 'bank',
            'paid_at' => today()->toDateString(),
        ])->assertRedirect();

        $this->assertEqualsWithDelta(105.0, (float) $purchase->fresh()->paid_total, 0.01);
        $this->assertLedgerBalanced();
    }

    public function test_a_payment_larger_than_the_outstanding_amount_is_refused(): void
    {
        $purchase = $this->createPurchase(qty: 10, cost: 10.0);

        $this->actingAs($this->admin())->post(route('payments.store'), [
            'payable_type' => 'purchase',
            'payable_id' => $purchase->id,
            'amount' => 10_000,
            'method' => 'cash',
            'paid_at' => today()->toDateString(),
        ])->assertSessionHasErrors('amount');

        $this->assertEqualsWithDelta(0.0, (float) $purchase->fresh()->paid_total, 0.01);
    }

    public function test_weighted_average_cost_blends_receipts_at_different_prices(): void
    {
        $this->createPurchase(qty: 100, cost: 10.0);
        $this->createPurchase(qty: 100, cost: 20.0);

        // (100 x 10 + 100 x 20) / 200 = 15
        $this->assertEqualsWithDelta(15.0, (float) $this->product->fresh()->cost_price, 0.001);
    }

    public function test_a_stock_adjustment_moves_quantity_and_posts_a_write_off(): void
    {
        $this->createPurchase(qty: 50, cost: 10.0);

        $this->actingAs($this->admin())->post(route('stock.adjust'), [
            'product_id' => $this->product->id,
            'warehouse_id' => $this->warehouse->id,
            'quantity' => -5,
            'note' => 'Damaged in transit',
        ])->assertRedirect();

        $this->assertSame(45.0, $this->onHand());
        $this->assertLedgerBalanced();
    }

    public function test_sales_staff_cannot_create_purchases(): void
    {
        $sales = User::factory()->create(['is_active' => true]);
        $sales->assignRole(Permissions::SALES);

        $this->actingAs($sales)
            ->get(route('purchases.create'))
            ->assertForbidden();
    }
}
