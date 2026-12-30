<?php

namespace Database\Seeders;

use App\Models\GlAccount;
use Illuminate\Database\Seeder;

class ChartOfAccountsSeeder extends Seeder
{
    public function run(): void
    {
        // [code, name, type, category, control_type|null, normal_balance, allow_direct_posting]
        $accounts = [
            // ASSETS
            ['1110', 'Till',                         'asset',     'current_asset', null,        'debit',  true],
            ['1120', 'Bank Account - Main',          'asset',     'current_asset', null,        'debit',  true],
            ['1130', 'Bank Account - Savings',       'asset',     'current_asset', null,        'debit',  true],
            ['1210', 'Trade Debtors Control',        'asset',     'current_asset', 'debtors',   'debit',  false],
            ['1220', 'Allowance for Bad Debts',      'asset',     'current_asset', null,        'credit', true],
            ['1310', 'Inventory Asset',              'asset',     'current_asset', 'inventory', 'debit',  false],
            ['1320', 'Stock In Transit',             'asset',     'current_asset', null,        'debit',  true],
            ['1400', 'Prepayments',                  'asset',     'current_asset', null,        'debit',  true],
            ['1510', 'Property, Plant & Equipment',  'asset',     'non_current',   null,        'debit',  true],
            ['1520', 'Accumulated Depreciation',     'asset',     'non_current',   null,        'credit', true],
            ['1530', 'Motor Vehicles',               'asset',     'non_current',   null,        'debit',  true],

            // LIABILITIES
            ['2110', 'Trade Creditors Control',      'liability', 'current_liability', 'creditors', 'credit', false],
            ['2120', 'GRN Accruals (received not invoiced)', 'liability', 'current_liability', null, 'credit', false],
            ['2210', 'VAT Output',                   'liability', 'tax',           null,        'credit', false],
            ['2220', 'VAT Input',                    'liability', 'tax',           null,        'debit',  false],
            ['2230', 'VAT Control',                  'liability', 'tax',           null,        'credit', true],
            ['2300', 'Lay-by Deposits',              'liability', 'current_liability', null,    'credit', true],
            ['2400', 'Accrued Liabilities',          'liability', 'current_liability', null,    'credit', true],
            ['2510', 'Bank Loan',                    'liability', 'long_term',     null,        'credit', true],

            // EQUITY
            ['3100', 'Share Capital',                'equity',    'equity',        null,        'credit', true],
            ['3200', 'Retained Earnings',            'equity',    'equity',        null,        'credit', true],
            ['3300', 'Opening Balance Equity',       'equity',    'equity',        null,        'credit', true],

            // REVENUE
            ['4100', 'Sales - Parts (Retail)',       'revenue',   'sales',         null,        'credit', false],
            ['4200', 'Sales - Parts (Trade)',        'revenue',   'sales',         null,        'credit', false],
            ['4300', 'Sales - Labour (Workshop)',    'revenue',   'sales',         null,        'credit', false],
            ['4400', 'Sales - Oils & Lubricants',    'revenue',   'sales',         null,        'credit', false],
            ['4900', 'Sales Returns & Allowances',   'revenue',   'sales',         null,        'debit',  false],

            // COST OF GOODS SOLD
            ['5100', 'Cost of Parts Sold',           'expense',   'cogs',          null,        'debit',  false],
            ['5200', 'Cost of Labour (Internal)',    'expense',   'cogs',          null,        'debit',  true],
            ['5300', 'Stock Write-offs',             'expense',   'cogs',          null,        'debit',  false],
            ['5400', 'Warranty Recovery',            'expense',   'cogs',          null,        'credit', true],
            ['5500', 'FX Gain/Loss',                 'expense',   'cogs',          null,        'debit',  false],

            // OPERATING EXPENSES
            ['6000', 'Salaries & Wages',             'expense',   'operating',     null,        'debit',  true],
            ['6100', 'Rent & Occupancy',             'expense',   'operating',     null,        'debit',  true],
            ['6200', 'Motor Vehicle Expenses',       'expense',   'operating',     null,        'debit',  true],
            ['6300', 'Telephone & Internet',         'expense',   'operating',     null,        'debit',  true],
            ['6400', 'Advertising & Marketing',      'expense',   'operating',     null,        'debit',  true],
            ['6500', 'Bank Charges',                 'expense',   'operating',     null,        'debit',  true],
            ['6600', 'Depreciation',                 'expense',   'operating',     null,        'debit',  true],
            ['6700', 'Insurance',                    'expense',   'operating',     null,        'debit',  true],
            ['6800', 'Repairs & Maintenance',        'expense',   'operating',     null,        'debit',  true],
            ['6900', 'Stationery & Printing',        'expense',   'operating',     null,        'debit',  true],
            ['7000', 'Other Operating Expenses',     'expense',   'operating',     null,        'debit',  true],
        ];

        foreach ($accounts as [$code, $name, $type, $category, $controlType, $normalBalance, $allowDirect]) {
            GlAccount::updateOrCreate(['account_code' => $code], [
                'name' => $name,
                'type' => $type,
                'category' => $category,
                'is_control_account' => $controlType !== null,
                'control_type' => $controlType,
                'normal_balance' => $normalBalance,
                'allow_direct_posting' => $allowDirect,
                'is_active' => true,
            ]);
        }

        $this->moneyCentre();
        $this->tradeBasics();
    }

