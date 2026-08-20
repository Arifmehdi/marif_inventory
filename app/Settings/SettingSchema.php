<?php

namespace App\Settings;

use App\Models\Account;
use App\Models\Warehouse;
use Illuminate\Support\Facades\Schema;

/**
 * Every configurable setting, in one place.
 *
 * This single definition drives the defaults, the validation rules and the
 * admin form, so a new setting cannot end up stored but unvalidated, or shown
 * on screen with no default behind it.
 */
class SettingSchema
{
    /**
     * @return array<string, array{label: string, description: string, icon: string, fields: array<string, array<string, mixed>>}>
     */
    public static function groups(): array
    {
        return [
            'company' => [
                'label' => 'Company',
                'description' => 'Who you are. Shown on documents and in the interface.',
                'icon' => 'building',
                'fields' => [
                    'name' => self::field('Business name', 'text', 'StockLedger', required: true,
                        help: 'Replaces the application name throughout the interface.'),
                    // Two logos, because one cannot read well on both a light
                    // and a dark background. Either may be left empty.
                    'logo_light' => self::field('Logo — light mode', 'image', null, width: 'half',
                        help: 'Shown on light backgrounds. Use a dark or coloured mark.'),
                    'logo_dark' => self::field('Logo — dark mode', 'image', null, width: 'half',
                        help: 'Shown on dark backgrounds, including the sign-in panel. Use a light mark.'),
                    'favicon' => self::field('Favicon', 'image', null, width: 'half',
                        help: 'The browser tab icon. Use a square mark rather than a wordmark — it is displayed at 16 pixels.'),
                    'legal_name' => self::field('Legal name', 'text', ''),
                    'email' => self::field('Email', 'text', '', width: 'half'),
                    'phone' => self::field('Phone', 'text', '', width: 'half'),
                    'address' => self::field('Address', 'textarea', ''),
                    'tax_number' => self::field('Tax / VAT number', 'text', '', width: 'half'),
                ],
            ],

            'localisation' => [
                'label' => 'Localisation',
                'description' => 'How money, dates and times are shown.',
                'icon' => 'globe',
                'fields' => [
                    'currency_symbol' => self::field('Currency symbol', 'text', '৳', required: true, width: 'half'),
                    'currency_code' => self::field('Currency code', 'text', 'BDT', required: true, width: 'half',
                        help: 'Three-letter ISO code, used on printed documents.'),
                    'timezone' => self::field('Timezone', 'select', 'UTC', width: 'half',
                        options: self::timezoneOptions()),
                    'date_format' => self::field('Date format', 'select', 'j M Y', width: 'half',
                        options: [
                            ['value' => 'j M Y', 'label' => '5 Feb 2026'],
                            ['value' => 'd/m/Y', 'label' => '05/02/2026'],
                            ['value' => 'm/d/Y', 'label' => '02/05/2026'],
                            ['value' => 'Y-m-d', 'label' => '2026-02-05'],
                        ]),
                ],
            ],

            'inventory' => [
                'label' => 'Inventory',
                'description' => 'Stock warnings and how strictly quantities are enforced.',
                'icon' => 'boxes',
                'fields' => [
                    'expiry_warning_days' => self::field('Expiry warning window', 'number', 30, required: true, width: 'half',
                        help: 'Batches expiring within this many days are flagged.'),
                    'default_warehouse_id' => self::field('Default warehouse', 'select', null, width: 'half',
                        options: self::warehouseOptions(),
                        help: 'Pre-selected on new purchases and sales.'),
                    'allow_negative_stock' => self::field('Allow negative stock', 'boolean', false,
                        help: 'Off means a sale is refused when there is not enough on hand. Turn on only if you record sales before receipts.'),
                ],
            ],

            'sales' => [
                'label' => 'Sales & tax',
                'description' => 'Tax applied to documents, and how references are numbered.',
                'icon' => 'receipt',
                'fields' => [
                    'tax_rate' => self::field('Tax rate (%)', 'number', 5, required: true, width: 'half',
                        help: 'Applied to new purchases and sales. Existing documents keep the rate they were saved with.'),
                    'default_payment_method' => self::field('Default payment method', 'select', 'cash', width: 'half',
                        options: [
                            ['value' => 'cash', 'label' => 'Cash'],
                            ['value' => 'bank', 'label' => 'Bank transfer'],
                            ['value' => 'card', 'label' => 'Card'],
                            ['value' => 'mobile', 'label' => 'Mobile money'],
                        ]),
                    'invoice_prefix' => self::field('Invoice prefix', 'text', 'INV', required: true, width: 'half'),
                    'pos_prefix' => self::field('Counter sale prefix', 'text', 'POS', required: true, width: 'half'),
                    'purchase_prefix' => self::field('Purchase prefix', 'text', 'PO', required: true, width: 'half'),
                ],
            ],

            'accounting' => [
                'label' => 'Accounting',
                'description' => 'Which ledger accounts the automatic postings use.',
                'icon' => 'book',
                'fields' => [
                    'cash_account' => self::field('Cash', 'select', '1010', required: true, width: 'half', options: self::accountOptions()),
                    'bank_account' => self::field('Bank', 'select', '1020', required: true, width: 'half', options: self::accountOptions()),
                    'receivable_account' => self::field('Accounts receivable', 'select', '1100', required: true, width: 'half', options: self::accountOptions()),
                    'payable_account' => self::field('Accounts payable', 'select', '2100', required: true, width: 'half', options: self::accountOptions()),
                    'inventory_account' => self::field('Inventory', 'select', '1200', required: true, width: 'half', options: self::accountOptions()),
                    'cogs_account' => self::field('Cost of goods sold', 'select', '5100', required: true, width: 'half', options: self::accountOptions()),
                    'sales_account' => self::field('Sales revenue', 'select', '4100', required: true, width: 'half', options: self::accountOptions()),
                    'tax_account' => self::field('Tax payable', 'select', '2200', required: true, width: 'half', options: self::accountOptions()),
                    'writeoff_account' => self::field('Stock write-off', 'select', '5600', required: true, width: 'half', options: self::accountOptions()),
                ],
            ],
        ];
    }

