<?php

namespace Database\Seeders;

use App\Models\Account;
use Illuminate\Database\Seeder;

class ChartOfAccountsSeeder extends Seeder
{
    /**
     * A standard small-trader chart of accounts.
     *
     * Codes follow the usual 1000/2000/3000/4000/5000 blocks so the trial
     * balance and the financial statements can group by the leading digit.
     */
    public function run(): void
    {
        $accounts = [
            // Assets
            ['1000', 'Assets', 'asset', 'debit', null],
            ['1010', 'Cash on Hand', 'asset', 'debit', '1000'],
            ['1020', 'Bank Account', 'asset', 'debit', '1000'],
            ['1100', 'Accounts Receivable', 'asset', 'debit', '1000'],
            ['1200', 'Inventory', 'asset', 'debit', '1000'],

            // Liabilities
            ['2000', 'Liabilities', 'liability', 'credit', null],
            ['2100', 'Accounts Payable', 'liability', 'credit', '2000'],
            ['2200', 'Tax Payable', 'liability', 'credit', '2000'],

            // Equity
            ['3000', 'Equity', 'equity', 'credit', null],
            ['3100', 'Owner Capital', 'equity', 'credit', '3000'],
            ['3200', 'Retained Earnings', 'equity', 'credit', '3000'],

            // Income
            ['4000', 'Income', 'income', 'credit', null],
            ['4100', 'Sales Revenue', 'income', 'credit', '4000'],
            ['4200', 'Other Income', 'income', 'credit', '4000'],

            // Expenses
            ['5000', 'Expenses', 'expense', 'debit', null],
            ['5100', 'Cost of Goods Sold', 'expense', 'debit', '5000'],
            ['5200', 'Salaries & Wages', 'expense', 'debit', '5000'],
            ['5300', 'Rent', 'expense', 'debit', '5000'],
            ['5400', 'Utilities', 'expense', 'debit', '5000'],
            ['5500', 'Transport & Freight', 'expense', 'debit', '5000'],
            ['5600', 'Stock Write-off', 'expense', 'debit', '5000'],
            ['5700', 'Other Expenses', 'expense', 'debit', '5000'],
        ];

        foreach ($accounts as [$code, $name, $type, $normal, $parentCode]) {
            $parentId = $parentCode
                ? Account::where('code', $parentCode)->value('id')
                : null;

            Account::updateOrCreate(
                ['code' => $code],
                [
                    'name' => $name,
                    'type' => $type,
                    'normal_balance' => $normal,
                    'parent_id' => $parentId,
                    'is_system' => true,
                    'is_active' => true,
                ]
            );
        }
    }
}
