<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class AccountSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // Define a comprehensive list of bank-deposit
        $accounts = [
            // Asset Accounts
            ['account_name' => 'Cash', 'account_type' => 'Asset', 'description' => 'Cash in hand'],
            ['account_name' => 'Bank Accounts', 'account_type' => 'Asset', 'description' => 'Bank account balances'],
            ['account_name' => 'Accounts Receivable', 'account_type' => 'Asset', 'description' => 'Amounts owed by customers'],
            ['account_name' => 'Inventory', 'account_type' => 'Asset', 'description' => 'Goods available for sale'],
            ['account_name' => 'Prepaid Expenses', 'account_type' => 'Asset', 'description' => 'Expenses paid in advance'],
            ['account_name' => 'Land', 'account_type' => 'Fixed Asset', 'description' => 'Cost of land owned by the business'],
            ['account_name' => 'Buildings', 'account_type' => 'Fixed Asset', 'description' => 'Cost of buildings owned'],
            ['account_name' => 'Equipment', 'account_type' => 'Fixed Asset', 'description' => 'Cost of equipment for operations'],
            ['account_name' => 'Vehicles', 'account_type' => 'Fixed Asset', 'description' => 'Cost of business vehicles'],
            ['account_name' => 'Furniture and Fixtures', 'account_type' => 'Fixed Asset', 'description' => 'Cost of furniture and fixtures'],

            // Liability Accounts
            ['account_name' => 'Accounts Payable', 'account_type' => 'Liability', 'description' => 'Amounts owed to suppliers'],
            ['account_name' => 'Accrued Expenses', 'account_type' => 'Liability', 'description' => 'Expenses incurred but not yet paid'],
            ['account_name' => 'Short-term Loans', 'account_type' => 'Liability', 'description' => 'Loans due within one year'],
            ['account_name' => 'Credit Card Payable', 'account_type' => 'Liability', 'description' => 'Credit card balances due'],
            ['account_name' => 'Unearned Revenue', 'account_type' => 'Liability', 'description' => 'Income received but not yet earned'],

            // Equity Accounts
            ['account_name' => 'Owner\'s Capital', 'account_type' => 'Equity', 'description' => 'Owner\'s investment in the business'],
            ['account_name' => 'Owner\'s Draw', 'account_type' => 'Equity', 'description' => 'Owner\'s withdrawals'],
            ['account_name' => 'Retained Earnings', 'account_type' => 'Equity', 'description' => 'Profits retained in the business'],
            ['account_name' => 'Common Stock', 'account_type' => 'Equity', 'description' => 'Equity raised from common stock'],
            ['account_name' => 'Preferred Stock', 'account_type' => 'Equity', 'description' => 'Equity raised from preferred stock'],

            // Revenue Accounts
            ['account_name' => 'Sales Revenue', 'account_type' => 'Revenue', 'description' => 'Income from sales of goods and services'],
            ['account_name' => 'Service Revenue', 'account_type' => 'Revenue', 'description' => 'Income from rendered services'],
            ['account_name' => 'Interest Income', 'account_type' => 'Revenue', 'description' => 'Income from interest earned'],

            // Expense Accounts
            ['account_name' => 'Cost of Goods Sold', 'account_type' => 'Expense', 'description' => 'Cost of inventory sold'],
            ['account_name' => 'Rent Expense', 'account_type' => 'Expense', 'description' => 'Cost of renting premises'],
            ['account_name' => 'Salaries and Wages', 'account_type' => 'Expense', 'description' => 'Payments to employees'],
            ['account_name' => 'Utilities Expense', 'account_type' => 'Expense', 'description' => 'Cost of utilities like water and electricity'],
            ['account_name' => 'Advertising Expense', 'account_type' => 'Expense', 'description' => 'Costs of promoting the business'],

            // Contra Accounts
            ['account_name' => 'Accumulated Depreciation', 'account_type' => 'Contra Asset', 'description' => 'Total depreciation of fixed assets'],
            ['account_name' => 'Allowance for Doubtful Accounts', 'account_type' => 'Contra Asset', 'description' => 'Reduction of bank-deposit receivable due to potential uncollectibility'],

            // Gain and Loss Accounts
            ['account_name' => 'Gain on Sale of Assets', 'account_type' => 'Gain', 'description' => 'Gain from selling assets at more than their book value'],
            ['account_name' => 'Loss on Sale of Assets', 'account_type' => 'Loss', 'description' => 'Loss from selling assets at less than their book value'],
        ];

        // Add timestamps to each account for created_at and updated_at
        array_walk($accounts, function (&$account) {
            $account['opening_balance'] = 0;
            $account['current_balance'] = 0;
            $account['created_at'] = Carbon::now();
            $account['updated_at'] = Carbon::now();
        });

        // Insert data into the database
        DB::table('bank-deposit')->insert($accounts);

    }
}
