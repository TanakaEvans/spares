<?php

/*
|--------------------------------------------------------------------------
| Running SparesPro as a business (docs/product/11-platform-console.md)
|--------------------------------------------------------------------------
| Rules and our own details are edited in the console; these are the starting
| values. A plan or one business may have its own value for a rule.
*/

return [
    'rules' => [
        'trial_days' => ['label' => 'Length of the free trial (days)', 'type' => 'int', 'default' => 14],
        'invoice_days_before' => ['label' => 'Send the invoice this many days before it is due', 'type' => 'int', 'default' => 7],
        'remind_days' => ['label' => 'Remind before payment is due (days, with commas)', 'type' => 'days', 'default' => '7,1'],
        'retry_days' => ['label' => 'Try a failed card payment again after (days, with commas)', 'type' => 'days', 'default' => '1,3,7'],
        'limited_after_days' => ['label' => 'Days late before the shop may only sell', 'type' => 'int', 'default' => 14],
        'paused_after_days' => ['label' => 'Days late before the shop may only read', 'type' => 'int', 'default' => 45],
        'keep_data_days' => ['label' => 'Keep data after closing (days)', 'type' => 'int', 'default' => 90],
        'practice_days' => ['label' => 'Remove a practice shop nobody opened for (days)', 'type' => 'int', 'default' => 60],
        'support_hours' => ['label' => 'Longest support visit (hours)', 'type' => 'int', 'default' => 24],
        'staff_discount_pct' => ['label' => 'Discount our staff may give without the owner (%)', 'type' => 'int', 'default' => 10],
        'quiet_days' => ['label' => 'Call a shop that has not worked for (days)', 'type' => 'int', 'default' => 7],
        'offline_days' => ['label' => 'Offline copy on a till expires after (days)', 'type' => 'int', 'default' => 7],
        'fiscal_live' => ['label' => 'Fiscal receipts go to the real tax office (1) or to its test (0)', 'type' => 'int', 'default' => 0],
    ],

    // Our own details, printed on our invoices and on the public site.
    'details' => [
        'company_name' => ['label' => 'Our business name', 'default' => 'SparesPro'],
        'company_address' => ['label' => 'Our address', 'default' => ''],
        'company_email' => ['label' => 'Our email', 'default' => ''],
        'company_phone' => ['label' => 'Our phone or WhatsApp', 'default' => ''],
        'vat_number' => ['label' => 'Our VAT number (empty: we charge no VAT)', 'default' => ''],
        'vat_rate' => ['label' => 'VAT rate (%)', 'default' => '15'],
        'currency' => ['label' => 'Currency sign of our prices (changing it does not change the amounts)', 'default' => 'US$'],
        'bank_name' => ['label' => 'Bank', 'default' => ''],
        'bank_account_name' => ['label' => 'Account name', 'default' => ''],
        'bank_account' => ['label' => 'Account number', 'default' => ''],
        'bank_branch' => ['label' => 'Branch code', 'default' => ''],
        'signup_open' => ['label' => 'New shops can sign up by themselves', 'default' => '0', 'type' => 'bool'],
        'terms_version' => ['label' => 'Version of our terms', 'default' => 'draft'],
        'terms' => ['label' => 'Terms of service', 'default' => '', 'type' => 'text'],
        'privacy' => ['label' => 'Privacy notice', 'default' => '', 'type' => 'text'],
    ],

    // What a plan can limit. Empty = no limit. A sale is never refused because of a limit.
    'limits' => [
        'branches' => 'Branches',
        'users' => 'People who can sign in',
        'storage_mb' => 'Storage (MB)',
        'documents_month' => 'Documents in a month',
    ],

    'year_months' => 10, // a year costs ten months

    // Which console pages each of our roles may use ('*' = all). The owner may do everything.
    'roles' => [
        'owner' => ['*'],
        'billing' => ['today', 'businesses.index', 'businesses.show', 'businesses.note', 'businesses.discount', 'money.*', 'help.index'],
        'support' => ['today', 'businesses.index', 'businesses.show', 'businesses.settings', 'businesses.note', 'businesses.extend-trial', 'businesses.login-link', 'businesses.ask-access', 'businesses.enter', 'businesses.backup', 'businesses.address', 'businesses.address-change', 'businesses.test-copy', 'businesses.service-report', 'help.*', 'health.*', 'fiscal.*', 'announcements.*'],
        'technical' => ['today', 'businesses.index', 'businesses.show', 'businesses.settings', 'businesses.note', 'businesses.backup', 'businesses.address', 'businesses.address-change', 'businesses.test-copy', 'businesses.service-report', 'businesses.ask-access', 'businesses.enter', 'health.*', 'fiscal.*', 'approvals.*'],
        'partner' => ['partner.*'],
    ],

    // While a shop is behind with payment ("limited") these still work: selling and taking money.
    'limited_may' => ['sales.pos*', 'sales.credit-notes.store', 'sales.orders.fulfil', 'sales.laybys.payment', 'sales.laybys.hand-over', 'sales.laybys.cancel', 'finance.receipts.*',
        'workshop.jobs.invoice', 'sales.quotes.convert'],
    // These always work, whatever the state.
    'always_may' => ['login*', 'logout', 'password.*', 'welcome.*', 'my-business.plan', 'my-business.plan.*', 'my-business.support', 'my-business.support.*', 'my-business.data', 'my-business.data.*', 'my-business.licence*', 'admin.backups.*', 'help.*', 'notifications.*', 'support.*', 'verify.*', 'brand.*', 'offline.*', 'sales.pos.offline.send'],

    // Someone from SparesPro let in by the owner may not do these.
    'support_may_not' => ['sales.offline.register', '*.export', '*.csv', 'my-business.plan', 'my-business.plan.*', 'my-business.support', 'my-business.support.*', 'my-business.data', 'my-business.data.*', 'my-business.rules.update', 'my-business.approvals.*', 'my-business.connections.*', 'customers.forget', 'auth.*', 'password.*', 'admin.employees.*', 'imports.*', 'admin.backups.*'],

    // Card payments: none until a provider is chosen (decision D13). A class that implements PaymentGateway.
    'gateway' => env('PLATFORM_PAYMENT_GATEWAY'),

    'rude_words' => ['fuck', 'shit', 'porn', 'nigger', 'kaffir', 'hitler', 'nazi'],
    'throwaway_mail' => ['mailinator.com', 'guerrillamail.com', '10minutemail.com', 'tempmail.com', 'yopmail.com', 'trashmail.com', 'sharklasers.com'],
];
