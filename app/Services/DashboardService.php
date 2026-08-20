<?php

namespace App\Services;

use App\Facades\Setting;
use App\Models\User;
use App\Support\Permissions;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Builds the figures behind the dashboard.
 *
 * Each role gets a different payload, assembled from shared metric helpers so
 * the same number is always calculated the same way wherever it appears.
 *
 * @phpstan-type StatCard array{key: string, label: string, value: float|int, format: string, icon: string, delta: float|null, tone: string}
 * @phpstan-type ListRow array{label: string, meta: string, value: string, tone?: string, image?: string|null}
 * @phpstan-type TrendPoint array{date: string, label: string, total: float}
 * @phpstan-type TrialBalance array{rows: array<int, array{type: string, debit: string, credit: string}>, totalDebit: string, totalCredit: string, balanced: bool}
 * @phpstan-type Payload array{cards: list<StatCard>, salesTrend: list<TrendPoint>|null, lists: array<string, array<int, ListRow>>, trialBalance?: TrialBalance}
 */
class DashboardService
{
    private const WINDOW = 30;

    /**
     * @return array<string, mixed>
     */
    public function for(User $user): array
    {
        $role = $user->getRoleNames()->first() ?? Permissions::AUDITOR;

        $payload = match ($role) {
            Permissions::ADMIN => $this->admin(),
            Permissions::MANAGER => $this->manager(),
            Permissions::ACCOUNTANT => $this->accountant(),
            Permissions::STOREKEEPER => $this->storekeeper(),
            Permissions::SALES => $this->sales($user),
            default => $this->auditor(),
        };

        return [
            'role' => $role,
            'headline' => $this->headline($role),
            'currency' => Setting::string('localisation.currency_symbol'),
            'windowDays' => self::WINDOW,
            ...$payload,
        ];
    }

    private function headline(string $role): string
    {
        return match ($role) {
            Permissions::ADMIN => 'Everything across the business, at a glance.',
            Permissions::MANAGER => 'How trading is going and what needs attention.',
            Permissions::ACCOUNTANT => 'Where the money sits and what is still owed.',
            Permissions::STOREKEEPER => 'What is on the shelves and what needs moving.',
            Permissions::SALES => 'Your counter and invoice activity.',
            default => 'A read-only view of the books and the stock.',
        };
    }

    // ---------------------------------------------------------------- roles

    /**
     * @return Payload
     */
    private function admin(): array
    {
        return [
            'cards' => [
                $this->revenueCard(),
                $this->profitCard(),
                $this->stockValueCard(),
                $this->card('team', 'Active staff', User::where('is_active', true)->count(), 'number', 'users'),
            ],
            'salesTrend' => $this->salesTrend(),
            'lists' => [
                'Top products' => $this->topProducts(),
                'Low stock' => $this->lowStock(),
                'Expiring soon' => $this->expiringBatches(),
                'Recent journal entries' => $this->recentJournals(),
            ],
        ];
    }

    /**
     * @return Payload
     */
    private function manager(): array
    {
        return [
            'cards' => [
                $this->revenueCard(),
                $this->card('orders', 'Orders (30d)', $this->salesQuery()->count(), 'number', 'receipt'),
                $this->averageBasketCard(),
                $this->stockValueCard(),
            ],
            'salesTrend' => $this->salesTrend(),
            'lists' => [
                'Top products' => $this->topProducts(),
                'Stock by warehouse' => $this->stockByWarehouse(),
                'Low stock' => $this->lowStock(),
                'Recent purchases' => $this->recentPurchases(),
            ],
        ];
    }

