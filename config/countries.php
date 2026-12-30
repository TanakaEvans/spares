<?php

/*
|--------------------------------------------------------------------------
| Countries (docs/product/14-zimbabwe-settings-and-tax.md §14.3)
|--------------------------------------------------------------------------
| What the law and habit of a country give to every shop in it. A value under
| "dated" has a starting date and a source, newest last. On our shared server a
| change is added in the console under Countries, checked by a second person;
| a shop on its own server gets it with an update of this file.
|
| locked: the shop cannot change these; a law change then reaches every shop on
|         the same day. Other values are only a good start.
*/

return [
    'locked' => ['tax.vat_rate_default'],

    'packs' => [
        'ZW' => [
            'name' => 'Zimbabwe',
            'also' => ['ZIM', 'Republic of Zimbabwe'],
            'timezone' => 'Africa/Harare',
            'currency' => 'USD',
            'currency_symbol' => '$',
            'currencies' => ['USD', 'ZWG', 'ZAR'],
            'rand_is_about' => 0.055, // only to give a new shop labour rates of the right size
            'number_locale' => 'en-ZW',
            'vat_on' => 'total', // VAT is worked out on the total for each rate; without this: line by line
            // Ways to pay beside cash, card and EFT in the currency of the books. `on`: a new shop starts with it.
            'pay_ways' => [
                ['code' => 'cash_zwg', 'name' => 'Cash ZiG', 'method' => 'cash', 'currency' => 'ZWG', 'fiscal' => 'Cash', 'on' => true],
                ['code' => 'ecocash_usd', 'name' => 'EcoCash US$', 'method' => 'eft', 'currency' => 'USD', 'fiscal' => 'MobileWallet', 'reference' => true, 'on' => true],
                ['code' => 'ecocash_zwg', 'name' => 'EcoCash ZiG', 'method' => 'eft', 'currency' => 'ZWG', 'fiscal' => 'MobileWallet', 'reference' => true, 'on' => true],
                ['code' => 'card_zwg', 'name' => 'Card ZiG', 'method' => 'card', 'currency' => 'ZWG', 'fiscal' => 'Card', 'on' => true],
                ['code' => 'eft_zwg', 'name' => 'Bank transfer ZiG', 'method' => 'eft', 'currency' => 'ZWG', 'fiscal' => 'BankTransfer', 'on' => false],
                ['code' => 'innbucks_usd', 'name' => 'InnBucks US$', 'method' => 'eft', 'currency' => 'USD', 'fiscal' => 'MobileWallet', 'reference' => true, 'on' => false],
                ['code' => 'onemoney_zwg', 'name' => 'OneMoney ZiG', 'method' => 'eft', 'currency' => 'ZWG', 'fiscal' => 'MobileWallet', 'reference' => true, 'on' => false],
                ['code' => 'cash_zar', 'name' => 'Cash rand', 'method' => 'cash', 'currency' => 'ZAR', 'fiscal' => 'Cash', 'on' => false],
            ],
            'tax_office' => 'ZIMRA',
            'fiscal' => 'zimra', // receipts must go to the tax office: config/fiscal.php
            'tax_number_label' => 'TIN',
            'vat_number_label' => 'VAT number',
            'privacy_law' => 'Cyber and Data Protection Act',
            'dated' => [
                'tax.vat_rate_default' => [
                    ['from' => '2023-01-01', 'value' => 15, 'source' => 'VAT 15% from this date'],
                    ['from' => '2026-01-01', 'value' => 15.5, 'source' => '2026 national budget: VAT 15.5%'],
                ],
                'money.phone_country_code' => [['from' => '2000-01-01', 'value' => '263', 'source' => 'Telephone code']],
                // Starting amounts in US dollars; the owner changes them freely.
                'money.till_float' => [['from' => '2000-01-01', 'value' => 50, 'source' => 'A start in US dollars']],
                'money.till_bank_when_over' => [['from' => '2000-01-01', 'value' => 500, 'source' => 'A start in US dollars']],
                'money.expense_approval_over' => [['from' => '2000-01-01', 'value' => 100, 'source' => 'A start in US dollars']],
                'money.slip_required_over' => [['from' => '2000-01-01', 'value' => 20, 'source' => 'A start in US dollars']],
                'purchasing.po_approval_threshold' => [['from' => '2000-01-01', 'value' => 2000, 'source' => 'A start in US dollars']],
                'purchasing.invoice_match_min_amount' => [['from' => '2000-01-01', 'value' => 1, 'source' => 'A start in US dollars']],
                'sales.refund_approval_above' => [['from' => '2000-01-01', 'value' => 50, 'source' => 'A start in US dollars']],
                'inventory.correction_approval_above' => [['from' => '2000-01-01', 'value' => 50, 'source' => 'A start in US dollars']],
                'inventory.stock_take_variance_recount_value' => [['from' => '2000-01-01', 'value' => 5, 'source' => 'A start in US dollars']],
                'alerts.refund_above' => [['from' => '2000-01-01', 'value' => 50, 'source' => 'A start in US dollars']],
                'alerts.correction_above' => [['from' => '2000-01-01', 'value' => 100, 'source' => 'A start in US dollars']],
                'alerts.till_short_above' => [['from' => '2000-01-01', 'value' => 5, 'source' => 'A start in US dollars']],
            ],
        ],
        'ZA' => [
            'name' => 'South Africa',
            'also' => ['RSA', 'Republic of South Africa'],
            'timezone' => 'Africa/Johannesburg',
            'currency' => 'ZAR',
            'currency_symbol' => 'R',
            'currencies' => ['ZAR', 'USD'],
            'number_locale' => 'en-ZA',
            'pay_ways' => [
                ['code' => 'cash_usd', 'name' => 'Cash US$', 'method' => 'cash', 'currency' => 'USD', 'on' => false],
            ],
            'tax_office' => 'SARS',
            'tax_number_label' => 'Tax number',
            'vat_number_label' => 'VAT number',
            'privacy_law' => 'POPIA',
            'dated' => [
                'tax.vat_rate_default' => [['from' => '2018-04-01', 'value' => 15, 'source' => 'VAT 15% from this date']],
                'money.phone_country_code' => [['from' => '2000-01-01', 'value' => '27', 'source' => 'Telephone code']],
                'offline.full_invoice_over' => [['from' => '2018-04-01', 'value' => 5000, 'source' => 'VAT Act s20: full tax invoice above R5 000 (already so on this date)']],
            ],
        ],
    ],
];
