<?php

namespace App\Http\Controllers\Modules;

use App\Facades\Setting;
use App\Http\Controllers\Concerns\RendersTables;
use App\Http\Controllers\Controller;
use App\Models\Warehouse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Response;

class StockController extends Controller
{
    use RendersTables;

    public function levels(Request $request): Response
    {
        $search = $request->string('search')->trim()->value();
        $warehouse = $request->integer('warehouse');

        $rows = DB::table('product_stocks')
            ->join('products', 'products.id', '=', 'product_stocks.product_id')
            ->join('warehouses', 'warehouses.id', '=', 'product_stocks.warehouse_id')
            ->when($search, fn ($q) => $q->where(function ($w) use ($search) {
                $w->where('products.name', 'like', "%{$search}%")
                    ->orWhere('products.sku', 'like', "%{$search}%");
            }))
            ->when($warehouse, fn ($q) => $q->where('warehouses.id', $warehouse))
            ->orderBy('products.name')
            ->select(
                'product_stocks.id',
                'products.sku',
                'products.name',
                'products.reorder_level',
                'products.cost_price',
                'warehouses.name as warehouse',
                'product_stocks.quantity',
            )
            ->paginate(15)
            ->withQueryString()
            ->through(fn ($r) => [
                'id' => $r->id,
                'sku' => $r->sku,
                'name' => $r->name,
                'warehouse' => $r->warehouse,
                'quantity' => $this->qty((float) $r->quantity),
                'reorder_level' => $this->qty((float) $r->reorder_level),
                'value' => $this->money((float) $r->quantity * (float) $r->cost_price),
                '_tone' => (float) $r->quantity <= (float) $r->reorder_level ? 'warning' : null,
            ]);

        $totalValue = (float) DB::table('product_stocks')
            ->join('products', 'products.id', '=', 'product_stocks.product_id')
            ->sum(DB::raw('product_stocks.quantity * products.cost_price'));

        return $this->table(
            'Stock levels',
            'Quantity of every product in every warehouse. Rows highlighted in amber are at or below their reorder level.',
            [
                $this->column('sku', 'SKU'),
                $this->column('name', 'Product'),
                $this->column('warehouse', 'Warehouse'),
                $this->column('quantity', 'On hand', 'text', 'right'),
                $this->column('reorder_level', 'Reorder at', 'text', 'right'),
                $this->column('value', 'Value', 'money', 'right'),
            ],
            $rows,
            [
                $this->tile('Units on hand', $this->qty((float) DB::table('product_stocks')->sum('quantity'))),
                $this->tile('Stock value', $this->money($totalValue)),
                $this->tile('Warehouses', (string) Warehouse::count()),
            ],
            ['search' => $search, 'warehouse' => $warehouse ?: null],
            'Search product or SKU',
        );
    }