    /** Accounts for exchange deposits, special-order deposits and money earned besides selling. Safe to run again. */
    public function tradeBasics(): void
    {
        foreach ([
            ['2310', 'Exchange Deposits Held', 'liability', 'current_liability', 'credit', 'Exchange deposits'],
            ['2320', 'Customer Order Deposits', 'liability', 'current_liability', 'credit', 'Order deposits'],
            ['4800', 'Other Income', 'revenue', 'sales', 'credit', 'Other income'],
            ['5250', 'Outside Work', 'expense', 'cogs', 'debit', 'Outside work for jobs'],
        ] as [$code, $name, $type, $category, $normal, $plain]) {
            GlAccount::firstOrCreate(['account_code' => $code], ['name' => $name, 'type' => $type, 'category' => $category, 'is_control_account' => false,
                'normal_balance' => $normal, 'allow_direct_posting' => in_array($type, ['revenue', 'expense'], true), 'is_active' => true, 'plain_name' => $plain]);
        }
    }

    /**
     * Accounts and plain names for the Money centre. What the business renamed or hid is left alone,
     * so this may run again on a working database.
     */
    public function moneyCentre(): void
    {
        foreach ([
            ['1115', 'Petty Cash', 'asset', 'current_asset', 'debit'],
            ['3150', "Owner's Loan", 'liability', 'long_term', 'credit'],
            ['3400', "Owner's Drawings", 'equity', 'equity', 'debit'],
            ['6150', 'Electricity & Water', 'expense', 'operating', 'debit'],
            ['6250', 'Transport & Delivery', 'expense', 'operating', 'debit'],
            ['6350', 'Security', 'expense', 'operating', 'debit'],
            ['6750', 'Licences & Permits', 'expense', 'operating', 'debit'],
            ['6850', 'Cleaning', 'expense', 'operating', 'debit'],
            ['6950', 'Cash Over/Short', 'expense', 'operating', 'debit'],
            ['6960', 'Exchange Gain/Loss', 'expense', 'operating', 'debit'],
            ['6970', 'Loss on Things Sold', 'expense', 'operating', 'debit'],
        ] as [$code, $name, $type, $category, $normal]) {
            GlAccount::firstOrCreate(['account_code' => $code], ['name' => $name, 'type' => $type, 'category' => $category, 'is_control_account' => false,
                'normal_balance' => $normal, 'allow_direct_posting' => true, 'is_active' => true]);
        }
        GlAccount::where('account_code', '1110')->where('name', 'Till / Petty Cash')->update(['name' => 'Till']);

        // code => [plain name, icon, shown as a kind of expense, VAT usually in the price]
        foreach ([
            '1110' => ['Till', null, false, false], '1115' => ['Petty cash', null, false, false],
            '1120' => ['Bank', null, false, false], '1130' => ['Savings', null, false, false],
            '2110' => ['Suppliers', null, false, false], '3150' => ['Owner', null, false, false], '3400' => ['Owner took out', null, false, false],
            '6100' => ['Rent', 'home', true, false], '6000' => ['Wages', 'users', true, false],
            '6150' => ['Electricity and water', 'zap', true, true], '6200' => ['Fuel', 'fuel', true, false],
            '6300' => ['Phone and internet', 'phone', true, true], '6800' => ['Repairs', 'wrench', true, true],
            '6500' => ['Bank charges', 'landmark', true, true], '6900' => ['Stationery', 'pencil', true, true],
            '6250' => ['Transport and delivery', 'truck', true, true], '6350' => ['Security', 'shield', true, true],
            '6850' => ['Cleaning', 'sparkles', true, true], '6750' => ['Licences', 'badge', true, false],
            '6700' => ['Insurance', 'umbrella', true, true], '6400' => ['Advertising', 'megaphone', true, true],
            '7000' => ['Other', 'more', true, true], '6950' => ['Till over or short', null, false, false], '6960' => ['Exchange profit or loss', null, false, false],
            '6970' => ['Loss on things sold', null, false, false],
        ] as $code => [$plain, $icon, $show, $vat]) {
            GlAccount::where('account_code', $code)->whereNull('plain_name')
                ->update(['plain_name' => $plain, 'icon' => $icon, 'show_in_expenses' => $show, 'default_vat' => $vat]);
        }
    }
}
