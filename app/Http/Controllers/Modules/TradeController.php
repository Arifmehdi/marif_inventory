<?php

namespace App\Http\Controllers\Modules;

use App\Http\Controllers\Concerns\RendersTables;
use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Supplier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Response;

class TradeController extends Controller
{
    use RendersTables;

    public function purchases(Request $request): Response
    {
        $search = $request->string('search')->trim()->value();
        $status = $request->string('status')->trim()->value();

        $rows = DB::table('purchases')
            ->join('suppliers', 'suppliers.id', '=', 'purchases.supplier_id')
            ->join('warehouses', 'warehouses.id', '=', 'purchases.warehouse_id')
            ->when($search, fn ($q) => $q->where(function ($w) use ($search) {
                $w->where('purchases.reference', 'like', "%{$search}%")
                    ->orWhere('suppliers.name', 'like', "%{$search}%");
            }))
            ->when($status, fn ($q) => $q->where('purchases.status', $status))
            ->orderByDesc('purchases.purchase_date')
            ->orderByDesc('purchases.id')
            ->select(
                'purchases.id',
                'purchases.reference',
                'purchases.purchase_date',
                'purchases.status',
                'purchases.grand_total',
                'purchases.paid_total',
                'suppliers.name as supplier',
                'warehouses.name as warehouse',
            )
            ->paginate(15)
            ->withQueryString()
            ->through(function ($r) {
                $due = (float) $r->grand_total - (float) $r->paid_total;

                return [
                    'id' => $r->id,
                    'reference' => $r->reference,
                    'purchase_date' => Carbon::parse($r->purchase_date)->format('j M Y'),
                    'supplier' => $r->supplier,
                    'warehouse' => $r->warehouse,
                    'status' => $r->status,
                    'grand_total' => $this->money((float) $r->grand_total),
                    'due' => $due > 0 ? $this->money($due) : '—',
                    '_tone' => $due > 0 ? 'warning' : null,
                    '_href' => route('purchases.show', $r->id, absolute: false),
                ];
            });

        $payable = (float) DB::table('purchases')
            ->whereRaw('grand_total > paid_total')
            ->sum(DB::raw('grand_total - paid_total'));

        return $this->table(
            title: 'Purchases',
            description: 'Goods bought from suppliers, and what is still owed on them.',
            columns: [
                $this->column('reference', 'Reference'),
                $this->column('purchase_date', 'Date'),
                $this->column('supplier', 'Supplier'),
                $this->column('warehouse', 'Warehouse'),
                $this->column('status', 'Status', 'badge'),
                $this->column('grand_total', 'Total', 'money', 'right'),
                $this->column('due', 'Outstanding', 'money', 'right'),
            ],
            rows: $rows,
            summary: [
                $this->tile('Purchases', (string) DB::table('purchases')->count()),
                $this->tile('Purchased', $this->money((float) DB::table('purchases')->sum('grand_total'))),
                $this->tile('Outstanding', $this->money($payable)),
            ],
            filters: ['search' => $search, 'status' => $status],
            searchPlaceholder: 'Search reference or supplier',
            recordLabel: 'purchase',
            createUrl: route('purchases.create', absolute: false),
            createPermission: 'purchases.create',
        );
    }

    public function suppliers(Request $request): Response
    {
        $search = $request->string('search')->trim()->value();

        $rows = DB::table('suppliers')
            ->leftJoin('purchases', 'purchases.supplier_id', '=', 'suppliers.id')
            ->when($search, fn ($q) => $q->where(function ($w) use ($search) {
                $w->where('suppliers.name', 'like', "%{$search}%")
                    ->orWhere('suppliers.company', 'like', "%{$search}%");
            }))
            ->groupBy('suppliers.id', 'suppliers.name', 'suppliers.company', 'suppliers.email', 'suppliers.phone', 'suppliers.address', 'suppliers.is_active')
            ->orderBy('suppliers.name')
            ->select(
                'suppliers.id',
                'suppliers.name',
                'suppliers.company',
                'suppliers.email',
                'suppliers.phone',
                'suppliers.address',
                'suppliers.is_active',
                DB::raw('COUNT(purchases.id) as orders'),
                DB::raw('COALESCE(SUM(purchases.grand_total - purchases.paid_total), 0) as due'),
            )
            ->paginate(15)
            ->withQueryString()
            ->through(fn ($r) => [
                'id' => $r->id,
                'name' => $r->name,
                'company' => $r->company ?? '—',
                'phone' => $r->phone ?? '—',
                'orders' => (string) $r->orders,
                'due' => (float) $r->due > 0 ? $this->money((float) $r->due) : '—',
                '_tone' => (float) $r->due > 0 ? 'warning' : null,
                '_form' => [
                    'name' => $r->name,
                    'company' => $r->company,
                    'email' => $r->email,
                    'phone' => $r->phone,
                    'is_active' => (bool) $r->is_active,
                ],
            ]);

        return $this->table(
            title: 'Suppliers',
            description: 'Who you buy from, and your balance with each of them.',
            columns: [
                $this->column('name', 'Supplier'),
                $this->column('company', 'Company'),
                $this->column('phone', 'Phone'),
                $this->column('orders', 'Orders', 'number', 'right'),
                $this->column('due', 'You owe', 'money', 'right'),
            ],
            rows: $rows,
            summary: [$this->tile('Suppliers', (string) DB::table('suppliers')->count())],
            filters: ['search' => $search],
            searchPlaceholder: 'Search suppliers',
            fields: [
                $this->field('name', 'Contact name', 'text', required: true, width: 'half'),
                $this->field('company', 'Company', 'text', width: 'half'),
                $this->field('email', 'Email', 'text', width: 'half'),
                $this->field('phone', 'Phone', 'text', width: 'half'),
                $this->field('address', 'Address', 'text', width: 'full'),
                $this->field('is_active', 'Active', 'checkbox'),
            ],
            routes: [
                'store' => route('suppliers.store', absolute: false),
                'update' => route('suppliers.update', ['supplier' => '__ID__'], absolute: false),
                'destroy' => route('suppliers.destroy', ['supplier' => '__ID__'], absolute: false),
            ],
            managePermission: 'suppliers.manage',
            recordLabel: 'supplier',
        );
    }

