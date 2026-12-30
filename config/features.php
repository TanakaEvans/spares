<?php

/*
|--------------------------------------------------------------------------
| What a business does (docs/product/03-business-profile.md)
|--------------------------------------------------------------------------
| One entry per switch on Settings › What we do. A switch that is off hides
| its screens from every menu, search and button; nothing is deleted.
|
| default   per business type, or 'branches' = on with more than one branch
| routes    route-name patterns it owns (fnmatch; the longest pattern wins).
|           Leave shared lookups out. *.show and *.print always stay open.
| requires  switches that must be on too
| per_branch  one branch may differ from the rest
|
| New features add their switch here in the same change as their screens.
*/

$everyone = ['spares' => true, 'both' => true, 'workshop' => true];
$nobody = ['spares' => false, 'both' => false, 'workshop' => false];
$shops = ['spares' => true, 'both' => true, 'workshop' => false];

return [
    'sales.counter' => [
        'label' => 'We sell parts over the counter', 'group' => 'Sell', 'default' => $shops, 'per_branch' => true,
        'routes' => ['sales.pos', 'sales.pos.store'],
    ],
    'sales.orders' => [
        'label' => 'We keep parts aside for customers (customer orders)', 'group' => 'Sell', 'default' => $shops,
        'routes' => ['sales.orders.index', 'sales.orders.create', 'sales.orders.store', 'sales.orders.export'],
    ],
    'sales.laybys' => [
        'label' => 'We sell on lay-by', 'group' => 'Sell', 'default' => $shops,
        'routes' => ['sales.laybys.*'],
    ],
    'sales.deliveries' => [
        'label' => 'We deliver goods', 'group' => 'Sell', 'default' => $nobody,
        'routes' => ['sales.delivery-notes.*'],
    ],
    'sales.specials' => [
        'label' => 'We run specials', 'group' => 'Sell', 'default' => $shops,
        'routes' => ['sales.promotions.*'],
    ],
    'sales.loyalty' => [
        'label' => 'We give loyalty points', 'group' => 'Sell', 'default' => $nobody,
        'routes' => ['customers.loyalty.*'],
    ],
    'sales.kits' => [
        'label' => 'We sell service kits (parts sold together as a set)', 'group' => 'Sell', 'default' => $everyone,
        'routes' => ['sales.kits.*'],
    ],
    'sales.cores' => [
        'label' => 'We take a deposit until the customer brings the old unit (batteries, starters)', 'group' => 'Sell', 'default' => $shops,
        'routes' => ['sales.exchange-deposits.*'],
    ],
    'sales.special_orders' => [
        'label' => 'We order parts in for a customer', 'group' => 'Sell', 'default' => $shops, 'requires' => ['sales.orders'],
        'routes' => ['sales.special-orders.*'],
    ],
    'sales.portal' => [
        'label' => 'Customers with an account can order online', 'group' => 'Sell', 'default' => $nobody, 'requires' => ['sales.orders'],
        'help' => 'Garages and fleets log in, see their own prices and what they owe, and order. You say yes or no under Sell, *Online orders*.',
        'routes' => ['sales.online-orders.*'],
    ],
    'sales.send_documents' => [
        'label' => 'We send documents by WhatsApp or email', 'group' => 'Sell', 'default' => $everyone,
        'help' => 'A Send button on quotes, invoices, statements, estimates and orders. WhatsApp opens with the message ready; you press send.',
        'routes' => ['documents.send.*'],
    ],
    'sales.price_rules' => [
        'label' => 'Our prices follow rules: more on some parts, less on others', 'group' => 'Sell', 'default' => $nobody,
        'help' => 'For example: brake parts cost plus 45%, anything above R2 000 cost plus 20%. A price you typed yourself always counts first.',
        'routes' => ['sales.price-rules.*'],
    ],
    'sales.lost_sales' => [
        'label' => 'We keep a list of what customers asked for and we could not sell', 'group' => 'Sell', 'default' => $everyone,
        'routes' => ['inventory.asked-for.*'],
    ],
    'buy.price_updates' => [
        'label' => 'We look at new supplier prices before we use them', 'group' => 'Buy', 'default' => $nobody,
        'help' => 'See what went up or down, and put your own prices right in one go.',
        'routes' => ['suppliers.pricelists.index', 'suppliers.pricelists.changes', 'suppliers.pricelists.selling', 'suppliers.pricelists.destroy'],
    ],
    'buy.imports' => [
        'label' => 'We import from other countries', 'group' => 'Buy', 'default' => $nobody,
        'routes' => ['purchasing.imports.*'],
    ],
    'stock.shelves' => [
        'label' => 'We keep parts on our own shelves', 'group' => 'Stock', 'default' => $shops, 'per_branch' => true,
        'help' => 'Off: you buy a part when a job needs it. The screens for counting, labels, shelves and running low disappear.',
        'routes' => ['inventory.stock.index', 'inventory.overview', 'reports.inventory.low', 'inventory.labels.*', 'inventory.stock-takes.*', 'inventory.adjustments.*', 'inventory.bins.*', 'inventory.reorder.*', 'purchasing.requisitions.create', 'purchasing.requisitions.store', 'purchasing.price-comparison.*',
            'suppliers.approved.*', 'suppliers.performance.*', 'sales.price-lists.*'],
    ],
    'stock.multi_branch' => [
        'label' => 'We move stock between branches', 'group' => 'Stock', 'default' => 'branches',
        'routes' => ['inventory.transfers.*'],
    ],
    'stock.depot' => [
        'label' => 'One branch or store supplies the others', 'group' => 'Stock', 'default' => $nobody, 'requires' => ['stock.multi_branch'],
        'help' => 'Under Stock, *Top up branches*: what each branch needs, a pick list and one delivery. Under Buy, *Order for all branches*. Say on the page of each branch where its stock comes from.',
        'routes' => ['inventory.top-up.*', 'purchasing.group-orders.*'],
    ],
    'stock.bulk_units' => [
        'label' => 'We buy in bulk and sell in small amounts (oil by the litre)', 'group' => 'Stock', 'default' => $everyone,
        'routes' => [],
    ],
    'stock.packed_kits' => [
        'label' => 'We pack kits in boxes before we sell them', 'group' => 'Stock', 'default' => $nobody, 'requires' => ['sales.kits'],
        'routes' => ['inventory.kit-packing.*'],
    ],
    'stock.health' => [
        'label' => 'We want to see which stock earns and which stands still', 'group' => 'Stock', 'default' => $nobody,
        'help' => 'Fast movers, slow and dead stock, and what you have too much or too little of. Under Stock, *Stock health*.',
        'routes' => ['inventory.health.*', 'sales.clear-out.*'],
    ],
    'stock.phone' => [
        'label' => 'We count and receive with a phone', 'group' => 'Stock', 'default' => $nobody, 'requires' => ['stock.shelves'],
        'help' => 'The camera of the phone scans the parts. Two people can count at the same time. Under Stock, *Count with a Phone*.',
        'routes' => ['inventory.phone.*', 'purchasing.grns.phone'],
    ],
    'stock.serials' => [
        'label' => 'We track serial numbers', 'group' => 'Stock', 'default' => $nobody,
        'routes' => ['inventory.serials.*'],
    ],
    'workshop' => [
        'label' => 'We repair cars (job cards)', 'group' => 'Workshop', 'per_branch' => true,
        'default' => ['spares' => false, 'both' => true, 'workshop' => true],
        'routes' => ['workshop.*', 'reports.workshop.*', 'admin.settings.workshop'],
    ],
    'workshop.bookings' => [
        'label' => 'Customers book a day for their car', 'group' => 'Workshop', 'per_branch' => true, 'requires' => ['workshop'], 'default' => $everyone,
        'help' => 'A diary that shows how full each day is. Cars can still come without a booking.',
        'routes' => ['workshop.bookings.*'],
    ],
    'workshop.checklists' => [
        'label' => 'We check each car when it comes and before it leaves', 'group' => 'Workshop', 'per_branch' => true, 'requires' => ['workshop'], 'default' => $nobody,
        'help' => 'What is in the car, scratches and the customer\'s signature. Before it leaves, somebody goes through your own list.',
        'routes' => ['workshop.checks.*'],
    ],
    'workshop.clocking' => [
        'label' => 'Mechanics press start and stop on their own screen', 'group' => 'Workshop', 'per_branch' => true, 'requires' => ['workshop'], 'default' => $nobody,
        'help' => 'On their phone, or on one tablet for everybody with a PIN. You see how long each job really takes.',
        'routes' => ['workshop.my-jobs.*', 'workshop.technicians.pin', 'reports.workshop.utilisation'],
    ],
    'workshop.estimates' => [
        'label' => 'The customer agrees to the price before we start', 'group' => 'Workshop', 'per_branch' => true, 'requires' => ['workshop'], 'default' => $everyone,
        'help' => 'You send an estimate and write down the answer. Work the customer did not agree to is never on the invoice.',
        'routes' => ['workshop.estimates.*'],
    ],
    'workshop.follow_ups' => [
        'label' => 'We remind customers when their car is due', 'group' => 'Workshop', 'per_branch' => true, 'requires' => ['workshop'], 'default' => $everyone,
        'help' => 'Lists of cars to call about: the next service, work you advised, how it was, and the licence disc. Nothing is sent by itself.',
        'routes' => ['workshop.follow-ups.*'],
    ],
    'workshop.incentives' => [
        'label' => 'Mechanics earn something extra for the hours they sell', 'group' => 'Workshop', 'per_branch' => false, 'requires' => ['workshop'], 'default' => $nobody,
        'help' => 'The workshop report works it out from your own rule. It is only a report: nothing is paid by itself.',
        'routes' => [],
    ],
    'workshop.storeroom_issues' => [
        'label' => 'A storeman hands the parts to the mechanics', 'group' => 'Workshop', 'per_branch' => true, 'requires' => ['workshop'], 'default' => $nobody,
        'help' => 'Off: whoever adds a part to a job takes it from the shelf at once.',
        'routes' => [],
    ],
    'workshop.warranty' => [
        'label' => 'We claim failed parts back from suppliers', 'group' => 'Workshop', 'requires' => ['workshop'],
        'default' => $everyone, 'routes' => ['workshop.warranty.*'],
    ],
    'money.vat' => [
        'label' => 'We are registered for VAT', 'group' => 'Money', 'default' => $everyone,
        'help' => 'Off: no VAT on prices and slips, and "Invoice" instead of "Tax invoice". Older documents keep what they showed.',
        'routes' => ['finance.vat.*'],
    ],
    'money.bank_import' => [
        'label' => 'We load the statement of the bank from a file', 'group' => 'Money', 'default' => $nobody,
        'help' => 'The system finds most payments in your books by itself. Under Money, *Bank*.',
        'routes' => ['finance.bank.import.*'],
    ],
    'business.companies' => [
        'label' => 'We have more than one company', 'group' => 'My business', 'default' => $nobody,
        'help' => 'Each with its own VAT number, books and invoice numbers, in one system. Under My business, *Companies*.',
        'routes' => ['admin.companies.*', 'reports.group'],
    ],
    'business.franchise' => [
        'label' => 'Shops of other people work under our name (franchise)', 'group' => 'My business', 'default' => $nobody,
        'help' => 'You set the parts and prices; each shop pays a part of its sales. Under Reports, *Franchise fees*. Fill in the fee on the page of the branch.',
        'routes' => ['reports.franchise-fees', 'reports.franchise-fees.*'],
    ],
    'business.approvals' => [
        'label' => 'Large amounts need the yes of more than one person', 'group' => 'My business', 'default' => $nobody,
        'help' => 'For example: the branch manager above 5 000, and also the owner above 50 000. Under My business, *Business Rules*.',
        'routes' => ['my-business.rules.steps.*'],
    ],
    'business.connections' => [
        'label' => 'Other programs work together with SparesPro (webshop, accounting, reports)', 'group' => 'My business', 'default' => $nobody,
        'help' => 'Give each program its own key and say what it may do. Under My business, *Integrations*.',
        'routes' => ['my-business.connections.*'],
    ],
    'business.work_account' => [
        'label' => 'People sign in with their work account (Microsoft, Google)', 'group' => 'My business', 'default' => $nobody,
        'help' => 'For a business that already has such accounts. Under My business, *Sign-in and safety*.',
        'routes' => [],
    ],
    'business.alerts' => [
        'label' => 'Tell me when something unusual happens', 'group' => 'My business', 'default' => $everyone,
        'help' => 'Sold below cost, a large refund, money missing, a price changed: on the bell and under Home, *Alerts*.',
        'routes' => ['my-business.alerts.*'],
    ],
    'money.shifts' => [
        'label' => 'Each cashier counts their own drawer (shifts)', 'group' => 'Money', 'default' => $nobody, 'per_branch' => true,
        'help' => 'Nobody sells at the till before they counted the drawer. At the end you see who is short.',
        'routes' => ['finance.shifts.*'],
    ],
    'money.departments' => [
        'label' => 'We want to see the result of each department', 'group' => 'Money', 'default' => $nobody,
        'help' => 'Counter, workshop, office: income and costs side by side.',
        'routes' => ['finance.reports.departments'],
    ],
    'money.budgets' => [
        'label' => 'We make a budget', 'group' => 'Money', 'default' => $nobody,
        'help' => 'What you plan to earn and spend, beside what really happened.',
        'routes' => ['finance.budgets.*', 'finance.reports.budget'],
    ],
    'money.assets' => [
        'label' => 'We keep a list of things we own', 'group' => 'Money', 'default' => $nobody,
        'help' => 'Cars, lifts, computers. Each month a part of the price becomes a cost by itself.',
        'routes' => ['finance.assets.*'],
    ],
    'money.standing_entries' => [
        'label' => 'Entries that repeat, costs paid ahead, bills still to come', 'group' => 'Money', 'default' => $nobody,
        'help' => 'For whoever keeps the books.',
        'routes' => ['finance.standing-entries.*'],
    ],
    'money.accountant_export' => [
        'label' => 'Our accountant works in another program (Sage, Xero, Excel)', 'group' => 'Money', 'default' => $nobody,
        'help' => 'The whole month in one file, and journals their program can read. Under Money, *For the Accountant*.',
        'routes' => ['finance.accountant.*'],
    ],
    'money.fiscal' => [
        'label' => 'Our receipts go to the tax office by themselves (fiscal receipts)', 'group' => 'Money', 'default' => $nobody, 'country' => 'fiscal',
        'help' => 'After this, connect each branch under Tax.',
        'routes' => ['my-business.fiscal', 'my-business.fiscal.*'],
    ],
    'money.full_books' => [
        'label' => 'Show the accountant’s screens (journals, trial balance, accounts)', 'group' => 'Money', 'default' => $everyone,
        'routes' => ['finance.journals.*', 'finance.gl.*', 'finance.coa.*', 'finance.reports.trial-balance'],
    ],
];
