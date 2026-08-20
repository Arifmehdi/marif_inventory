<?php

namespace App\Support;

/**
 * Central catalogue of every permission in the system, plus the default
 * role -> permission mapping. Both the seeder and the roles admin screen
 * read from here, so a permission only ever needs adding in one place.
 */
class Permissions
{
    public const ADMIN = 'Admin';

    public const MANAGER = 'Manager';

    public const ACCOUNTANT = 'Accountant';

    public const STOREKEEPER = 'Storekeeper';

    public const SALES = 'Sales';

    public const AUDITOR = 'Auditor';

    /**
     * Permissions grouped by the module they belong to.
     *
     * @return array<string, array<string, string>>
     */
    public static function catalog(): array
    {
        return [
            'Catalogue' => [
                'products.view' => 'View products',
                'products.create' => 'Create products',
                'products.update' => 'Edit products',
                'products.delete' => 'Delete products',
                'categories.manage' => 'Manage categories',
                'brands.manage' => 'Manage brands',
                'units.manage' => 'Manage units of measure',
            ],
            'Warehouses & Stock' => [
                'warehouses.view' => 'View warehouses',
                'warehouses.manage' => 'Manage warehouses',
                'stock.view' => 'View stock levels',
                'stock.adjust' => 'Post stock adjustments',
                'stock.transfer' => 'Transfer stock between warehouses',
                'stock.count' => 'Perform stock counts',
                'batches.view' => 'View batches & expiry',
                'serials.view' => 'View serial numbers',
            ],
            'Purchasing' => [
                'suppliers.view' => 'View suppliers',
                'suppliers.manage' => 'Manage suppliers',
                'purchases.view' => 'View purchases',
                'purchases.create' => 'Create purchases',
                'purchases.update' => 'Edit purchases',
                'purchases.delete' => 'Delete purchases',
                'purchases.approve' => 'Approve & receive purchases',
                'purchase_returns.manage' => 'Manage purchase returns',
            ],
            'Sales' => [
                'customers.view' => 'View customers',
                'customers.manage' => 'Manage customers',
                'sales.view' => 'View sales',
                'sales.create' => 'Create sales',
                'sales.update' => 'Edit sales',
                'sales.delete' => 'Delete sales',
                'sales_returns.manage' => 'Manage sales returns',
                'pos.access' => 'Use the POS counter',
            ],
            'Finance' => [
                'payments.view' => 'View payments',
                'payments.manage' => 'Record & delete payments',
                'expenses.view' => 'View expenses',
                'expenses.manage' => 'Manage expenses',
            ],
            'Accounting' => [
                'accounts.view' => 'View chart of accounts',
                'accounts.manage' => 'Manage chart of accounts',
                'journals.view' => 'View journal entries',
                'journals.create' => 'Post manual journal entries',
                'ledger.view' => 'View general ledger',
                'financial_reports.view' => 'View trial balance, P&L and balance sheet',
            ],
            'Reports' => [
                'reports.inventory' => 'Inventory reports',
                'reports.sales' => 'Sales reports',
                'reports.purchase' => 'Purchase reports',
                'reports.profit' => 'Profit & margin reports',
            ],
            'Administration' => [
                'users.view' => 'View users',
                'users.manage' => 'Create, edit & deactivate users',
                'roles.view' => 'View roles',
                'roles.manage' => 'Create & edit roles and permissions',
                'settings.view' => 'View settings',
                'settings.manage' => 'Change settings',
            ],
        ];
    }

    /**
     * Every permission name as a flat list.
     *
     * @return list<string>
     */
    public static function all(): array
    {
        $names = [];

        foreach (self::catalog() as $permissions) {
            foreach (array_keys($permissions) as $name) {
                $names[] = $name;
            }
        }

        return $names;
    }

    /**
     * Every permission that only reads data - used to build the Auditor role.
     *
     * @return list<string>
     */
    public static function readOnly(): array
    {
        return array_values(array_filter(
            self::all(),
            fn (string $permission) => str_contains($permission, '.view')
                || str_starts_with($permission, 'reports.'),
        ));
    }

    /**
     * Default permissions per role. Admin is handled separately and always
     * receives everything, including permissions added in future releases.
     *
     * @return array<string, list<string>>
     */
    public static function roleMatrix(): array
    {
        $manager = array_values(array_diff(self::all(), [
            'users.manage',
            'roles.manage',
            'settings.manage',
            'accounts.manage',
        ]));

        return [
            self::MANAGER => $manager,

            self::ACCOUNTANT => [
                'products.view',
                'stock.view',
                'batches.view',
                'warehouses.view',
                'suppliers.view',
                'customers.view',
                'purchases.view',
                'sales.view',
                'payments.view',
                'payments.manage',
                'expenses.view',
                'expenses.manage',
                'accounts.view',
                'accounts.manage',
                'journals.view',
                'journals.create',
                'ledger.view',
                'financial_reports.view',
                'reports.inventory',
                'reports.sales',
                'reports.purchase',
                'reports.profit',
            ],

            self::STOREKEEPER => [
                'products.view',
                'products.create',
                'products.update',
                'categories.manage',
                'brands.manage',
                'units.manage',
                'warehouses.view',
                'stock.view',
                'stock.adjust',
                'stock.transfer',
                'stock.count',
                'batches.view',
                'serials.view',
                'suppliers.view',
                'purchases.view',
                'purchases.approve',
                'purchase_returns.manage',
                'reports.inventory',
            ],

            self::SALES => [
                'products.view',
                'stock.view',
                'batches.view',
                'customers.view',
                'customers.manage',
                'sales.view',
                'sales.create',
                'sales.update',
                'sales_returns.manage',
                'pos.access',
                'payments.view',
                'reports.sales',
            ],

            self::AUDITOR => self::readOnly(),
        ];
    }

    /**
     * Short description of what each role is for, shown in the admin UI.
     *
     * @return array<string, string>
     */
    public static function descriptions(): array
    {
        return [
            self::ADMIN => 'Full access to every module, including users, roles and settings.',
            self::MANAGER => 'Runs day-to-day operations and sees all reports, but cannot manage users or roles.',
            self::ACCOUNTANT => 'Owns the books: payments, expenses, the ledger and financial reports.',
            self::STOREKEEPER => 'Handles physical stock - receiving, transfers, adjustments and counts.',
            self::SALES => 'Sells at the counter: POS, sales invoices, returns and customers.',
            self::AUDITOR => 'Read-only access across the whole system for review and audit.',
        ];
    }
}