    /**
     * @return Payload
     */
    private function accountant(): array
    {
        $revenue = (float) $this->salesQuery()->sum('grand_total');
        $expenses = (float) DB::table('expenses')
            ->where('spent_at', '>=', $this->since())
            ->sum('amount');

        return [
            'cards' => [
                $this->revenueCard(),
                $this->card('expenses', 'Expenses (30d)', $expenses, 'money', 'wallet', tone: 'warning'),
                $this->card('net', 'Net result (30d)', $revenue - $expenses, 'money', 'trending',
                    tone: $revenue - $expenses >= 0 ? 'positive' : 'negative'),
                $this->card('cash', 'Cash & bank', $this->cashPosition(), 'money', 'banknote'),
            ],
            'salesTrend' => $this->salesTrend(),
            'lists' => [
                'Receivables outstanding' => $this->receivables(),
                'Payables outstanding' => $this->payables(),
                'Expenses by category' => $this->expensesByCategory(),
                'Recent journal entries' => $this->recentJournals(),
            ],
            'trialBalance' => $this->trialBalanceSummary(),
        ];
    }

    /**
     * @return Payload
     */
    private function storekeeper(): array
    {
        $expiring = DB::table('batches')
            ->where('quantity', '>', 0)
            ->whereBetween('expiry_date', [today()->toDateString(), today()->addDays(30)->toDateString()])
            ->count();

        return [
            'cards' => [
                $this->card('units', 'Units on hand', (float) DB::table('product_stocks')->sum('quantity'), 'number', 'boxes'),
                $this->card('low', 'Below reorder level', count($this->lowStock(100)), 'number', 'alert', tone: 'warning'),
                $this->card('expiring', 'Expiring in 30 days', $expiring, 'number', 'clock', tone: $expiring > 0 ? 'warning' : 'neutral'),
                $this->card('transit', 'Transfers in transit', DB::table('stock_transfers')->where('status', 'in_transit')->count(), 'number', 'truck'),
            ],
            'salesTrend' => null,
            'lists' => [
                'Low stock' => $this->lowStock(),
                'Expiring soon' => $this->expiringBatches(),
                'Stock by warehouse' => $this->stockByWarehouse(),
                'Recent stock movements' => $this->recentMovements(),
            ],
        ];
    }

    /**
     * @return Payload
     */
    private function sales(User $user): array
    {
        $mine = fn () => DB::table('sales')
            ->where('status', 'completed')
            ->where('user_id', $user->id);

        $todayTotal = (float) $mine()
            ->where('sale_date', today()->toDateString())
            ->sum('grand_total');

        $windowTotal = (float) $mine()->where('sale_date', '>=', $this->since())->sum('grand_total');
        $orders = $mine()->where('sale_date', '>=', $this->since())->count();

        return [
            'cards' => [
                $this->card('today', 'Sold today', $todayTotal, 'money', 'receipt'),
                $this->card('mine', 'Sold (30d)', $windowTotal, 'money', 'trending'),
                $this->card('orders', 'Orders (30d)', $orders, 'number', 'cart'),
                $this->card('basket', 'Average basket', $orders > 0 ? $windowTotal / $orders : 0, 'money', 'calculator'),
            ],
            'salesTrend' => $this->salesTrend($user->id),
            'lists' => [
                'Top products' => $this->topProducts(),
                'Top customers' => $this->topCustomers(),
                'Recent sales' => $this->recentSales($user->id),
                'Low stock' => $this->lowStock(),
            ],
        ];
    }

    /**
     * @return Payload
     */
    private function auditor(): array
    {
        $unbalanced = count(DB::select(
            'SELECT journal_entry_id FROM journal_lines GROUP BY journal_entry_id HAVING ABS(SUM(debit) - SUM(credit)) > 0.01'
        ));

        return [
            'cards' => [
                $this->revenueCard(),
                $this->card('entries', 'Journal entries', DB::table('journal_entries')->count(), 'number', 'book'),
                $this->card('unbalanced', 'Unbalanced entries', $unbalanced, 'number', 'scale',
                    tone: $unbalanced === 0 ? 'positive' : 'negative'),
                $this->stockValueCard(),
            ],
            'salesTrend' => $this->salesTrend(),
            'lists' => [
                'Recent journal entries' => $this->recentJournals(),
                'Receivables outstanding' => $this->receivables(),
                'Payables outstanding' => $this->payables(),
                'Stock by warehouse' => $this->stockByWarehouse(),
            ],
            'trialBalance' => $this->trialBalanceSummary(),
        ];
    }

    // -------------------------------------------------------------- helpers

    private function since(): string
    {
        return today()->subDays(self::WINDOW - 1)->toDateString();
    }