    public function batches(Request $request): Response
    {
        $search = $request->string('search')->trim()->value();
        $status = $request->string('status')->trim()->value();

        $warningDate = today()->addDays(Setting::int('inventory.expiry_warning_days'))->toDateString();

        $rows = DB::table('batches')
            ->join('products', 'products.id', '=', 'batches.product_id')
            ->join('warehouses', 'warehouses.id', '=', 'batches.warehouse_id')
            ->when($search, fn ($q) => $q->where(function ($w) use ($search) {
                $w->where('products.name', 'like', "%{$search}%")
                    ->orWhere('batches.batch_number', 'like', "%{$search}%");
            }))
            ->when($status === 'expired', fn ($q) => $q->where('batches.expiry_date', '<', today()->toDateString()))
            ->when($status === 'expiring', fn ($q) => $q->whereBetween('batches.expiry_date', [today()->toDateString(), $warningDate]))
            ->when($status === 'ok', fn ($q) => $q->where('batches.expiry_date', '>', $warningDate))
            ->orderBy('batches.expiry_date')
            ->select(
                'batches.id',
                'products.name',
                'batches.batch_number',
                'warehouses.name as warehouse',
                'batches.expiry_date',
                'batches.quantity',
                'batches.unit_cost',
            )
            ->paginate(15)
            ->withQueryString()
            ->through(function ($r) {
                $expiry = Carbon::parse($r->expiry_date);
                $days = (int) today()->diffInDays($expiry, false);

                return [
                    'id' => $r->id,
                    'name' => $r->name,
                    'batch_number' => $r->batch_number,
                    'warehouse' => $r->warehouse,
                    'expiry_date' => $expiry->format('j M Y'),
                    'status' => $days < 0 ? abs($days).'d overdue' : ($days === 0 ? 'expires today' : 'in '.$days.'d'),
                    'quantity' => $this->qty((float) $r->quantity),
                    'value' => $this->money((float) $r->quantity * (float) $r->unit_cost),
                    '_tone' => $days < 0 ? 'negative' : ($days <= 30 ? 'warning' : null),
                ];
            });

        return $this->table(
            'Batches & expiry',
            'Every tracked batch with its expiry date. Overdue batches are flagged in red, those within '.Setting::int('inventory.expiry_warning_days').' days in amber.',
            [
                $this->column('name', 'Product'),
                $this->column('batch_number', 'Batch'),
                $this->column('warehouse', 'Warehouse'),
                $this->column('expiry_date', 'Expires'),
                $this->column('status', 'Status', 'badge'),
                $this->column('quantity', 'Quantity', 'text', 'right'),
                $this->column('value', 'Value', 'money', 'right'),
            ],
            $rows,
            [
                $this->tile('Batches', (string) DB::table('batches')->count()),
                $this->tile('Expired', (string) DB::table('batches')->where('expiry_date', '<', today()->toDateString())->count()),
                $this->tile('Expiring soon', (string) DB::table('batches')->whereBetween('expiry_date', [today()->toDateString(), $warningDate])->count()),
            ],
            ['search' => $search, 'status' => $status],
            'Search product or batch number',
        );
    }

    public function serials(Request $request): Response
    {
        $search = $request->string('search')->trim()->value();
        $status = $request->string('status')->trim()->value();

        $rows = DB::table('serial_units')
            ->join('products', 'products.id', '=', 'serial_units.product_id')
            ->leftJoin('warehouses', 'warehouses.id', '=', 'serial_units.warehouse_id')
            ->when($search, fn ($q) => $q->where(function ($w) use ($search) {
                $w->where('products.name', 'like', "%{$search}%")
                    ->orWhere('serial_units.serial_number', 'like', "%{$search}%");
            }))
            ->when($status, fn ($q) => $q->where('serial_units.status', $status))
            ->orderBy('serial_units.serial_number')
            ->select(
                'serial_units.id',
                'serial_units.serial_number',
                'serial_units.status',
                'serial_units.unit_cost',
                'products.name',
                'warehouses.name as warehouse',
            )
            ->paginate(15)
            ->withQueryString()
            ->through(fn ($r) => [
                'id' => $r->id,
                'serial_number' => $r->serial_number,
                'name' => $r->name,
                'warehouse' => $r->warehouse ?? '—',
                'status' => str_replace('_', ' ', $r->status),
                'unit_cost' => $this->money((float) $r->unit_cost),
                '_tone' => $r->status === 'in_stock' ? 'positive' : null,
            ]);

        return $this->table(
            'Serial numbers',
            'Individually tracked units and where each one currently sits.',
            [
                $this->column('serial_number', 'Serial'),
                $this->column('name', 'Product'),
                $this->column('warehouse', 'Warehouse'),
                $this->column('status', 'Status', 'badge'),
                $this->column('unit_cost', 'Cost', 'money', 'right'),
            ],
            $rows,
            [
                $this->tile('Tracked units', (string) DB::table('serial_units')->count()),
                $this->tile('In stock', (string) DB::table('serial_units')->where('status', 'in_stock')->count()),
                $this->tile('Sold', (string) DB::table('serial_units')->where('status', 'sold')->count()),
            ],
            ['search' => $search, 'status' => $status],
            'Search serial or product',
        );
    }

