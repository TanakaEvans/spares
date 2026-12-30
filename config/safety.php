<?php

/** Sign-in and safety (docs/modules/10-system-administration/10.17-safety.md). */
return [
    // Behind a proxy or load balancer: its addresses, so that we see the visitor's own. '*' only when nobody can reach us past it.
    'trusted_proxies' => env('TRUSTED_PROXIES'),

    // Closed outside the addresses of head office. What a shop needs to trade is not in here.
    'office_screens' => ['admin.*', 'auth.*', 'my-business.*', 'imports.*', 'settings.*', 'system.*', 'reports.*', 'finance.*', 'sales.price-lists.*', 'customers.forget'],
    'office_screens_open' => ['finance.petty-cash.*', 'finance.shifts.*', 'finance.receipts.*', 'finance.expenses.*', 'finance.takings.*', 'reports.cashup*', 'my-business.plan*', 'my-business.support*'],

    // Whoever may do one of these must be extra careful (two-step "for those who run the business").
    'runs_the_business' => ['auth.users.index', 'my-business.rules.update', 'admin.company.update', 'finance.payments.store'],

    // What refreshes by itself is not somebody working.
    'not_working' => ['workshop.board.index', 'work.now'],

];