    /**
     * Flat map of key => default, e.g. 'sales.tax_rate' => 5.
     *
     * @return array<string, mixed>
     */
    public static function defaults(): array
    {
        $defaults = [];

        foreach (self::groups() as $group => $definition) {
            foreach ($definition['fields'] as $key => $field) {
                $defaults["{$group}.{$key}"] = $field['default'];
            }
        }

        return $defaults;
    }

    /**
     * Validation rules for one group's submitted values.
     *
     * @return array<string, array<int, mixed>>
     */
    public static function rulesFor(string $group): array
    {
        $fields = self::groups()[$group]['fields'] ?? [];
        $rules = [];

        foreach ($fields as $key => $field) {
            // Uploads arrive alongside the values rather than inside them, so
            // they carry their own rules keyed by the field name.
            if ($field['type'] === 'image') {
                $rules[$key] = ['nullable', 'image', 'mimes:jpeg,png,webp,gif,svg', 'max:2048'];
                $rules["remove_{$key}"] = ['boolean'];

                continue;
            }

            $rule = [$field['required'] ? 'required' : 'nullable'];

            $rule[] = match ($field['type']) {
                'number' => 'numeric',
                'boolean' => 'boolean',
                default => 'string',
            };

            if ($field['type'] === 'number') {
                $rule[] = 'min:0';
            }

            if ($field['type'] === 'text' || $field['type'] === 'textarea') {
                $rule[] = 'max:255';
            }

            $rules["values.{$key}"] = $rule;
        }

        return $rules;
    }

    public static function isGroup(string $group): bool
    {
        return array_key_exists($group, self::groups());
    }

    /**
     * @param  array<int, array{value: string|int|null, label: string}>  $options
     * @return array<string, mixed>
     */
    private static function field(
        string $label,
        string $type,
        mixed $default,
        bool $required = false,
        array $options = [],
        ?string $help = null,
        string $width = 'full',
    ): array {
        return compact('label', 'type', 'default', 'required', 'options', 'help', 'width');
    }

    /**
     * @return array<int, array{value: string, label: string}>
     */
    private static function accountOptions(): array
    {
        // Guard the schema against being read before the table exists, which
        // happens during a fresh migrate.
        if (! self::tableReady('accounts')) {
            return [];
        }

        return Account::orderBy('code')
            ->get(['code', 'name'])
            ->map(fn (Account $a) => ['value' => $a->code, 'label' => $a->code.' — '.$a->name])
            ->all();
    }

    /**
     * @return array<int, array{value: string, label: string}>
     */
    private static function warehouseOptions(): array
    {
        if (! self::tableReady('warehouses')) {
            return [];
        }

        return Warehouse::where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (Warehouse $w) => ['value' => (string) $w->id, 'label' => $w->name])
            ->all();
    }

    /**
     * @return array<int, array{value: string, label: string}>
     */
    private static function timezoneOptions(): array
    {
        $zones = ['UTC', 'Asia/Dhaka', 'Asia/Kolkata', 'Asia/Karachi', 'Asia/Dubai',
            'Asia/Singapore', 'Europe/London', 'Europe/Berlin', 'America/New_York',
            'America/Los_Angeles', 'Australia/Sydney'];

        return array_map(fn (string $z) => ['value' => $z, 'label' => str_replace('_', ' ', $z)], $zones);
    }

    private static function tableReady(string $table): bool
    {
        try {
            return Schema::hasTable($table);
        } catch (\Throwable) {
            return false;
        }
    }
}
