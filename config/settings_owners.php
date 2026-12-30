<?php

/*
|--------------------------------------------------------------------------
| Who owns a setting (docs/product/14-zimbabwe-settings-and-tax.md §14.3)
|--------------------------------------------------------------------------
| Every key of config/settings_registry.php that is not named here belongs to
| the business (and to a branch where per_branch is true).
|
| platform: about the server or our accounts. On a shared server only we change
|           it, in the console; a shop on its own server is its own administrator.
| limits:   the shop decides, but never looser than the value we set in the
|           console. 'min' = not lower, 'max' = not higher (0 means "never", so it is not allowed under a max).
| order:    the groups on the settings screen, in the order an owner thinks.
*/

return [
    'platform' => [
        'backup.retention_days',
        'backup.max_age_hours',
        'ops.scheduler_stale_minutes',
        'ops.disk_warn_free_pct',
        'labels.max_per_print',
        'comms.email_from_address',
        'comms.links_outside',
        'notifications.sms_monthly_cap',
    ],

    'limits' => [
        'security.password_min_length' => 'min',
        'security.password_require_mixed_case' => 'min',
        'security.password_require_number' => 'min',
        'security.password_expiry_days' => 'max',
        'security.max_failed_attempts' => 'max',
        'security.lockout_minutes' => 'min',
        'offline.days_allowed' => 'max',
    ],

    // Declared, but nothing in the system obeys them yet: not shown, so nobody is misled.
    // Each one is connected or taken out in tasks 23 (19.5, 20.5, 21.x).
    'without_effect' => [
        'currency.base', // follows the country
        'comms.sms_sender_id', // needs an SMS company
    ],

    'order' => ['General', 'Tax', 'Currency', 'Sales', 'Customers & Credit', 'Purchasing', 'Inventory', 'Workshop', 'Money',
        'Documents', 'Labels', 'Notifications', 'Communications', 'Security', 'Operations'],
];