    private function salesQuery(?string $from = null, ?string $to = null): Builder
    {
        return DB::table('sales')
            ->where('status', 'completed')
            ->whereBetween('sale_date', [$from ?? $this->since(), $to ?? today()->toDateString()]);
    }

    /**
     * @return StatCard
     */
    private function card(
        string $key,
        string $label,
        float|int $value,
        string $format,
        string $icon,
        ?float $delta = null,
        string $tone = 'neutral',
    ): array {
        return compact('key', 'label', 'value', 'format', 'icon', 'delta', 'tone');
    }

    /**
     * Percentage change against the equivalent preceding window, so "30 days"
     * is always compared with the 30 days before it.
     */
    private function changeVsPreviousWindow(string $column): ?float
    {
        $current = (float) $this->salesQuery()->sum($column);

        $previous = (float) DB::table('sales')
            ->where('status', 'completed')
            ->whereBetween('sale_date', [
                today()->subDays(self::WINDOW * 2 - 1)->toDateString(),
                today()->subDays(self::WINDOW)->toDateString(),
            ])
            ->sum($column);

        if ($previous <= 0.0) {
            return null;
        }

        return round((($current - $previous) / $previous) * 100, 1);
    }

    /**
     * @return StatCard
     */
    private function revenueCard(): array
    {
        return $this->card(
            'revenue',
            'Revenue (30d)',
            (float) $this->salesQuery()->sum('grand_total'),
            'money',
            'banknote',
            $this->changeVsPreviousWindow('grand_total'),
            'positive',
        );
    }

    /**
     * @return StatCard
     */
    private function profitCard(): array
    {
        $revenue = (float) $this->salesQuery()->sum('grand_total');
        $cost = (float) $this->salesQuery()->sum('cost_total');

        return $this->card('profit', 'Gross profit (30d)', $revenue - $cost, 'money', 'trending', null, 'positive');
    }

    /**
     * @return StatCard
     */
    private function stockValueCard(): array
    {
        $value = (float) DB::table('product_stocks')
            ->join('products', 'products.id', '=', 'product_stocks.product_id')
            ->sum(DB::raw('product_stocks.quantity * products.cost_price'));

        return $this->card('stock', 'Stock value', $value, 'money', 'boxes');
    }

    /**
     * @return StatCard
     */
    private function averageBasketCard(): array
    {
        $orders = $this->salesQuery()->count();
        $total = (float) $this->salesQuery()->sum('grand_total');

        return $this->card('basket', 'Average basket', $orders > 0 ? $total / $orders : 0, 'money', 'calculator');
    }

    private function cashPosition(): float
    {
        return (float) DB::table('journal_lines')
            ->join('accounts', 'accounts.id', '=', 'journal_lines.account_id')
            ->whereIn('accounts.code', ['1010', '1020'])
            ->sum(DB::raw('journal_lines.debit - journal_lines.credit'));
    }

    /** @return list<array{date: string, label: string, total: float}> */
    private function salesTrend(?int $userId = null): array
    {
        $query = DB::table('sales')
            ->where('status', 'completed')
            ->where('sale_date', '>=', $this->since())
            ->when($userId, fn ($q) => $q->where('user_id', $userId))
            ->groupBy('sale_date')
            ->orderBy('sale_date')
            ->select('sale_date', DB::raw('SUM(grand_total) as total'));

        $byDate = $query->get()->keyBy(fn ($row) => (string) $row->sale_date);

        $series = [];
        for ($i = self::WINDOW - 1; $i >= 0; $i--) {
            $date = today()->subDays($i);
            $key = $date->toDateString();

            $series[] = [
                'date' => $key,
                'label' => $date->format('j M'),
                'total' => (float) ($byDate[$key]->total ?? 0),
            ];
        }

        return $series;
    }