    public function storeSupplier(Request $request): RedirectResponse
    {
        $supplier = Supplier::create($this->validateParty($request));

        $this->toast("{$supplier->name} was added.");

        return back();
    }

    public function updateSupplier(Request $request, Supplier $supplier): RedirectResponse
    {
        $supplier->update($this->validateParty($request));

        $this->toast("{$supplier->name} was updated.");

        return back();
    }

    public function destroySupplier(Supplier $supplier): RedirectResponse
    {
        if ($supplier->purchases()->exists()) {
            throw ValidationException::withMessages([
                'record' => 'This supplier has purchase history. Deactivate them instead of deleting.',
            ]);
        }

        $name = $supplier->name;
        $supplier->delete();

        $this->toast("{$name} was removed.");

        return back();
    }

    public function sales(Request $request): Response
    {
        $search = $request->string('search')->trim()->value();
        $channel = $request->string('channel')->trim()->value();

        $rows = DB::table('sales')
            ->leftJoin('customers', 'customers.id', '=', 'sales.customer_id')
            ->leftJoin('users', 'users.id', '=', 'sales.user_id')
            ->when($search, fn ($q) => $q->where(function ($w) use ($search) {
                $w->where('sales.reference', 'like', "%{$search}%")
                    ->orWhere('customers.name', 'like', "%{$search}%");
            }))
            ->when($channel, fn ($q) => $q->where('sales.channel', $channel))
            ->orderByDesc('sales.sale_date')
            ->orderByDesc('sales.id')
            ->select(
                'sales.id',
                'sales.reference',
                'sales.sale_date',
                'sales.channel',
                'sales.grand_total',
                'sales.paid_total',
                'sales.cost_total',
                'customers.name as customer',
                'users.name as seller',
            )
            ->paginate(15)
            ->withQueryString()
            ->through(function ($r) {
                $due = (float) $r->grand_total - (float) $r->paid_total;

                return [
                    'id' => $r->id,
                    'reference' => $r->reference,
                    'sale_date' => Carbon::parse($r->sale_date)->format('j M Y'),
                    'customer' => $r->customer ?? 'Walk-in customer',
                    'channel' => $r->channel === 'pos' ? 'counter' : 'invoice',
                    'seller' => $r->seller ?? '—',
                    'grand_total' => $this->money((float) $r->grand_total),
                    'profit' => $this->money((float) $r->grand_total - (float) $r->cost_total),
                    'due' => $due > 0 ? $this->money($due) : '—',
                    '_tone' => $due > 0 ? 'warning' : null,
                    '_href' => route('sales.show', $r->id, absolute: false),
                ];
            });

        $receivable = (float) DB::table('sales')
            ->whereRaw('grand_total > paid_total')
            ->sum(DB::raw('grand_total - paid_total'));

        return $this->table(
            title: 'Sales',
            description: 'Counter sales and invoices, with the margin earned on each.',
            columns: [
                $this->column('reference', 'Reference'),
                $this->column('sale_date', 'Date'),
                $this->column('customer', 'Customer'),
                $this->column('channel', 'Channel', 'badge'),
                $this->column('seller', 'Sold by'),
                $this->column('grand_total', 'Total', 'money', 'right'),
                $this->column('profit', 'Profit', 'money', 'right'),
                $this->column('due', 'Outstanding', 'money', 'right'),
            ],
            rows: $rows,
            summary: [
                $this->tile('Sales', (string) DB::table('sales')->count()),
                $this->tile('Revenue', $this->money((float) DB::table('sales')->sum('grand_total'))),
                $this->tile('Receivable', $this->money($receivable)),
            ],
            filters: ['search' => $search, 'channel' => $channel],
            searchPlaceholder: 'Search reference or customer',
            recordLabel: 'sale',
            createUrl: route('sales.create', absolute: false),
            createPermission: 'sales.create',
        );
    }