    public function movements(Request $request): Response
    {
        $search = $request->string('search')->trim()->value();
        $type = $request->string('type')->trim()->value();

        $rows = DB::table('stock_movements')
            ->join('products', 'products.id', '=', 'stock_movements.product_id')
            ->join('warehouses', 'warehouses.id', '=', 'stock_movements.warehouse_id')
            ->leftJoin('users', 'users.id', '=', 'stock_movements.user_id')
            ->when($search, fn ($q) => $q->where('products.name', 'like', "%{$search}%"))
            ->when($type, fn ($q) => $q->where('stock_movements.type', $type))
            ->orderByDesc('stock_movements.moved_at')
            ->orderByDesc('stock_movements.id')
            ->select(
                'stock_movements.id',
                'stock_movements.type',
                'stock_movements.quantity',
                'stock_movements.unit_cost',
                'stock_movements.moved_at',
                'products.name',
                'warehouses.name as warehouse',
                'users.name as user',
            )
            ->paginate(20)
            ->withQueryString()
            ->through(fn ($r) => [
                'id' => $r->id,
                'moved_at' => Carbon::parse($r->moved_at)->format('j M Y, H:i'),
                'name' => $r->name,
                'warehouse' => $r->warehouse,
                'type' => str_replace('_', ' ', $r->type),
                'quantity' => ((float) $r->quantity > 0 ? '+' : '').$this->qty((float) $r->quantity),
                'user' => $r->user ?? '—',
                '_tone' => (float) $r->quantity > 0 ? 'positive' : 'negative',
            ]);

        return $this->table(
            'Stock movements',
            'Append-only history of every quantity change. Receipts are positive, issues negative.',
            [
                $this->column('moved_at', 'When'),
                $this->column('name', 'Product'),
                $this->column('warehouse', 'Warehouse'),
                $this->column('type', 'Type', 'badge'),
                $this->column('quantity', 'Quantity', 'text', 'right'),
                $this->column('user', 'By'),
            ],
            $rows,
            [
                $this->tile('Movements', (string) DB::table('stock_movements')->count()),
                $this->tile('Received', $this->qty((float) DB::table('stock_movements')->where('quantity', '>', 0)->sum('quantity'))),
                $this->tile('Issued', $this->qty(abs((float) DB::table('stock_movements')->where('quantity', '<', 0)->sum('quantity')))),
            ],
            ['search' => $search, 'type' => $type],
            'Search product',
        );
    }

    public function transfers(Request $request): Response
    {
        $search = $request->string('search')->trim()->value();

        $rows = DB::table('stock_transfers')
            ->join('warehouses as origin', 'origin.id', '=', 'stock_transfers.from_warehouse_id')
            ->join('warehouses as destination', 'destination.id', '=', 'stock_transfers.to_warehouse_id')
            ->leftJoin('stock_transfer_items', 'stock_transfer_items.stock_transfer_id', '=', 'stock_transfers.id')
            ->when($search, fn ($q) => $q->where('stock_transfers.reference', 'like', "%{$search}%"))
            ->groupBy(
                'stock_transfers.id', 'stock_transfers.reference', 'stock_transfers.status',
                'stock_transfers.transfer_date', 'origin.name', 'destination.name',
            )
            ->orderByDesc('stock_transfers.transfer_date')
            ->select(
                'stock_transfers.id',
                'stock_transfers.reference',
                'stock_transfers.status',
                'stock_transfers.transfer_date',
                'origin.name as origin',
                'destination.name as destination',
                DB::raw('COALESCE(SUM(stock_transfer_items.quantity), 0) as units'),
            )
            ->paginate(15)
            ->withQueryString()
            ->through(fn ($r) => [
                'id' => $r->id,
                'reference' => $r->reference,
                'transfer_date' => Carbon::parse($r->transfer_date)->format('j M Y'),
                'origin' => $r->origin,
                'destination' => $r->destination,
                'status' => str_replace('_', ' ', $r->status),
                'units' => $this->qty((float) $r->units),
                '_tone' => $r->status === 'in_transit' ? 'warning' : null,
            ]);

        return $this->table(
            'Stock transfers',
            'Movements of stock between your warehouses.',
            [
                $this->column('reference', 'Reference'),
                $this->column('transfer_date', 'Date'),
                $this->column('origin', 'From'),
                $this->column('destination', 'To'),
                $this->column('status', 'Status', 'badge'),
                $this->column('units', 'Units', 'text', 'right'),
            ],
            $rows,
            [
                $this->tile('Transfers', (string) DB::table('stock_transfers')->count()),
                $this->tile('In transit', (string) DB::table('stock_transfers')->where('status', 'in_transit')->count()),
            ],
            ['search' => $search],
            'Search reference',
        );
    }