    /** @return array<int, ListRow> */
    private function topProducts(int $limit = 6): array
    {
        return DB::table('sale_items')
            ->join('products', 'products.id', '=', 'sale_items.product_id')
            ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->where('sales.status', 'completed')
            ->where('sales.sale_date', '>=', $this->since())
            ->groupBy('products.id', 'products.name', 'products.thumbnail_path')
            ->orderByDesc(DB::raw('SUM(sale_items.line_total)'))
            ->limit($limit)
            ->select(
                'products.name',
                'products.thumbnail_path',
                DB::raw('SUM(sale_items.quantity) as qty'),
                DB::raw('SUM(sale_items.line_total) as total'),
            )
            ->get()
            ->map(fn ($row) => [
                'label' => (string) $row->name,
                'meta' => rtrim(rtrim(number_format((float) $row->qty, 2), '0'), '.').' sold',
                'value' => $this->money((float) $row->total),
                'image' => $this->thumb($row->thumbnail_path),
            ])
            ->all();
    }

    /** @return array<int, ListRow> */
    private function lowStock(int $limit = 6): array
    {
        $rows = DB::table('product_stocks')
            ->join('products', 'products.id', '=', 'product_stocks.product_id')
            ->where('products.is_active', true)
            ->groupBy('products.id', 'products.name', 'products.reorder_level', 'products.thumbnail_path')
            ->havingRaw('SUM(product_stocks.quantity) <= products.reorder_level')
            ->orderByRaw('SUM(product_stocks.quantity) ASC')
            ->limit($limit)
            ->select(
                'products.name',
                'products.reorder_level',
                'products.thumbnail_path',
                DB::raw('SUM(product_stocks.quantity) as qty'),
            )
            ->get();

        return $rows->map(fn ($row) => [
            'label' => (string) $row->name,
            'meta' => 'reorder at '.$this->qty((float) $row->reorder_level),
            'value' => $this->qty((float) $row->qty).' left',
            'tone' => (float) $row->qty <= 0 ? 'negative' : 'warning',
            'image' => $this->thumb($row->thumbnail_path),
        ])->all();
    }

    /** @return array<int, ListRow> */
    private function expiringBatches(int $limit = 6): array
    {
        return DB::table('batches')
            ->join('products', 'products.id', '=', 'batches.product_id')
            ->where('batches.quantity', '>', 0)
            ->where('batches.expiry_date', '<=', today()->addDays(30)->toDateString())
            ->orderBy('batches.expiry_date')
            ->limit($limit)
            ->select(
                'products.name',
                'products.thumbnail_path',
                'batches.batch_number',
                'batches.expiry_date',
                'batches.quantity',
            )
            ->get()
            ->map(function ($row) {
                $expiry = Carbon::parse($row->expiry_date);
                $days = (int) today()->diffInDays($expiry, false);

                return [
                    'label' => (string) $row->name,
                    'meta' => 'batch '.(string) $row->batch_number.' · '.$this->qty((float) $row->quantity).' units',
                    'value' => $days < 0
                        ? abs($days).'d overdue'
                        : ($days === 0 ? 'today' : 'in '.$days.'d'),
                    'tone' => $days < 0 ? 'negative' : 'warning',
                    'image' => $this->thumb($row->thumbnail_path),
                ];
            })
            ->all();
    }

    /** @return array<int, ListRow> */
    private function stockByWarehouse(): array
    {
        return DB::table('product_stocks')
            ->join('warehouses', 'warehouses.id', '=', 'product_stocks.warehouse_id')
            ->join('products', 'products.id', '=', 'product_stocks.product_id')
            ->groupBy('warehouses.id', 'warehouses.name')
            ->orderByDesc(DB::raw('SUM(product_stocks.quantity * products.cost_price)'))
            ->select(
                'warehouses.name',
                DB::raw('SUM(product_stocks.quantity) as qty'),
                DB::raw('SUM(product_stocks.quantity * products.cost_price) as value'),
            )
            ->get()
            ->map(fn ($row) => [
                'label' => (string) $row->name,
                'meta' => $this->qty((float) $row->qty).' units',
                'value' => $this->money((float) $row->value),
            ])
            ->all();
    }

