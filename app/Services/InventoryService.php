<?php

namespace App\Services;

use App\Facades\Setting;
use App\Models\Batch;
use App\Models\Product;
use App\Models\ProductStock;
use App\Models\StockMovement;
use App\Models\Warehouse;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * The single way stock quantities change.
 *
 * Everything that moves stock goes through receive() or issue(), so the
 * on-hand figure, the movement history and the weighted average cost can
 * never drift apart.
 */
class InventoryService
{
    /**
     * Bring stock in: purchases, returns from customers, positive adjustments.
     *
     * @param  array{batch_number?: string|null, expiry_date?: string|null}  $batch
     */
    public function receive(
        Product $product,
        Warehouse $warehouse,
        float $quantity,
        float $unitCost,
        string $type,
        ?Model $source = null,
        array $batch = [],
        ?CarbonInterface $movedAt = null,
    ): StockMovement {
        if ($quantity <= 0) {
            throw new RuntimeException('Received quantity must be greater than zero.');
        }

        return DB::transaction(function () use ($product, $warehouse, $quantity, $unitCost, $type, $source, $batch, $movedAt) {
            $this->updateWeightedAverageCost($product, $quantity, $unitCost);

            $stock = $this->lockStock($product, $warehouse);
            $stock->quantity = (float) $stock->quantity + $quantity;
            $stock->save();

            $batchModel = $this->upsertBatch($product, $warehouse, $quantity, $unitCost, $batch);

            return StockMovement::create([
                'product_id' => $product->id,
                'warehouse_id' => $warehouse->id,
                'batch_id' => $batchModel?->id,
                'user_id' => Auth::id(),
                'type' => $type,
                'quantity' => $quantity,
                'unit_cost' => $unitCost,
                'balance_after' => $stock->quantity,
                'source_type' => $source ? $source::class : null,
                'source_id' => $source?->getKey(),
                'moved_at' => $movedAt ?? now(),
            ]);
        });
    }

    /**
     * Take stock out: sales, returns to suppliers, negative adjustments.
     *
     * Returns the movement; its unit_cost is the weighted average at the time
     * of issue, which is what the cost of sale is posted at.
     */
    public function issue(
        Product $product,
        Warehouse $warehouse,
        float $quantity,
        string $type,
        ?Model $source = null,
        ?CarbonInterface $movedAt = null,
        bool $allowNegative = false,
    ): StockMovement {
        if ($quantity <= 0) {
            throw new RuntimeException('Issued quantity must be greater than zero.');
        }

        return DB::transaction(function () use ($product, $warehouse, $quantity, $type, $source, $movedAt, $allowNegative) {
            $stock = $this->lockStock($product, $warehouse);

            $permitNegative = $allowNegative || Setting::bool('inventory.allow_negative_stock');

            if (! $permitNegative && (float) $stock->quantity < $quantity) {
                throw new RuntimeException(
                    "Not enough {$product->name} in {$warehouse->name}: ".
                    rtrim(rtrim(number_format((float) $stock->quantity, 4), '0'), '.').
                    ' available.'
                );
            }

            $stock->quantity = (float) $stock->quantity - $quantity;
            $stock->save();

            $this->consumeBatches($product, $warehouse, $quantity);

            return StockMovement::create([
                'product_id' => $product->id,
                'warehouse_id' => $warehouse->id,
                'user_id' => Auth::id(),
                'type' => $type,
                'quantity' => -$quantity,
                'unit_cost' => (float) $product->cost_price,
                'balance_after' => $stock->quantity,
                'source_type' => $source ? $source::class : null,
                'source_id' => $source?->getKey(),
                'moved_at' => $movedAt ?? now(),
            ]);
        });
    }

    /**
     * Undo every movement a document created and put the quantities back.
     *
     * Used when a received purchase or completed sale is edited or cancelled.
     */
    public function reverseFor(Model $source): void
    {
        DB::transaction(function () use ($source) {
            $movements = StockMovement::where('source_type', $source::class)
                ->where('source_id', $source->getKey())
                ->get();

            foreach ($movements as $movement) {
                $stock = ProductStock::firstOrCreate(
                    ['product_id' => $movement->product_id, 'warehouse_id' => $movement->warehouse_id],
                    ['quantity' => 0],
                );

                $stock->quantity = (float) $stock->quantity - (float) $movement->quantity;
                $stock->save();

                $movement->delete();
            }
        });
    }

    public function quantityOnHand(Product $product, ?Warehouse $warehouse = null): float
    {
        return (float) ProductStock::where('product_id', $product->id)
            ->when($warehouse, fn ($q) => $q->where('warehouse_id', $warehouse->id))
            ->sum('quantity');
    }

    private function lockStock(Product $product, Warehouse $warehouse): ProductStock
    {
        ProductStock::firstOrCreate(
            ['product_id' => $product->id, 'warehouse_id' => $warehouse->id],
            ['quantity' => 0],
        );

        return ProductStock::where('product_id', $product->id)
            ->where('warehouse_id', $warehouse->id)
            ->lockForUpdate()
            ->firstOrFail();
    }

    /**
     * Weighted average costing: the new cost blends what is already on hand
     * with what has just arrived, across all warehouses.
     */
    private function updateWeightedAverageCost(Product $product, float $quantity, float $unitCost): void
    {
        $onHand = $this->quantityOnHand($product);
        $currentCost = (float) $product->cost_price;

        $newCost = $onHand + $quantity > 0
            ? (($onHand * $currentCost) + ($quantity * $unitCost)) / ($onHand + $quantity)
            : $unitCost;

        $product->forceFill(['cost_price' => round($newCost, 4)])->save();
    }

    /**
     * @param  array{batch_number?: string|null, expiry_date?: string|null}  $batch
     */
    private function upsertBatch(
        Product $product,
        Warehouse $warehouse,
        float $quantity,
        float $unitCost,
        array $batch,
    ): ?Batch {
        if ($product->tracking_type !== 'batch' || empty($batch['batch_number'])) {
            return null;
        }

        $model = Batch::firstOrNew([
            'product_id' => $product->id,
            'warehouse_id' => $warehouse->id,
            'batch_number' => $batch['batch_number'],
        ]);

        $model->quantity = (float) ($model->quantity ?? 0) + $quantity;
        $model->unit_cost = $unitCost;

        if (! empty($batch['expiry_date'])) {
            $model->expiry_date = Carbon::parse($batch['expiry_date']);
        }

        $model->save();

        return $model;
    }

    /**
     * Draw down batches oldest-expiry-first, so stock closest to expiring
     * leaves the shelf before fresher stock.
     */
    private function consumeBatches(Product $product, Warehouse $warehouse, float $quantity): void
    {
        if ($product->tracking_type !== 'batch') {
            return;
        }

        $remaining = $quantity;

        $batches = Batch::where('product_id', $product->id)
            ->where('warehouse_id', $warehouse->id)
            ->where('quantity', '>', 0)
            ->orderBy('expiry_date')
            ->get();

        foreach ($batches as $batch) {
            if ($remaining <= 0) {
                break;
            }

            $take = min($remaining, (float) $batch->quantity);
            $batch->quantity = (float) $batch->quantity - $take;
            $batch->save();

            $remaining -= $take;
        }
    }
}