    public function customers(Request $request): Response
    {
        $search = $request->string('search')->trim()->value();

        $rows = DB::table('customers')
            ->leftJoin('sales', 'sales.customer_id', '=', 'customers.id')
            ->when($search, fn ($q) => $q->where(function ($w) use ($search) {
                $w->where('customers.name', 'like', "%{$search}%")
                    ->orWhere('customers.company', 'like', "%{$search}%");
            }))
            ->groupBy('customers.id', 'customers.name', 'customers.company', 'customers.email', 'customers.phone', 'customers.address', 'customers.credit_limit', 'customers.is_active')
            ->orderBy('customers.name')
            ->select(
                'customers.id',
                'customers.name',
                'customers.company',
                'customers.email',
                'customers.phone',
                'customers.address',
                'customers.credit_limit',
                'customers.is_active',
                DB::raw('COUNT(sales.id) as orders'),
                DB::raw('COALESCE(SUM(sales.grand_total), 0) as spent'),
                DB::raw('COALESCE(SUM(sales.grand_total - sales.paid_total), 0) as due'),
            )
            ->paginate(15)
            ->withQueryString()
            ->through(fn ($r) => [
                'id' => $r->id,
                'name' => $r->name,
                'company' => $r->company ?? '—',
                'phone' => $r->phone ?? '—',
                'orders' => (string) $r->orders,
                'spent' => $this->money((float) $r->spent),
                'due' => (float) $r->due > 0 ? $this->money((float) $r->due) : '—',
                '_tone' => (float) $r->due > 0 ? 'warning' : null,
                '_form' => [
                    'name' => $r->name,
                    'company' => $r->company,
                    'phone' => $r->phone,
                    'credit_limit' => (float) $r->credit_limit,
                ],
            ]);

        return $this->table(
            title: 'Customers',
            description: 'Who you sell to, what they have spent, and what they still owe.',
            columns: [
                $this->column('name', 'Customer'),
                $this->column('company', 'Company'),
                $this->column('phone', 'Phone'),
                $this->column('orders', 'Orders', 'number', 'right'),
                $this->column('spent', 'Total spent', 'money', 'right'),
                $this->column('due', 'Owes you', 'money', 'right'),
            ],
            rows: $rows,
            summary: [$this->tile('Customers', (string) DB::table('customers')->count())],
            filters: ['search' => $search],
            searchPlaceholder: 'Search customers',
            fields: [
                $this->field('name', 'Customer name', 'text', required: true, width: 'half'),
                $this->field('company', 'Company', 'text', width: 'half'),
                $this->field('email', 'Email', 'text', width: 'half'),
                $this->field('phone', 'Phone', 'text', width: 'half'),
                $this->field('address', 'Address', 'text', width: 'full'),
                $this->field('credit_limit', 'Credit limit', 'money', width: 'half',
                    help: 'How much they may owe at once. Zero means cash only.'),
                $this->field('is_active', 'Active', 'checkbox', width: 'half'),
            ],
            routes: [
                'store' => route('customers.store', absolute: false),
                'update' => route('customers.update', ['customer' => '__ID__'], absolute: false),
                'destroy' => route('customers.destroy', ['customer' => '__ID__'], absolute: false),
            ],
            managePermission: 'customers.manage',
            recordLabel: 'customer',
        );
    }

    public function storeCustomer(Request $request): RedirectResponse
    {
        $customer = Customer::create($this->validateParty($request, withCredit: true));

        $this->toast("{$customer->name} was added.");

        return back();
    }

    public function updateCustomer(Request $request, Customer $customer): RedirectResponse
    {
        $customer->update($this->validateParty($request, withCredit: true));

        $this->toast("{$customer->name} was updated.");

        return back();
    }

    public function destroyCustomer(Customer $customer): RedirectResponse
    {
        if ($customer->sales()->exists()) {
            throw ValidationException::withMessages([
                'record' => 'This customer has sales history. Deactivate them instead of deleting.',
            ]);
        }

        $name = $customer->name;
        $customer->delete();

        $this->toast("{$name} was removed.");

        return back();
    }

    /**
     * Suppliers and customers share the same contact shape.
     *
     * @return array<string, mixed>
     */
    private function validateParty(Request $request, bool $withCredit = false): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'company' => ['nullable', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:64'],
            'address' => ['nullable', 'string', 'max:255'],
            'is_active' => ['boolean'],
            ...$withCredit ? ['credit_limit' => ['nullable', 'numeric', 'min:0']] : [],
        ]);
    }
}