    /** @return array<int, ListRow> */
    private function recentMovements(int $limit = 6): array
    {
        return DB::table('stock_movements')
            ->join('products', 'products.id', '=', 'stock_movements.product_id')
            ->join('warehouses', 'warehouses.id', '=', 'stock_movements.warehouse_id')
            ->orderByDesc('stock_movements.moved_at')
            ->limit($limit)
            ->select(
                'products.name',
                'products.thumbnail_path',
                'warehouses.name as warehouse',
                'stock_movements.type',
                'stock_movements.quantity',
                'stock_movements.moved_at',
            )
            ->get()
            ->map(fn ($row) => [
                'label' => (string) $row->name,
                'meta' => str_replace('_', ' ', (string) $row->type).' · '.$row->warehouse,
                'value' => ((float) $row->quantity > 0 ? '+' : '').$this->qty((float) $row->quantity),
                'tone' => (float) $row->quantity > 0 ? 'positive' : 'neutral',
                'image' => $this->thumb($row->thumbnail_path),
            ])
            ->all();
    }

    /** @return array<int, ListRow> */
    private function recentPurchases(int $limit = 6): array
    {
        return DB::table('purchases')
            ->join('suppliers', 'suppliers.id', '=', 'purchases.supplier_id')
            ->orderByDesc('purchases.purchase_date')
            ->limit($limit)
            ->select('purchases.reference', 'purchases.grand_total', 'purchases.purchase_date', 'suppliers.name')
            ->get()
            ->map(fn ($row) => [
                'label' => (string) $row->name,
                'meta' => (string) $row->reference.' · '.Carbon::parse($row->purchase_date)->format('j M'),
                'value' => $this->money((float) $row->grand_total),
            ])
            ->all();
    }

    /** @return array<int, ListRow> */
    private function recentSales(?int $userId = null, int $limit = 6): array
    {
        return DB::table('sales')
            ->leftJoin('customers', 'customers.id', '=', 'sales.customer_id')
            ->when($userId, fn ($q) => $q->where('sales.user_id', $userId))
            ->orderByDesc('sales.sale_date')
            ->orderByDesc('sales.id')
            ->limit($limit)
            ->select('sales.reference', 'sales.grand_total', 'sales.sale_date', 'sales.channel', 'customers.name')
            ->get()
            ->map(fn ($row) => [
                'label' => (string) ($row->name ?? 'Walk-in customer'),
                'meta' => (string) $row->reference.' · '.($row->channel === 'pos' ? 'counter' : 'invoice'),
                'value' => $this->money((float) $row->grand_total),
            ])
            ->all();
    }

    /** @return array<int, ListRow> */
    private function topCustomers(int $limit = 6): array
    {
        return DB::table('sales')
            ->join('customers', 'customers.id', '=', 'sales.customer_id')
            ->where('sales.status', 'completed')
            ->where('sales.sale_date', '>=', $this->since())
            ->groupBy('customers.id', 'customers.name')
            ->orderByDesc(DB::raw('SUM(sales.grand_total)'))
            ->limit($limit)
            ->select('customers.name', DB::raw('COUNT(*) as orders'), DB::raw('SUM(sales.grand_total) as total'))
            ->get()
            ->map(fn ($row) => [
                'label' => (string) $row->name,
                'meta' => $row->orders.' orders',
                'value' => $this->money((float) $row->total),
            ])
            ->all();
    }

    /** @return array<int, ListRow> */
    private function receivables(int $limit = 6): array
    {
        return DB::table('sales')
            ->leftJoin('customers', 'customers.id', '=', 'sales.customer_id')
            ->whereRaw('sales.grand_total > sales.paid_total')
            ->orderByRaw('(sales.grand_total - sales.paid_total) DESC')
            ->limit($limit)
            ->select('sales.reference', 'sales.sale_date', 'customers.name', DB::raw('(sales.grand_total - sales.paid_total) as due'))
            ->get()
            ->map(fn ($row) => [
                'label' => (string) ($row->name ?? 'Walk-in customer'),
                'meta' => (string) $row->reference.' · '.Carbon::parse($row->sale_date)->format('j M'),
                'value' => $this->money((float) $row->due),
                'tone' => 'warning',
            ])
            ->all();
    }

