<?php

namespace App\Support;

use App\Models\User;

/**
 * The application menu.
 *
 * Items are filtered against the signed-in user's permissions here on the
 * server, so a role never receives links it cannot open. The sidebar simply
 * renders whatever survives.
 */
class Navigation
{
    /**
     * @return list<array{label: string, items: list<array{title: string, href: string, icon: string, permission: string}>}>
     */
    public static function groups(): array
    {
        return [
            [
                'label' => 'Overview',
                'items' => [
                    self::item('Dashboard', 'dashboard', 'layout', ''),
                ],
            ],
            [
                'label' => 'Catalogue',
                'items' => [
                    self::item('Products', 'products.index', 'package', 'products.view'),
                    self::item('Categories', 'categories.index', 'folder', 'products.view'),
                    self::item('Brands', 'brands.index', 'tag', 'products.view'),
                    self::item('Units', 'units.index', 'ruler', 'products.view'),
                ],
            ],
            [
                'label' => 'Stock',
                'items' => [
                    self::item('Stock levels', 'stock.levels', 'boxes', 'stock.view'),
                    self::item('Batches & expiry', 'stock.batches', 'calendar-clock', 'batches.view'),
                    self::item('Serial numbers', 'stock.serials', 'scan-line', 'serials.view'),
                    self::item('Movements', 'stock.movements', 'arrow-left-right', 'stock.view'),
                    self::item('Transfers', 'stock.transfers', 'truck', 'stock.view'),
                    self::item('Warehouses', 'warehouses.index', 'warehouse', 'warehouses.view'),
                ],
            ],
            [
                'label' => 'Purchasing',
                'items' => [
                    self::item('Purchases', 'purchases.index', 'shopping-bag', 'purchases.view'),
                    self::item('Suppliers', 'suppliers.index', 'factory', 'suppliers.view'),
                ],
            ],
            [
                'label' => 'Sales',
                'items' => [
                    self::item('Sales', 'sales.index', 'receipt', 'sales.view'),
                    self::item('Customers', 'customers.index', 'user-round', 'customers.view'),
                ],
            ],
            [
                'label' => 'Finance',
                'items' => [
                    self::item('Payments', 'payments.index', 'banknote', 'payments.view'),
                    self::item('Expenses', 'expenses.index', 'wallet', 'expenses.view'),
                ],
            ],
            [
                'label' => 'Accounting',
                'items' => [
                    self::item('Chart of accounts', 'accounting.accounts', 'book', 'accounts.view'),
                    self::item('Journal entries', 'accounting.journals', 'book-open', 'journals.view'),
                    self::item('Trial balance', 'accounting.trialBalance', 'scale', 'financial_reports.view'),
                ],
            ],
            [
                'label' => 'Administration',
                'items' => [
                    self::item('Users', 'admin.users.index', 'users', 'users.view'),
                    self::item('Roles & permissions', 'admin.roles.index', 'shield-check', 'roles.view'),
                    self::item('Settings', 'settings.application', 'settings', 'settings.view'),
                ],
            ],
        ];
    }

    /**
     * Menu groups the given user may actually reach, with empty groups removed.
     *
     * @return list<array{label: string, items: list<array{title: string, href: string, icon: string, permission: string}>}>
     */
    public static function for(User $user): array
    {
        $groups = [];

        foreach (self::groups() as $group) {
            $items = array_values(array_filter(
                $group['items'],
                fn (array $item) => $item['permission'] === '' || $user->can($item['permission']),
            ));

            if ($items !== []) {
                $groups[] = ['label' => $group['label'], 'items' => $items];
            }
        }

        return $groups;
    }

    /**
     * @return array{title: string, href: string, icon: string, permission: string}
     */
    private static function item(string $title, string $route, string $icon, string $permission): array
    {
        return [
            'title' => $title,
            'href' => route($route, absolute: false),
            'icon' => $icon,
            'permission' => $permission,
        ];
    }
}