    public function warehouses(Request $request): Response
    {
        $search = $request->string('search')->trim()->value();

        $rows = DB::table('warehouses')
            ->leftJoin('product_stocks', 'product_stocks.warehouse_id', '=', 'warehouses.id')
            ->leftJoin('products', 'products.id', '=', 'product_stocks.product_id')
            ->when($search, fn ($q) => $q->where('warehouses.name', 'like', "%{$search}%"))
            ->groupBy('warehouses.id', 'warehouses.name', 'warehouses.code', 'warehouses.address', 'warehouses.is_active')
            ->orderBy('warehouses.name')
            ->select(
                'warehouses.id',
                'warehouses.name',
                'warehouses.code',
                'warehouses.address',
                'warehouses.is_active',
                DB::raw('COALESCE(SUM(product_stocks.quantity), 0) as units'),
                DB::raw('COALESCE(SUM(product_stocks.quantity * products.cost_price), 0) as value'),
            )
            ->paginate(15)
            ->withQueryString()
            ->through(fn ($r) => [
                'id' => $r->id,
                'name' => $r->name,
                'code' => $r->code,
                'address' => $r->address ?? '—',
                'status' => $r->is_active ? 'active' : 'inactive',
                'units' => $this->qty((float) $r->units),
                'value' => $this->money((float) $r->value),
                '_form' => [
                    'name' => $r->name,
                    'code' => $r->code,
                    'address' => $r->address,
                    'is_active' => (bool) $r->is_active,
                ],
            ]);

        return $this->table(
            title: 'Warehouses',
            description: 'Locations that hold stock.',
            columns: [
                $this->column('code', 'Code'),
                $this->column('name', 'Warehouse'),
                $this->column('address', 'Address'),
                $this->column('status', 'Status', 'badge'),
                $this->column('units', 'Units', 'text', 'right'),
                $this->column('value', 'Stock value', 'money', 'right'),
            ],
            rows: $rows,
            summary: [$this->tile('Warehouses', (string) Warehouse::count())],
            filters: ['search' => $search],
            searchPlaceholder: 'Search warehouses',
            fields: [
                $this->field('name', 'Warehouse name', 'text', required: true, width: 'half'),
                $this->field('code', 'Code', 'text', required: true, width: 'half', placeholder: 'WH-MAIN'),
                $this->field('address', 'Address', 'text', width: 'full'),
                $this->field('is_active', 'Active', 'checkbox'),
            ],
            routes: [
                'store' => route('warehouses.store', absolute: false),
                'update' => route('warehouses.update', ['warehouse' => '__ID__'], absolute: false),
                'destroy' => route('warehouses.destroy', ['warehouse' => '__ID__'], absolute: false),
            ],
            managePermission: 'warehouses.manage',
            recordLabel: 'warehouse',
        );
    }

    public function storeWarehouse(Request $request): RedirectResponse
    {
        $warehouse = Warehouse::create($this->validateWarehouse($request));

        $this->toast("{$warehouse->name} was added.");

        return back();
    }

    public function updateWarehouse(Request $request, Warehouse $warehouse): RedirectResponse
    {
        $warehouse->update($this->validateWarehouse($request, $warehouse));

        $this->toast("{$warehouse->name} was updated.");

        return back();
    }

    public function destroyWarehouse(Warehouse $warehouse): RedirectResponse
    {
        if ($warehouse->stocks()->where('quantity', '!=', 0)->exists()) {
            throw ValidationException::withMessages([
                'record' => 'This warehouse still holds stock. Move it out before deleting.',
            ]);
        }

        if ($warehouse->movements()->exists()) {
            throw ValidationException::withMessages([
                'record' => 'This warehouse has movement history. Deactivate it instead of deleting.',
            ]);
        }

        $name = $warehouse->name;
        $warehouse->delete();

        $this->toast("{$name} was removed.");

        return back();
    }

    /**
     * @return array<string, mixed>
     */
    private function validateWarehouse(Request $request, ?Warehouse $warehouse = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'code' => ['required', 'string', 'max:32', Rule::unique('warehouses', 'code')->ignore($warehouse?->id)],
            'address' => ['nullable', 'string', 'max:255'],
            'is_active' => ['boolean'],
        ]);
    }
}
