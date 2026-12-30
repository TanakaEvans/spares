<?php

/*
|--------------------------------------------------------------------------
| Notifications Centre — event catalogue (10.13)
|--------------------------------------------------------------------------
| Events are DECLARED here (typed, like settings); routing/recipients are
| data in notification_routes. Modules append their events as they land.
| mandatory: recipients cannot mute it. sms_capable: SMS channel allowed.
*/

return [
    'system.backup_failed' => [
        'label' => 'Backup failed',
        'group' => 'System',
        'severity' => 'critical',
        'mandatory' => true,
        'sms_capable' => true,
    ],
    'system.health_check_red' => [
        'label' => 'Health check turned red',
        'group' => 'System',
        'severity' => 'critical',
        'mandatory' => true,
        'sms_capable' => false,
    ],
    'currency.daily_rate_missing' => [
        'label' => 'Exchange rate not captured today',
        'group' => 'Currency',
        'severity' => 'warning',
        'mandatory' => false,
        'sms_capable' => false,
    ],
    'inventory.stock_below_reorder' => [
        'label' => 'Stock below lowest quantity',
        'group' => 'Inventory',
        'severity' => 'warning',
        'mandatory' => false,
        'sms_capable' => false,
    ],
    'purchasing.po_overdue' => [
        'label' => 'Order to supplier past expected date',
        'group' => 'Purchasing',
        'severity' => 'warning',
        'mandatory' => false,
        'sms_capable' => false,
    ],
    'sales.back_order_received' => [
        'label' => 'Back-ordered part received',
        'group' => 'Sales',
        'severity' => 'info',
        'mandatory' => false,
        'sms_capable' => false,
    ],
    'customers.credit_hold_applied' => [
        'label' => 'Customer placed on credit hold',
        'group' => 'Customers',
        'severity' => 'warning',
        'mandatory' => true,
        'sms_capable' => false,
    ],
    'workshop.job_running_late' => [
        'label' => 'A car will not be ready in time',
        'group' => 'Workshop',
        'severity' => 'warning',
        'mandatory' => false,
        'sms_capable' => false,
    ],
    'workshop.job_completed' => [
        'label' => 'Job card completed (customer notification)',
        'group' => 'Workshop',
        'severity' => 'info',
        'mandatory' => false,
        'sms_capable' => true,
    ],
    'money.promise_broken' => [
        'label' => 'Customer did not pay as promised',
        'group' => 'Money',
        'severity' => 'warning',
        'mandatory' => false,
        'sms_capable' => false,
    ],
    'money.bill_due' => [
        'label' => 'Repeating bill is due',
        'group' => 'Money',
        'severity' => 'warning',
        'mandatory' => false,
        'sms_capable' => false,
    ],
    'money.till_high' => [
        'label' => 'Too much money in the till',
        'group' => 'Money',
        'severity' => 'warning',
        'mandatory' => false,
        'sms_capable' => false,
    ],
    'money.customer_over_limit' => [
        'label' => 'Customer owes more than their limit',
        'group' => 'Money',
        'severity' => 'warning',
        'mandatory' => false,
        'sms_capable' => false,
    ],
    'connections.failed' => ['label' => 'Another program does not answer', 'group' => 'System', 'severity' => 'warning', 'mandatory' => false, 'sms_capable' => false],
    'alert.margin' => ['label' => 'Sold too cheap', 'group' => 'Alerts', 'severity' => 'warning', 'mandatory' => false, 'sms_capable' => false],
    'alert.refund' => ['label' => 'Large refund', 'group' => 'Alerts', 'severity' => 'warning', 'mandatory' => false, 'sms_capable' => false],
    'alert.correction' => ['label' => 'Large stock correction', 'group' => 'Alerts', 'severity' => 'warning', 'mandatory' => false, 'sms_capable' => false],
    'sales.online_order' => ['label' => 'New online order', 'group' => 'Sales', 'severity' => 'info', 'mandatory' => false, 'sms_capable' => false],
    'alert.price' => ['label' => 'Price changed', 'group' => 'Alerts', 'severity' => 'warning', 'mandatory' => false, 'sms_capable' => false],
    'alert.short' => ['label' => 'Money missing', 'group' => 'Alerts', 'severity' => 'warning', 'mandatory' => false, 'sms_capable' => false],
    'alert.credit' => ['label' => 'Credit limit raised', 'group' => 'Alerts', 'severity' => 'warning', 'mandatory' => false, 'sms_capable' => false],
    'alert.login' => ['label' => 'Login at a strange hour', 'group' => 'Alerts', 'severity' => 'warning', 'mandatory' => false, 'sms_capable' => false],
];
