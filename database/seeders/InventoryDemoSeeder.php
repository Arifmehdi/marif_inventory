<?php

namespace Database\Seeders;

use App\Models\Account;
use App\Models\User;
use App\Support\Permissions;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Builds ninety days of trading history so every dashboard has something real
 * to show: stock across warehouses, batches nearing expiry, serial units,
 * invoices, purchases, payments, expenses and the journal entries behind them.
 *
 * Uses bulk inserts throughout — row-by-row Eloquent saves are far too slow
 * for the volume involved.
 */
class InventoryDemoSeeder extends Seeder
{
    private const DAYS = 90;

    /** @var array<string, int> */
    private array $accounts = [];

    /**
     * One running number per prefix. A single shared counter would leave
     * PO, JV and RCP numbers interleaved and unrelated to their own tables.
     *
     * @var array<string, int>
     */
    private array $sequences = [];

    public function run(): void
    {
        mt_srand(20260820); // stable-ish demo data between runs

        $this->accounts = Account::pluck('id', 'code')->all();

        $warehouses = $this->seedWarehouses();
        [$categories, $brands, $units] = $this->seedTaxonomy();
        $products = $this->seedProducts($categories, $brands, $units);
        $suppliers = $this->seedSuppliers();
        $customers = $this->seedCustomers();

        $staff = $this->staffIds();

        $this->seedPurchases($products, $warehouses, $suppliers, $staff);
        $this->seedBatchesAndSerials($products, $warehouses);
        $this->seedSales($products, $warehouses, $customers, $staff);
        $this->seedExpenses($staff);
        $this->seedTransfers($products, $warehouses, $staff);
    }

    private function reference(string $prefix): string
    {
        $next = ($this->sequences[$prefix] ?? 0) + 1;
        $this->sequences[$prefix] = $next;

        return sprintf('%s-%06d', $prefix, $next);
    }

    private function day(int $daysAgo): Carbon
    {
        return Carbon::today()->subDays($daysAgo);
    }

    /** @return array<string, int> */
    private function staffIds(): array
    {
        return [
            'manager' => User::role(Permissions::MANAGER)->value('id'),
            'storekeeper' => User::role(Permissions::STOREKEEPER)->value('id'),
            'sales' => User::role(Permissions::SALES)->value('id'),
            'accountant' => User::role(Permissions::ACCOUNTANT)->value('id'),
        ];
    }

    /** @return array<int, int> */
    private function seedWarehouses(): array
    {
        $rows = [
            ['name' => 'Main Warehouse', 'code' => 'WH-MAIN', 'address' => 'Industrial Area, Block C'],
            ['name' => 'Downtown Store', 'code' => 'WH-DOWN', 'address' => '14 Market Street'],
            ['name' => 'Overflow Depot', 'code' => 'WH-OVER', 'address' => 'Ring Road South'],
        ];

        foreach ($rows as &$row) {
            $row += ['is_active' => true, 'created_at' => now(), 'updated_at' => now()];
        }

        DB::table('warehouses')->insert($rows);

        return DB::table('warehouses')->orderBy('id')->pluck('id')->map(fn ($id): int => (int) $id)->all();
    }

    /** @return array{0: array<int, int>, 1: array<int, int>, 2: array<int, int>} */
    private function seedTaxonomy(): array
    {
        $categories = ['Beverages', 'Snacks', 'Dairy', 'Household', 'Personal Care', 'Electronics', 'Stationery', 'Frozen'];
        $brands = ['Acme', 'Northwind', 'Globex', 'Initech', 'Umbrella', 'Soylent', 'Vandelay', 'Wonka'];
        $units = [['Piece', 'pc'], ['Box', 'box'], ['Kilogram', 'kg'], ['Litre', 'L'], ['Pack', 'pk']];

        DB::table('categories')->insert(array_map(fn ($n) => [
            'name' => $n, 'slug' => Str::slug($n), 'created_at' => now(), 'updated_at' => now(),
        ], $categories));

        DB::table('brands')->insert(array_map(fn ($n) => [
            'name' => $n, 'slug' => Str::slug($n), 'created_at' => now(), 'updated_at' => now(),
        ], $brands));

        DB::table('units')->insert(array_map(fn ($u) => [
            'name' => $u[0], 'short_name' => $u[1], 'created_at' => now(), 'updated_at' => now(),
        ], $units));

        return [
            DB::table('categories')->orderBy('id')->pluck('id')->map(fn ($id): int => (int) $id)->all(),
            DB::table('brands')->orderBy('id')->pluck('id')->map(fn ($id): int => (int) $id)->all(),
            DB::table('units')->orderBy('id')->pluck('id')->map(fn ($id): int => (int) $id)->all(),
        ];
    }

