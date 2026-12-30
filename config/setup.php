<?php

/*
| First set-up of a business. A new business starts blank; an installation in a
| shop may fill these in its .env before `migrate --seed`. Never overwrites a
| company or branch that already exists.
*/

return [
    'company' => [
        'name' => env('SETUP_COMPANY_NAME', 'My Business'),
        'email' => env('SETUP_COMPANY_EMAIL'),
        'phone' => env('SETUP_COMPANY_PHONE'),
        'address' => env('SETUP_COMPANY_ADDRESS'),
        'city' => env('SETUP_COMPANY_CITY'),
        'country' => env('SETUP_COMPANY_COUNTRY', 'Zimbabwe'), // or South Africa: gives VAT, currency and words,
    ],
    'branch' => ['code' => env('SETUP_BRANCH_CODE', 'MAIN-01'), 'name' => env('SETUP_BRANCH_NAME', 'Main Branch')],
    'admin' => [
        'create' => true, // the platform turns this off: each owner gets a one-time link instead
        'username' => env('SUPERUSER_USERNAME', 'admin'),
        'email' => env('SUPERUSER_EMAIL', 'admin@sparespro.local'),
        'password' => env('SUPERUSER_PASSWORD', 'password123'),
    ],
    // The in-shop edition (docs/product/08 A3). No public key: no licence is asked for.
    'licence_key' => env('LICENCE_PUBLIC_KEY'),
    'licence_private_key' => env('LICENCE_PRIVATE_KEY'), // on our own server only
    'stamp_key' => env('DOCUMENT_STAMP_KEY'), // of a shop that moved here
    'mysqldump' => env('MYSQLDUMP_PATH'),
];
