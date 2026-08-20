<?php

namespace App\Http\Controllers\Modules;

use App\Facades\Setting;
use App\Http\Controllers\Concerns\RendersTables;
use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\Sale;
use App\Models\Supplier;
use App\Models\Warehouse;
use App\Services\InventoryService;
use App\Services\LedgerService;
use App\Support\Sequence;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

/**
 * The transactional documents: purchases, sales, payments and adjustments.
 *
 * These are the screens that actually change stock and post to the ledger,
 * so each one runs inside a transaction and delegates to InventoryService and
 * LedgerService rather than touching quantities or journal lines directly.
 */
class DocumentController extends Controller
{
    use RendersTables;

    /** Tax rate as a multiplier, e.g. 0.05 for a 5% setting. */
    private function taxRate(): float
    {
        return Setting::float('sales.tax_rate') / 100;
    }

    /** Ledger account code for one of the configured roles. */
    private function account(string $role): string
    {
        return Setting::string("accounting.{$role}_account");
    }

    // ------------------------------------------------------------ purchases

    public function createPurchase(): Response
    {
        return Inertia::render('documents/purchase-form', [
            'suppliers' => $this->options(Supplier::where('is_active', true)->orderBy('name')->get()),
            'warehouses' => $this->options(Warehouse::where('is_active', true)->orderBy('name')->get()),
            'products' => $this->productOptions(),
            'currency' => Setting::string('localisation.currency_symbol'),
            'taxRate' => $this->taxRate(),
            'canReceive' => Auth::user()?->can('purchases.approve') === true,
        ]);
    }