    /**
     * @param  array<int, int>  $categories
     * @param  array<int, int>  $brands
     * @param  array<int, int>  $units
     * @return array<int, array<string, mixed>>
     */
    private function seedProducts(array $categories, array $brands, array $units): array
    {
        $nouns = [
            'Orange Juice', 'Sparkling Water', 'Cola Bottle', 'Energy Drink', 'Iced Coffee',
            'Potato Crisps', 'Salted Peanuts', 'Chocolate Bar', 'Biscuit Pack', 'Trail Mix',
            'Whole Milk', 'Greek Yoghurt', 'Cheddar Block', 'Salted Butter', 'Cream Cheese',
            'Dish Soap', 'Laundry Powder', 'Bleach Bottle', 'Paper Towels', 'Bin Liners',
            'Shampoo', 'Hand Soap', 'Toothpaste', 'Razor Pack', 'Body Lotion',
            'USB-C Cable', 'Power Bank', 'Bluetooth Mouse', 'Desk Lamp', 'HDMI Cable',
            'Notebook A5', 'Ballpoint Pens', 'Sticky Notes', 'Stapler', 'File Folders',
            'Frozen Peas', 'Ice Cream Tub', 'Frozen Pizza', 'Fish Fingers', 'Berry Mix',
        ];

        $rows = [];
        foreach ($nouns as $i => $name) {
            $categoryIndex = intdiv($i, 5);
            $cost = mt_rand(120, 4800) / 10;
            $margin = mt_rand(118, 165) / 100;

            // A slice of the catalogue is traced more tightly: perishables by
            // batch, electronics by serial number.
            $tracking = match (true) {
                $categoryIndex === 2 || $categoryIndex === 7 => 'batch',
                $categoryIndex === 5 => 'serial',
                default => 'none',
            };

            $rows[] = [
                'sku' => 'SKU-'.str_pad((string) ($i + 1), 4, '0', STR_PAD_LEFT),
                'barcode' => (string) (8900000000000 + $i * 7717),
                'name' => $name,
                'category_id' => $categories[$categoryIndex] ?? $categories[0],
                'brand_id' => $brands[$i % count($brands)],
                'unit_id' => $units[$i % count($units)],
                'tracking_type' => $tracking,
                'cost_price' => $cost,
                'selling_price' => round($cost * $margin, 2),
                'reorder_level' => mt_rand(5, 40),
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }

        DB::table('products')->insert($rows);

        return DB::table('products')
            ->select('id', 'cost_price', 'selling_price', 'tracking_type', 'name')
            ->get()
            ->map(fn ($p) => (array) $p)
            ->all();
    }

    /** @return array<int, int> */
    private function seedSuppliers(): array
    {
        $names = [
            ['Metro Wholesale', 'Metro Trading Ltd'],
            ['Harbour Imports', 'Harbour Imports PLC'],
            ['Sunrise Distributors', 'Sunrise Dist. Co.'],
            ['Blue Ridge Supply', 'Blue Ridge Supply Inc'],
            ['Delta Foods', 'Delta Foods Ltd'],
            ['Peak Electronics', 'Peak Electronics BV'],
            ['Riverside Paper', 'Riverside Paper Co.'],
            ['Crown Household', 'Crown Household Ltd'],
        ];

        $rows = [];
        foreach ($names as $i => [$name, $company]) {
            $rows[] = [
                'name' => $name,
                'company' => $company,
                'email' => Str::slug($name, '.').'@example.test',
                'phone' => '+8801'.mt_rand(300000000, 999999999),
                'address' => mt_rand(1, 200).' Trade Avenue',
                'opening_balance' => 0,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }

        DB::table('suppliers')->insert($rows);

        return DB::table('suppliers')->orderBy('id')->pluck('id')->map(fn ($id): int => (int) $id)->all();
    }

    /** @return array<int, int> */
    private function seedCustomers(): array
    {
        $first = ['Aisha', 'Rahul', 'Maria', 'Tomas', 'Nadia', 'Kenji', 'Farah', 'Omar', 'Lena', 'Dmitri', 'Priya', 'Yusuf'];
        $last = ['Rahman', 'Silva', 'Okafor', 'Novak', 'Haddad', 'Tanaka', 'Iqbal', 'Mensah'];

        $rows = [];
        for ($i = 0; $i < 24; $i++) {
            $name = $first[$i % count($first)].' '.$last[$i % count($last)];
            $rows[] = [
                'name' => $name,
                'company' => $i % 3 === 0 ? $last[$i % count($last)].' Retail' : null,
                'email' => Str::slug($name, '.').$i.'@example.test',
                'phone' => '+8801'.mt_rand(300000000, 999999999),
                'address' => mt_rand(1, 400).' High Street',
                'credit_limit' => $i % 3 === 0 ? mt_rand(20, 120) * 1000 : 0,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }

        DB::table('customers')->insert($rows);

        return DB::table('customers')->orderBy('id')->pluck('id')->map(fn ($id): int => (int) $id)->all();
    }

    /**
     * Purchases build the opening stock and keep topping it up across the
     * period, so warehouses have believable quantities and costs.
     *
     * @param  array<int, array<string, mixed>>  $products
     * @param  array<int, int>  $warehouses
     * @param  array<int, int>  $suppliers
     * @param  array<string, int>  $staff
     */
    private function seedPurchases(array $products, array $warehouses, array $suppliers, array $staff): void
    {
        $purchases = [];
        $items = [];
        $movements = [];
        $payments = [];
        $journals = [];
        $journalLines = [];
        $stock = [];

        $purchaseId = 0;
        $journalId = 0;

        for ($n = 0; $n < 70; $n++) {
            // Weighted toward the start so stock exists before the sales run.
            $daysAgo = $n < 12 ? self::DAYS : mt_rand(0, self::DAYS - 1);
            $date = $this->day($daysAgo);
            $warehouseId = $warehouses[$n % count($warehouses)];
            $purchaseId++;

            $lineCount = mt_rand(2, 6);
            $picked = (array) array_rand($products, $lineCount);
            $subtotal = 0;

            foreach ($picked as $index) {
                $product = $products[$index];
                $qty = mt_rand(20, 140);
                $unitCost = round((float) $product['cost_price'] * (mt_rand(94, 106) / 100), 4);
                $lineTotal = round($qty * $unitCost, 2);
                $subtotal += $lineTotal;

                $key = $product['id'].':'.$warehouseId;
                $stock[$key] = ($stock[$key] ?? 0) + $qty;

                $items[] = [
                    'purchase_id' => $purchaseId,
                    'product_id' => $product['id'],
                    'quantity' => $qty,
                    'unit_cost' => $unitCost,
                    'line_total' => $lineTotal,
                    'batch_number' => $product['tracking_type'] === 'batch'
                        ? 'B'.$date->format('ymd').'-'.$product['id']
                        : null,
                    'expiry_date' => $product['tracking_type'] === 'batch'
                        ? $date->copy()->addDays(mt_rand(20, 240))->toDateString()
                        : null,
                    'created_at' => now(),
                    'updated_at' => now(),
                ];

                $movements[] = [
                    'product_id' => $product['id'],
                    'warehouse_id' => $warehouseId,
                    'batch_id' => null,
                    'user_id' => $staff['storekeeper'],
                    'type' => $daysAgo === self::DAYS ? 'opening' : 'purchase',
                    'quantity' => $qty,
                    'unit_cost' => $unitCost,
                    'balance_after' => $stock[$key],
                    'source_type' => 'App\\Models\\Purchase',
                    'source_id' => $purchaseId,
                    'note' => null,
                    'moved_at' => $date->copy()->addHours(mt_rand(8, 17)),
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
            }

            $tax = round($subtotal * 0.05, 2);
            $grand = round($subtotal + $tax, 2);

            // Most bills are settled; a handful stay open to drive the payables
            // figure on the accountant dashboard.
            $paid = match (true) {
                $n % 9 === 0 => 0.0,
                $n % 7 === 0 => round($grand * 0.5, 2),
                default => $grand,
            };

            $purchases[] = [
                'id' => $purchaseId,
                'reference' => $this->reference('PO'),
                'supplier_id' => $suppliers[$n % count($suppliers)],
                'warehouse_id' => $warehouseId,
                'user_id' => $staff['storekeeper'],
                'status' => 'received',
                'purchase_date' => $date->toDateString(),
                'subtotal' => $subtotal,
                'tax_total' => $tax,
                'discount_total' => 0,
                'grand_total' => $grand,
                'paid_total' => $paid,
                'note' => null,
                'created_at' => $date,
                'updated_at' => $date,
            ];

            if ($paid > 0) {
                $payments[] = [
                    'reference' => $this->reference('PAY'),
                    'direction' => 'out',
                    'method' => $n % 2 === 0 ? 'bank' : 'cash',
                    'amount' => $paid,
                    'paid_at' => $date->toDateString(),
                    'user_id' => $staff['accountant'],
                    'payable_type' => 'App\\Models\\Purchase',
                    'payable_id' => $purchaseId,
                    'note' => null,
                    'created_at' => $date,
                    'updated_at' => $date,
                ];
            }

            // Dr Inventory + Dr Tax, Cr Payables — the standard purchase entry.
            $journalId++;
            $journals[] = [
                'id' => $journalId,
                'reference' => $this->reference('JV'),
                'entry_date' => $date->toDateString(),
                'narration' => 'Goods received against purchase',
                'user_id' => $staff['accountant'],
                'source_type' => 'App\\Models\\Purchase',
                'source_id' => $purchaseId,
                'is_manual' => false,
                'created_at' => $date,
                'updated_at' => $date,
            ];
            $journalLines[] = $this->line($journalId, '1200', $subtotal, 0);
            $journalLines[] = $this->line($journalId, '2200', $tax, 0);
            $journalLines[] = $this->line($journalId, '2100', 0, $grand);
        }

        $this->chunkInsert('purchases', $purchases);
        $this->chunkInsert('purchase_items', $items);
        $this->chunkInsert('stock_movements', $movements);
        $this->chunkInsert('payments', $payments);
        $this->chunkInsert('journal_entries', $journals);
        $this->chunkInsert('journal_lines', $journalLines);

        $rows = [];
        foreach ($stock as $key => $qty) {
            [$productId, $warehouseId] = explode(':', $key);
            $rows[] = [
                'product_id' => (int) $productId,
                'warehouse_id' => (int) $warehouseId,
                'quantity' => $qty,
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }
        $this->chunkInsert('product_stocks', $rows);
    }

    /**
     * @param  array<int, array<string, mixed>>  $products
     * @param  array<int, int>  $warehouses
     */
    private function seedBatchesAndSerials(array $products, array $warehouses): void
    {
        $batches = [];
        $serials = [];

        foreach ($products as $product) {
            if ($product['tracking_type'] === 'batch') {
                foreach ($warehouses as $wi => $warehouseId) {
                    for ($b = 0; $b < 2; $b++) {
                        // A deliberate spread: some already expired, some inside
                        // the 30-day warning window, most healthy.
                        $offset = match (($wi + $b) % 4) {
                            0 => mt_rand(-20, -1),
                            1 => mt_rand(3, 28),
                            default => mt_rand(60, 300),
                        };

                        $batches[] = [
                            'product_id' => $product['id'],
                            'warehouse_id' => $warehouseId,
                            'batch_number' => 'B'.$product['id'].'-'.$wi.$b,
                            'expiry_date' => Carbon::today()->addDays($offset)->toDateString(),
                            'quantity' => mt_rand(10, 90),
                            'unit_cost' => $product['cost_price'],
                            'created_at' => now(),
                            'updated_at' => now(),
                        ];
                    }
                }
            }

            if ($product['tracking_type'] === 'serial') {
                for ($s = 0; $s < 12; $s++) {
                    $sold = $s % 4 === 0;
                    $serials[] = [
                        'product_id' => $product['id'],
                        'warehouse_id' => $warehouses[$s % count($warehouses)],
                        'serial_number' => 'SN-'.$product['id'].'-'.str_pad((string) $s, 4, '0', STR_PAD_LEFT),
                        'status' => $sold ? 'sold' : 'in_stock',
                        'unit_cost' => $product['cost_price'],
                        'created_at' => now(),
                        'updated_at' => now(),
                    ];
                }
            }
        }

        $this->chunkInsert('batches', $batches);
        $this->chunkInsert('serial_units', $serials);
    }

    /**
     * @param  array<int, array<string, mixed>>  $products
     * @param  array<int, int>  $warehouses
     * @param  array<int, int>  $customers
     * @param  array<string, int>  $staff
     */
    private function seedSales(array $products, array $warehouses, array $customers, array $staff): void
    {
        $sales = [];
        $items = [];
        $movements = [];
        $payments = [];
        $journals = [];
        $journalLines = [];

        $saleId = 0;
        $journalId = DB::table('journal_entries')->max('id') ?? 0;

        for ($daysAgo = self::DAYS - 1; $daysAgo >= 0; $daysAgo--) {
            $date = $this->day($daysAgo);

            // Weekends are busier, and the recent weeks trend slightly upward.
            $isWeekend = in_array($date->dayOfWeek, [Carbon::FRIDAY, Carbon::SATURDAY], true);
            $base = $isWeekend ? mt_rand(7, 12) : mt_rand(3, 8);
            $growth = (int) round((self::DAYS - $daysAgo) / 45);
            $count = max(1, $base + $growth);

            for ($s = 0; $s < $count; $s++) {
                $saleId++;
                $warehouseId = $warehouses[$s % count($warehouses)];
                $isPos = $s % 3 !== 0;

                $lineCount = mt_rand(1, 5);
                $picked = (array) array_rand($products, $lineCount);
                $subtotal = 0;
                $costTotal = 0;

                foreach ($picked as $index) {
                    $product = $products[$index];
                    $qty = mt_rand(1, 12);
                    $price = round((float) $product['selling_price'] * (mt_rand(97, 104) / 100), 4);
                    $cost = (float) $product['cost_price'];
                    $lineTotal = round($qty * $price, 2);

                    $subtotal += $lineTotal;
                    $costTotal += round($qty * $cost, 2);

                    $items[] = [
                        'sale_id' => $saleId,
                        'product_id' => $product['id'],
                        'quantity' => $qty,
                        'unit_price' => $price,
                        'unit_cost' => $cost,
                        'line_total' => $lineTotal,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ];

                    $movements[] = [
                        'product_id' => $product['id'],
                        'warehouse_id' => $warehouseId,
                        'batch_id' => null,
                        'user_id' => $staff['sales'],
                        'type' => 'sale',
                        'quantity' => -$qty,
                        'unit_cost' => $cost,
                        'balance_after' => 0,
                        'source_type' => 'App\\Models\\Sale',
                        'source_id' => $saleId,
                        'note' => null,
                        'moved_at' => $date->copy()->addHours(mt_rand(9, 20)),
                        'created_at' => now(),
                        'updated_at' => now(),
                    ];
                }

                $discount = $s % 11 === 0 ? round($subtotal * 0.05, 2) : 0;
                $tax = round(($subtotal - $discount) * 0.05, 2);
                $grand = round($subtotal - $discount + $tax, 2);

                // Counter sales are paid immediately; invoices sometimes are not.
                $paid = $isPos ? $grand : (match (true) {
                    $s % 8 === 0 => 0.0,
                    $s % 5 === 0 => round($grand * 0.6, 2),
                    default => $grand,
                });

                $sales[] = [
                    'id' => $saleId,
                    'reference' => $this->reference($isPos ? 'POS' : 'INV'),
                    'customer_id' => $isPos && $s % 2 === 0 ? null : $customers[$saleId % count($customers)],
                    'warehouse_id' => $warehouseId,
                    'user_id' => $staff['sales'],
                    'status' => 'completed',
                    'channel' => $isPos ? 'pos' : 'invoice',
                    'sale_date' => $date->toDateString(),
                    'subtotal' => $subtotal,
                    'tax_total' => $tax,
                    'discount_total' => $discount,
                    'grand_total' => $grand,
                    'paid_total' => $paid,
                    'cost_total' => $costTotal,
                    'note' => null,
                    'created_at' => $date,
                    'updated_at' => $date,
                ];

                if ($paid > 0) {
                    $payments[] = [
                        'reference' => $this->reference('RCP'),
                        'direction' => 'in',
                        'method' => $isPos ? 'cash' : ($s % 2 === 0 ? 'bank' : 'card'),
                        'amount' => $paid,
                        'paid_at' => $date->toDateString(),
                        'user_id' => $staff['sales'],
                        'payable_type' => 'App\\Models\\Sale',
                        'payable_id' => $saleId,
                        'note' => null,
                        'created_at' => $date,
                        'updated_at' => $date,
                    ];
                }

                // Two entries per sale: the revenue side and the cost of sale.
                $journalId++;
                $journals[] = [
                    'id' => $journalId,
                    'reference' => $this->reference('JV'),
                    'entry_date' => $date->toDateString(),
                    'narration' => 'Sale '.($isPos ? 'at counter' : 'on invoice'),
                    'user_id' => $staff['accountant'],
                    'source_type' => 'App\\Models\\Sale',
                    'source_id' => $saleId,
                    'is_manual' => false,
                    'created_at' => $date,
                    'updated_at' => $date,
                ];
                $journalLines[] = $this->line($journalId, $paid >= $grand ? '1010' : '1100', $grand, 0);
                $journalLines[] = $this->line($journalId, '4100', 0, round($subtotal - $discount, 2));
                $journalLines[] = $this->line($journalId, '2200', 0, $tax);

                $journalId++;
                $journals[] = [
                    'id' => $journalId,
                    'reference' => $this->reference('JV'),
                    'entry_date' => $date->toDateString(),
                    'narration' => 'Cost of goods sold',
                    'user_id' => $staff['accountant'],
                    'source_type' => 'App\\Models\\Sale',
                    'source_id' => $saleId,
                    'is_manual' => false,
                    'created_at' => $date,
                    'updated_at' => $date,
                ];
                $journalLines[] = $this->line($journalId, '5100', $costTotal, 0);
                $journalLines[] = $this->line($journalId, '1200', 0, $costTotal);
            }
        }

        $this->chunkInsert('sales', $sales);
        $this->chunkInsert('sale_items', $items);
        $this->chunkInsert('stock_movements', $movements);
        $this->chunkInsert('payments', $payments);
        $this->chunkInsert('journal_entries', $journals);
        $this->chunkInsert('journal_lines', $journalLines);

        $this->applySalesToStock();
    }

    /**
     * Deduct everything sold from the running stock figures so the on-hand
     * quantities agree with the movement history.
     */
    private function applySalesToStock(): void
    {
        $sold = DB::table('sale_items')
            ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->groupBy('sale_items.product_id', 'sales.warehouse_id')
            ->selectRaw('sale_items.product_id, sales.warehouse_id, SUM(sale_items.quantity) as qty')
            ->get();

        foreach ($sold as $row) {
            DB::table('product_stocks')
                ->where('product_id', $row->product_id)
                ->where('warehouse_id', $row->warehouse_id)
                ->decrement('quantity', (float) $row->qty);
        }

        // Nothing should end up negative in a demo data set.
        DB::table('product_stocks')->where('quantity', '<', 0)->update(['quantity' => 0]);
    }

    /** @param array<string, int> $staff */
    private function seedExpenses(array $staff): void
    {
        $categories = ['Rent', 'Utilities', 'Salaries', 'Transport', 'Marketing', 'Repairs', 'Office Supplies'];

        DB::table('expense_categories')->insert(array_map(fn ($n) => [
            'name' => $n, 'created_at' => now(), 'updated_at' => now(),
        ], $categories));

        $categoryIds = DB::table('expense_categories')->pluck('id', 'name')->all();
        $accountFor = [
            'Rent' => '5300',
            'Utilities' => '5400',
            'Salaries' => '5200',
            'Transport' => '5500',
            'Marketing' => '5700',
            'Repairs' => '5700',
            'Office Supplies' => '5700',
        ];

        $expenses = [];
        $journals = [];
        $journalLines = [];
        $journalId = DB::table('journal_entries')->max('id') ?? 0;

        for ($n = 0; $n < 80; $n++) {
            $date = $this->day(mt_rand(0, self::DAYS - 1));
            $name = $categories[$n % count($categories)];
            $amount = match ($name) {
                'Rent' => 45000,
                'Salaries' => mt_rand(60, 120) * 1000,
                default => mt_rand(15, 260) * 100,
            };

            $expenses[] = [
                'reference' => $this->reference('EXP'),
                'expense_category_id' => $categoryIds[$name],
                'user_id' => $staff['accountant'],
                'amount' => $amount,
                'spent_at' => $date->toDateString(),
                'note' => $name.' for '.$date->format('F Y'),
                'created_at' => $date,
                'updated_at' => $date,
            ];

            $journalId++;
            $journals[] = [
                'id' => $journalId,
                'reference' => $this->reference('JV'),
                'entry_date' => $date->toDateString(),
                'narration' => $name.' expense',
                'user_id' => $staff['accountant'],
                'source_type' => null,
                'source_id' => null,
                'is_manual' => false,
                'created_at' => $date,
                'updated_at' => $date,
            ];
            $journalLines[] = $this->line($journalId, $accountFor[$name], $amount, 0);
            $journalLines[] = $this->line($journalId, '1010', 0, $amount);
        }

        $this->chunkInsert('expenses', $expenses);
        $this->chunkInsert('journal_entries', $journals);
        $this->chunkInsert('journal_lines', $journalLines);
    }

    /**
     * @param  array<int, array<string, mixed>>  $products
     * @param  array<int, int>  $warehouses
     * @param  array<string, int>  $staff
     */
    private function seedTransfers(array $products, array $warehouses, array $staff): void
    {
        $transfers = [];
        $items = [];
        $transferId = 0;

        for ($n = 0; $n < 14; $n++) {
            $transferId++;
            $date = $this->day(mt_rand(0, 40));
            $from = $warehouses[$n % count($warehouses)];
            $to = $warehouses[($n + 1) % count($warehouses)];

            $transfers[] = [
                'id' => $transferId,
                'reference' => $this->reference('TRF'),
                'from_warehouse_id' => $from,
                'to_warehouse_id' => $to,
                'user_id' => $staff['storekeeper'],
                'status' => $n < 3 ? 'in_transit' : 'completed',
                'transfer_date' => $date->toDateString(),
                'note' => null,
                'created_at' => $date,
                'updated_at' => $date,
            ];

            foreach ((array) array_rand($products, mt_rand(1, 3)) as $index) {
                $items[] = [
                    'stock_transfer_id' => $transferId,
                    'product_id' => $products[$index]['id'],
                    'quantity' => mt_rand(5, 40),
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
            }
        }

        $this->chunkInsert('stock_transfers', $transfers);
        $this->chunkInsert('stock_transfer_items', $items);
    }

    /** @return array<string, mixed> */
    private function line(int $journalId, string $accountCode, float $debit, float $credit): array
    {
        return [
            'journal_entry_id' => $journalId,
            'account_id' => $this->accounts[$accountCode],
            'debit' => round($debit, 2),
            'credit' => round($credit, 2),
            'memo' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @param  positive-int  $size
     */
    private function chunkInsert(string $table, array $rows, int $size = 400): void
    {
        foreach (array_chunk($rows, $size) as $chunk) {
            DB::table($table)->insert($chunk);
        }
    }
}
