<?php

/** Connections to other systems (docs/modules/10-system-administration/10.16-connections.md). */
return [
    // What a key may do => [words, the permission its person must have]
    'scopes' => [
        'parts.read' => ['Read parts', 'inventory.parts.index'],
        'stock.read' => ['Read how many there are', 'inventory.stock.index'],
        'prices.read' => ['Read selling prices', 'sales.price-lists.index'],
        'prices.write' => ['Change selling prices', 'sales.price-lists.items.store'],
        'customers.read' => ['Read customers', 'customers.index'],
        'customers.write' => ['Add and change customers', 'customers.store'],
        'orders.read' => ['Read customer orders', 'sales.orders.index'],
        'orders.write' => ['Make customer orders', 'sales.orders.store'],
        'invoices.read' => ['Read invoices and returns', 'sales.invoices.index'],
        'invoices.write' => ['Make invoices', 'sales.pos.store'],
        'payments.read' => ['Read payments from customers', 'finance.receipts.index'],
        'payments.write' => ['Record payments from customers', 'finance.receipts.store'],
    ],

    'events' => [
        'invoice.posted' => 'An invoice is made', 'credit_note.posted' => 'Goods came back or an invoice was corrected', 'order.created' => 'A customer order is made', 'payment.received' => 'A customer paid on account',
        'customer.changed' => 'A customer is new or changed', 'price.changed' => 'A selling price changed', 'stock.changed' => 'The quantity of a part changed', 'job.completed' => 'A workshop job is finished',
    ],

    // Minutes to wait before each next try of a message.
    'retry_minutes' => [1, 5, 30, 120, 360, 720, 1440],
    'keep_days' => 30,

    // Only for a shop with its own server: a folder other programs may use too.
    'folder' => env('CONNECTIONS_FOLDER'),

    // Shared servers may not call addresses inside our own network. Null: as the server is (tenancy).
    'only_public' => env('CONNECTIONS_ONLY_PUBLIC'),
];