    public function storePurchase(Request $request, InventoryService $inventory, LedgerService $ledger): RedirectResponse
    {
        $data = $request->validate([
            'supplier_id' => ['required', Rule::exists('suppliers', 'id')],
            'warehouse_id' => ['required', Rule::exists('warehouses', 'id')],
            'purchase_date' => ['required', 'date'],
            'note' => ['nullable', 'string', 'max:255'],
            'receive_now' => ['boolean'],
            'paid_total' => ['nullable', 'numeric', 'min:0'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', Rule::exists('products', 'id')],
            'items.*.quantity' => ['required', 'numeric', 'min:0.0001'],
            'items.*.unit_cost' => ['required', 'numeric', 'min:0'],
            'items.*.batch_number' => ['nullable', 'string', 'max:64'],
            'items.*.expiry_date' => ['nullable', 'date'],
        ]);

        $receiveNow = ($data['receive_now'] ?? false)
            && Auth::user()?->can('purchases.approve') === true;

        $purchase = Sequence::claiming(fn () => DB::transaction(function () use ($data, $receiveNow, $inventory, $ledger) {
            $subtotal = 0.0;
            foreach ($data['items'] as $item) {
                $subtotal += round($item['quantity'] * $item['unit_cost'], 2);
            }

            $tax = round($subtotal * $this->taxRate(), 2);
            $grand = round($subtotal + $tax, 2);
            $paid = min((float) ($data['paid_total'] ?? 0), $grand);

            $purchase = Purchase::create([
                'reference' => $this->nextReference(Purchase::class, Setting::string('sales.purchase_prefix', 'PO')),
                'supplier_id' => $data['supplier_id'],
                'warehouse_id' => $data['warehouse_id'],
                'user_id' => Auth::id(),
                'status' => $receiveNow ? 'received' : 'ordered',
                'purchase_date' => $data['purchase_date'],
                'subtotal' => $subtotal,
                'tax_total' => $tax,
                'discount_total' => 0,
                'grand_total' => $grand,
                // Left at zero here: recordPayment() below accumulates onto
                // it, so seeding the figure at creation double-counts it.
                'paid_total' => 0,
                'note' => $data['note'] ?? null,
            ]);

            foreach ($data['items'] as $item) {
                $purchase->items()->create([
                    'product_id' => $item['product_id'],
                    'quantity' => $item['quantity'],
                    'unit_cost' => $item['unit_cost'],
                    'line_total' => round($item['quantity'] * $item['unit_cost'], 2),
                    'batch_number' => $item['batch_number'] ?? null,
                    'expiry_date' => $item['expiry_date'] ?? null,
                ]);
            }

            if ($receiveNow) {
                $this->applyPurchaseReceipt($purchase, $inventory, $ledger);
            }

            if ($paid > 0) {
                $this->recordPayment($purchase, $paid, 'out', 'cash', $ledger);
            }

            return $purchase;
        }));

        $this->toast("Purchase {$purchase->reference} was created.");

        return redirect()->route('purchases.show', $purchase);
    }

    public function receivePurchase(Purchase $purchase, InventoryService $inventory, LedgerService $ledger): RedirectResponse
    {
        if ($purchase->status === 'received') {
            throw ValidationException::withMessages(['record' => 'This purchase has already been received.']);
        }

        if ($purchase->status === 'cancelled') {
            throw ValidationException::withMessages(['record' => 'A cancelled purchase cannot be received.']);
        }

        DB::transaction(function () use ($purchase, $inventory, $ledger) {
            $this->applyPurchaseReceipt($purchase, $inventory, $ledger);
            $purchase->update(['status' => 'received']);
        });

        $this->toast("Stock from {$purchase->reference} was received.");

        return back();
    }

    public function showPurchase(Purchase $purchase): Response
    {
        $purchase->load(['supplier', 'warehouse', 'user', 'items.product', 'payments']);

        return Inertia::render('documents/purchase-show', [
            'currency' => Setting::string('localisation.currency_symbol'),
            'purchase' => [
                'id' => $purchase->id,
                'reference' => $purchase->reference,
                'status' => $purchase->status,
                'date' => $purchase->purchase_date->format('j M Y'),
                'supplier' => $purchase->supplier->name,
                'warehouse' => $purchase->warehouse->name,
                'created_by' => $purchase->user->name ?? '—',
                'note' => $purchase->note,
                'subtotal' => $this->money((float) $purchase->subtotal),
                'tax_total' => $this->money((float) $purchase->tax_total),
                'grand_total' => $this->money((float) $purchase->grand_total),
                'paid_total' => $this->money((float) $purchase->paid_total),
                'due' => $this->money((float) $purchase->grand_total - (float) $purchase->paid_total),
                'items' => $purchase->items->map(fn ($i) => [
                    'product' => $i->product->name,
                    'quantity' => $this->qty((float) $i->quantity),
                    'unit_cost' => $this->money((float) $i->unit_cost),
                    'line_total' => $this->money((float) $i->line_total),
                    'batch_number' => $i->batch_number,
                    'expiry_date' => $i->expiry_date?->format('j M Y'),
                ])->all(),
                'payments' => $purchase->payments->map(fn (Payment $p) => [
                    'reference' => $p->reference,
                    'date' => $p->paid_at->format('j M Y'),
                    'method' => $p->method,
                    'amount' => $this->money((float) $p->amount),
                ])->all(),
            ],
            'can' => [
                'receive' => Auth::user()?->can('purchases.approve') === true,
                'pay' => Auth::user()?->can('payments.manage') === true,
                'delete' => Auth::user()?->can('purchases.delete') === true,
            ],
        ]);
    }

    public function destroyPurchase(Purchase $purchase, InventoryService $inventory, LedgerService $ledger): RedirectResponse
    {
        $reference = $purchase->reference;

        DB::transaction(function () use ($purchase, $inventory, $ledger) {
            // Put the stock back and unwind the postings before removing the
            // document, so nothing is left dangling in the ledger.
            $inventory->reverseFor($purchase);
            $ledger->reverseFor($purchase);
            $purchase->payments()->delete();
            $purchase->delete();
        });

        $this->toast("Purchase {$reference} was deleted and its stock reversed.");

        return redirect()->route('purchases.index');
    }

    /**
     * Bring the goods into stock and post Dr Inventory / Dr Tax, Cr Payables.
     */
    private function applyPurchaseReceipt(Purchase $purchase, InventoryService $inventory, LedgerService $ledger): void
    {
        $warehouse = $purchase->warehouse;

        foreach ($purchase->items as $item) {
            $inventory->receive(
                product: $item->product,
                warehouse: $warehouse,
                quantity: (float) $item->quantity,
                unitCost: (float) $item->unit_cost,
                type: 'purchase',
                source: $purchase,
                batch: [
                    'batch_number' => $item->batch_number,
                    'expiry_date' => $item->expiry_date?->toDateString(),
                ],
                movedAt: $purchase->purchase_date,
            );
        }

        $ledger->post(
            narration: "Goods received against {$purchase->reference}",
            lines: [
                ['code' => $this->account('inventory'), 'debit' => (float) $purchase->subtotal],
                ['code' => $this->account('tax'), 'debit' => (float) $purchase->tax_total],
                ['code' => $this->account('payable'), 'credit' => (float) $purchase->grand_total],
            ],
            date: $purchase->purchase_date,
            source: $purchase,
        );
    }

    // ---------------------------------------------------------------- sales

    public function createSale(): Response
    {
        return Inertia::render('documents/sale-form', [
            'customers' => $this->options(Customer::where('is_active', true)->orderBy('name')->get()),
            'warehouses' => $this->options(Warehouse::where('is_active', true)->orderBy('name')->get()),
            'products' => $this->productOptions(withStock: true),
            'currency' => Setting::string('localisation.currency_symbol'),
            'taxRate' => $this->taxRate(),
        ]);
    }

    public function storeSale(Request $request, InventoryService $inventory, LedgerService $ledger): RedirectResponse
    {
        $data = $request->validate([
            'customer_id' => ['nullable', Rule::exists('customers', 'id')],
            'warehouse_id' => ['required', Rule::exists('warehouses', 'id')],
            'sale_date' => ['required', 'date'],
            'channel' => ['required', Rule::in(['pos', 'invoice'])],
            'discount_total' => ['nullable', 'numeric', 'min:0'],
            'paid_total' => ['nullable', 'numeric', 'min:0'],
            'note' => ['nullable', 'string', 'max:255'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', Rule::exists('products', 'id')],
            'items.*.quantity' => ['required', 'numeric', 'min:0.0001'],
            'items.*.unit_price' => ['required', 'numeric', 'min:0'],
        ]);

        try {
            $sale = Sequence::claiming(fn () => DB::transaction(function () use ($data, $inventory, $ledger) {
                $warehouse = Warehouse::findOrFail((int) $data['warehouse_id']);

                $subtotal = 0.0;
                foreach ($data['items'] as $item) {
                    $subtotal += round($item['quantity'] * $item['unit_price'], 2);
                }

                $discount = min((float) ($data['discount_total'] ?? 0), $subtotal);
                $tax = round(($subtotal - $discount) * $this->taxRate(), 2);
                $grand = round($subtotal - $discount + $tax, 2);
                $paid = min((float) ($data['paid_total'] ?? 0), $grand);

                $sale = Sale::create([
                    'reference' => $this->nextReference(Sale::class, $data['channel'] === 'pos'
                        ? Setting::string('sales.pos_prefix', 'POS')
                        : Setting::string('sales.invoice_prefix', 'INV')),
                    'customer_id' => $data['customer_id'] ?? null,
                    'warehouse_id' => $warehouse->id,
                    'user_id' => Auth::id(),
                    'status' => 'completed',
                    'channel' => $data['channel'],
                    'sale_date' => $data['sale_date'],
                    'subtotal' => $subtotal,
                    'tax_total' => $tax,
                    'discount_total' => $discount,
                    'grand_total' => $grand,
                    // See the purchase path: recordPayment() accumulates.
                    'paid_total' => 0,
                    'cost_total' => 0,
                    'note' => $data['note'] ?? null,
                ]);

                // Issue the stock first: the movement returns the weighted
                // average cost, which is what the cost of sale is posted at.
                $costTotal = 0.0;

                foreach ($data['items'] as $item) {
                    $product = Product::findOrFail((int) $item['product_id']);

                    $movement = $inventory->issue(
                        product: $product,
                        warehouse: $warehouse,
                        quantity: (float) $item['quantity'],
                        type: 'sale',
                        source: $sale,
                        movedAt: Carbon::parse($data['sale_date']),
                    );

                    $lineCost = round((float) $item['quantity'] * (float) $movement->unit_cost, 2);
                    $costTotal += $lineCost;

                    $sale->items()->create([
                        'product_id' => $product->id,
                        'quantity' => $item['quantity'],
                        'unit_price' => $item['unit_price'],
                        'unit_cost' => $movement->unit_cost,
                        'line_total' => round($item['quantity'] * $item['unit_price'], 2),
                    ]);
                }

                $sale->update(['cost_total' => $costTotal]);

                // Revenue: cash if settled, receivable if not.
                $ledger->post(
                    narration: "Sale {$sale->reference}",
                    lines: [
                        ['code' => $paid >= $grand ? $this->account('cash') : $this->account('receivable'), 'debit' => $grand],
                        ['code' => $this->account('sales'), 'credit' => round($subtotal - $discount, 2)],
                        ['code' => $this->account('tax'), 'credit' => $tax],
                    ],
                    date: $sale->sale_date,
                    source: $sale,
                );

                // Cost of sale, moving value out of inventory.
                if ($costTotal > 0) {
                    $ledger->post(
                        narration: "Cost of goods sold for {$sale->reference}",
                        lines: [
                            ['code' => $this->account('cogs'), 'debit' => $costTotal],
                            ['code' => $this->account('inventory'), 'credit' => $costTotal],
                        ],
                        date: $sale->sale_date,
                        source: $sale,
                    );
                }

                if ($paid > 0) {
                    $this->recordPayment($sale, $paid, 'in', $data['channel'] === 'pos' ? 'cash' : 'bank', $ledger, postJournal: false);
                }

                return $sale;
            }));
        } catch (RuntimeException $e) {
            // Insufficient stock and unbalanced postings surface as form errors
            // rather than a 500, since they are user-correctable.
            throw ValidationException::withMessages(['items' => $e->getMessage()]);
        }

        $this->toast("Sale {$sale->reference} was completed.");

        return redirect()->route('sales.show', $sale);
    }

    public function showSale(Sale $sale): Response
    {
        $sale->load(['customer', 'warehouse', 'user', 'items.product', 'payments']);

        return Inertia::render('documents/sale-show', [
            'currency' => Setting::string('localisation.currency_symbol'),
            'sale' => [
                'id' => $sale->id,
                'reference' => $sale->reference,
                'status' => $sale->status,
                'channel' => $sale->channel === 'pos' ? 'counter' : 'invoice',
                'date' => $sale->sale_date->format('j M Y'),
                'customer' => $sale->customer->name ?? 'Walk-in customer',
                'warehouse' => $sale->warehouse->name,
                'sold_by' => $sale->user->name ?? '—',
                'note' => $sale->note,
                'subtotal' => $this->money((float) $sale->subtotal),
                'discount_total' => $this->money((float) $sale->discount_total),
                'tax_total' => $this->money((float) $sale->tax_total),
                'grand_total' => $this->money((float) $sale->grand_total),
                'paid_total' => $this->money((float) $sale->paid_total),
                'due' => $this->money((float) $sale->grand_total - (float) $sale->paid_total),
                'profit' => $this->money((float) $sale->grand_total - (float) $sale->cost_total),
                'items' => $sale->items->map(fn ($i) => [
                    'product' => $i->product->name,
                    'quantity' => $this->qty((float) $i->quantity),
                    'unit_price' => $this->money((float) $i->unit_price),
                    'unit_cost' => $this->money((float) $i->unit_cost),
                    'line_total' => $this->money((float) $i->line_total),
                ])->all(),
                'payments' => $sale->payments->map(fn (Payment $p) => [
                    'reference' => $p->reference,
                    'date' => $p->paid_at->format('j M Y'),
                    'method' => $p->method,
                    'amount' => $this->money((float) $p->amount),
                ])->all(),
            ],
            'can' => [
                'pay' => Auth::user()?->can('payments.manage') === true,
                'delete' => Auth::user()?->can('sales.delete') === true,
            ],
        ]);
    }

    public function destroySale(Sale $sale, InventoryService $inventory, LedgerService $ledger): RedirectResponse
    {
        $reference = $sale->reference;

        DB::transaction(function () use ($sale, $inventory, $ledger) {
            $inventory->reverseFor($sale);
            $ledger->reverseFor($sale);
            $sale->payments()->delete();
            $sale->delete();
        });

        $this->toast("Sale {$reference} was deleted and its stock returned.");

        return redirect()->route('sales.index');
    }

    // ------------------------------------------------------------- payments

    public function storePayment(Request $request, LedgerService $ledger): RedirectResponse
    {
        $data = $request->validate([
            'payable_type' => ['required', Rule::in(['sale', 'purchase'])],
            'payable_id' => ['required', 'integer'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'method' => ['required', Rule::in(['cash', 'bank', 'card', 'mobile'])],
            'paid_at' => ['required', 'date'],
        ]);

        /** @var Sale|Purchase $document */
        $document = $data['payable_type'] === 'sale'
            ? Sale::findOrFail((int) $data['payable_id'])
            : Purchase::findOrFail((int) $data['payable_id']);

        $due = round((float) $document->grand_total - (float) $document->paid_total, 2);

        if ($data['amount'] > $due + 0.001) {
            throw ValidationException::withMessages([
                'amount' => 'That is more than the '.number_format($due, 2).' still outstanding.',
            ]);
        }

        Sequence::claiming(fn () => DB::transaction(function () use ($document, $data, $ledger) {
            $this->recordPayment(
                $document,
                (float) $data['amount'],
                $document instanceof Sale ? 'in' : 'out',
                $data['method'],
                $ledger,
                Carbon::parse($data['paid_at']),
            );
        }));

        $this->toast('Payment recorded.');

        return back();
    }

    /**
     * Write the payment, move the document's paid total, and post the cash
     * side to the ledger.
     */
    private function recordPayment(
        Sale|Purchase $document,
        float $amount,
        string $direction,
        string $method,
        LedgerService $ledger,
        ?Carbon $date = null,
        bool $postJournal = true,
    ): void {
        $date ??= now();

        Payment::create([
            'reference' => $this->nextReference(Payment::class, $direction === 'in' ? 'RCP' : 'PAY'),
            'direction' => $direction,
            'method' => $method,
            'amount' => $amount,
            'paid_at' => $date->toDateString(),
            'user_id' => Auth::id(),
            'payable_type' => $document::class,
            'payable_id' => $document->getKey(),
        ]);

        $document->forceFill([
            'paid_total' => round((float) $document->paid_total + $amount, 2),
        ])->save();

        if (! $postJournal) {
            return;
        }

        $cashAccount = $method === 'cash' ? $this->account('cash') : $this->account('bank');

        $ledger->post(
            narration: ($direction === 'in' ? 'Receipt against ' : 'Payment against ').$document->reference,
            lines: $direction === 'in'
                ? [['code' => $cashAccount, 'debit' => $amount], ['code' => $this->account('receivable'), 'credit' => $amount]]
                : [['code' => $this->account('payable'), 'debit' => $amount], ['code' => $cashAccount, 'credit' => $amount]],
            date: $date,
            source: $document,
        );
    }

    // ---------------------------------------------------------- adjustments

    public function storeAdjustment(Request $request, InventoryService $inventory, LedgerService $ledger): RedirectResponse
    {
        $data = $request->validate([
            'product_id' => ['required', Rule::exists('products', 'id')],
            'warehouse_id' => ['required', Rule::exists('warehouses', 'id')],
            'quantity' => ['required', 'numeric', 'not_in:0'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        $product = Product::findOrFail((int) $data['product_id']);
        $warehouse = Warehouse::findOrFail((int) $data['warehouse_id']);
        $quantity = (float) $data['quantity'];

        try {
            DB::transaction(function () use ($product, $warehouse, $quantity, $data, $inventory, $ledger) {
                $value = round(abs($quantity) * (float) $product->cost_price, 2);

                if ($quantity > 0) {
                    $inventory->receive(
                        product: $product,
                        warehouse: $warehouse,
                        quantity: $quantity,
                        unitCost: (float) $product->cost_price,
                        type: 'adjustment',
                    );

                    // Found stock increases inventory against the write-off account.
                    $lines = [
                        ['code' => $this->account('inventory'), 'debit' => $value],
                        ['code' => $this->account('writeoff'), 'credit' => $value],
                    ];
                } else {
                    $inventory->issue(
                        product: $product,
                        warehouse: $warehouse,
                        quantity: abs($quantity),
                        type: 'adjustment',
                    );

                    $lines = [
                        ['code' => $this->account('writeoff'), 'debit' => $value],
                        ['code' => $this->account('inventory'), 'credit' => $value],
                    ];
                }

                if ($value > 0) {
                    $ledger->post(
                        narration: 'Stock adjustment: '.$product->name.($data['note'] ? ' — '.$data['note'] : ''),
                        lines: $lines,
                        date: now(),
                    );
                }
            });
        } catch (RuntimeException $e) {
            throw ValidationException::withMessages(['quantity' => $e->getMessage()]);
        }

        $this->toast('Stock adjusted for '.$product->name.'.');

        return back();
    }

    // -------------------------------------------------------------- helpers

    /**
     * @return array<int, array{value: int, label: string, price: float, cost: float, tracking: string, on_hand: float, image: string|null}>
     */
    private function productOptions(bool $withStock = false): array
    {
        return Product::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get()
            ->map(fn (Product $p) => [
                'value' => $p->id,
                'label' => $p->sku.' — '.$p->name,
                'price' => (float) $p->selling_price,
                'cost' => (float) $p->cost_price,
                'tracking' => $p->tracking_type,
                'on_hand' => $withStock ? (float) $p->stocks()->sum('quantity') : 0.0,
                'image' => $p->thumbnail_path
                    ? Storage::disk('public')->url($p->thumbnail_path)
                    : null,
            ])
            ->all();
    }

    /**
     * @param  class-string<Model>  $model
     */
    private function nextReference(string $model, string $prefix): string
    {
        return Sequence::next((new $model)->getTable(), $prefix);
    }
}
