<?php

/*
| Fiscal receipts (docs/product/15-fiscalisation.md). One entry for each country
| that has them. Ours, never a shop's: a shop only types what is in its letter.
*/

return [
    // Only for a shop on its own server. On our server the console decides for each shop.
    'live' => (bool) env('FISCAL_LIVE', false),
    'ZW' => [
        'test' => 'https://fdmsapitest.zimra.co.zw',
        'live' => 'https://fdmsapi.zimra.co.zw',
        // As registered with ZIMRA, letter by letter.
        'product' => env('FISCAL_ZW_PRODUCT', 'SparesPro'),
        'version' => env('FISCAL_ZW_VERSION', '1.0'),
        'timeout' => 30, // specification 7.4
        // NOT CONFIRMED: the specification names the messages, not their addresses.
        // Compare with the Swagger page of the test environment before the first message (tasks 23, 23.6).
        'paths' => [
            'verify' => '/Public/v1/{device}/VerifyTaxpayerInformation',
            'register' => '/Public/v1/{device}/RegisterDevice',
            'renew' => '/Device/v1/{device}/IssueCertificate',
            'config' => '/Device/v1/{device}/GetConfig',
            'status' => '/Device/v1/{device}/GetStatus',
            'open' => '/Device/v1/{device}/OpenDay',
            'receipt' => '/Device/v1/{device}/SubmitReceipt',
            'close' => '/Device/v1/{device}/CloseDay',
        ],
    ],
];