    /** @return array<int, ListRow> */
    private function payables(int $limit = 6): array
    {
        return DB::table('purchases')
            ->join('suppliers', 'suppliers.id', '=', 'purchases.supplier_id')
            ->whereRaw('purchases.grand_total > purchases.paid_total')
            ->orderByRaw('(purchases.grand_total - purchases.paid_total) DESC')
            ->limit($limit)
            ->select('purchases.reference', 'purchases.purchase_date', 'suppliers.name', DB::raw('(purchases.grand_total - purchases.paid_total) as due'))
            ->get()
            ->map(fn ($row) => [
                'label' => (string) $row->name,
                'meta' => (string) $row->reference.' · '.Carbon::parse($row->purchase_date)->format('j M'),
                'value' => $this->money((float) $row->due),
                'tone' => 'negative',
            ])
            ->all();
    }

    /** @return array<int, ListRow> */
    private function expensesByCategory(int $limit = 6): array
    {
        return DB::table('expenses')
            ->leftJoin('expense_categories', 'expense_categories.id', '=', 'expenses.expense_category_id')
            ->where('expenses.spent_at', '>=', $this->since())
            ->groupBy('expense_categories.id', 'expense_categories.name')
            ->orderByDesc(DB::raw('SUM(expenses.amount)'))
            ->limit($limit)
            ->select('expense_categories.name', DB::raw('COUNT(*) as entries'), DB::raw('SUM(expenses.amount) as total'))
            ->get()
            ->map(fn ($row) => [
                'label' => (string) ($row->name ?? 'Uncategorised'),
                'meta' => $row->entries.' entries',
                'value' => $this->money((float) $row->total),
            ])
            ->all();
    }

    /** @return array<int, ListRow> */
    private function recentJournals(int $limit = 6): array
    {
        return DB::table('journal_entries')
            ->join('journal_lines', 'journal_lines.journal_entry_id', '=', 'journal_entries.id')
            ->groupBy('journal_entries.id', 'journal_entries.reference', 'journal_entries.narration', 'journal_entries.entry_date')
            ->orderByDesc('journal_entries.entry_date')
            ->orderByDesc('journal_entries.id')
            ->limit($limit)
            ->select(
                'journal_entries.reference',
                'journal_entries.narration',
                'journal_entries.entry_date',
                DB::raw('SUM(journal_lines.debit) as amount'),
            )
            ->get()
            ->map(fn ($row) => [
                'label' => (string) $row->narration,
                'meta' => (string) $row->reference.' · '.Carbon::parse($row->entry_date)->format('j M'),
                'value' => $this->money((float) $row->amount),
            ])
            ->all();
    }

    /**
     * Balances grouped by account type, which is enough to sanity-check the
     * books without rendering the whole trial balance.
     *
     * @return TrialBalance
     */
    private function trialBalanceSummary(): array
    {
        $rows = DB::table('journal_lines')
            ->join('accounts', 'accounts.id', '=', 'journal_lines.account_id')
            ->groupBy('accounts.type')
            ->orderBy('accounts.type')
            ->select(
                'accounts.type',
                DB::raw('SUM(journal_lines.debit) as debit'),
                DB::raw('SUM(journal_lines.credit) as credit'),
            )
            ->get();

        $totalDebit = (float) $rows->sum('debit');
        $totalCredit = (float) $rows->sum('credit');

        return [
            'rows' => $rows->map(fn ($row) => [
                'type' => ucfirst((string) $row->type),
                'debit' => $this->money((float) $row->debit),
                'credit' => $this->money((float) $row->credit),
            ])->all(),
            'totalDebit' => $this->money($totalDebit),
            'totalCredit' => $this->money($totalCredit),
            'balanced' => abs($totalDebit - $totalCredit) < 0.01,
        ];
    }

    /** Public URL for a stored thumbnail, or null when there is no photo. */
    private function thumb(?string $path): ?string
    {
        return $path !== null && $path !== ''
            ? Storage::disk('public')->url($path)
            : null;
    }

    private function money(float $value): string
    {
        return number_format($value, 2);
    }

    private function qty(float $value): string
    {
        return rtrim(rtrim(number_format($value, 2), '0'), '.');
    }
}
