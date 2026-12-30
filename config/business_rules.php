<?php

/*
|--------------------------------------------------------------------------
| Rules (docs/product/12-owners-office.md §12.7)
|--------------------------------------------------------------------------
| Each rule is one sentence on My business > Rules. {value} is the setting the
| owner fills in; `on` is the switch (none: always on); `approve` is the
| permission of whoever may say yes above it. The values themselves live in
| config/settings_registry.php, so every change is recorded like any setting.
*/

return [
    'discount' => [
        'group' => 'Selling',
        'sentence' => 'Up to {value} discount may be given without asking. More needs approval at the till.',
        'value' => 'sales.max_discount_without_approval',
        'approve' => 'sales.pos.approve-discount',
    ],
    'low_price' => [
        'group' => 'Selling',
        'sentence' => 'Selling a part for less than its cost plus {value} needs approval at the till.',
        'value' => 'sales.minimum_markup_pct',
        'on' => 'rules.low_price',
        'approve' => 'sales.pos.approve-discount',
    ],
    'refund' => [
        'group' => 'Selling',
        'sentence' => 'Giving back more than {value} in cash needs approval.',
        'value' => 'sales.refund_approval_above',
        'on' => 'rules.refund',
        'approve' => 'approve.refunds',
    ],
    'late_customers' => [
        'group' => 'Customers who owe us',
        'sentence' => 'A customer who is more than {value} days late cannot buy on account.',
        'value' => 'sales.stop_credit_after_days',
        'on' => 'rules.late_customers',
    ],
    'credit_limit' => [
        'group' => 'Customers who owe us',
        'sentence' => 'A credit limit above {value} for a customer waits for approval.',
        'value' => 'sales.credit_limit_approval_above',
        'on' => 'rules.credit_limit',
        'approve' => 'approve.credit-limits',
    ],
    'supplier_order' => [
        'group' => 'Buying',
        'sentence' => 'An order to a supplier above {value} waits for approval.',
        'value' => 'purchasing.po_approval_threshold',
        'on' => 'rules.supplier_order',
        'approve' => 'approve.orders',
    ],
    'over_receipt' => [
        'group' => 'Buying',
        'sentence' => 'Up to {value} more than was ordered may be received without asking.',
        'value' => 'purchasing.grn_over_receive_tolerance_pct',
        'approve' => 'purchasing.orders.transition',
        'steps' => false, // no amount to compare
    ],
    'requisition' => [
        'group' => 'Buying',
        'sentence' => 'A purchase requisition above {value} waits for approval.',
        'value' => 'purchasing.requisition_approval_above',
        'on' => 'rules.requisition',
        'approve' => 'approve.requisitions',
    ],
    'orders_from_request' => [
        'group' => 'Buying',
        'sentence' => 'Orders to suppliers are made only from a requisition, a job, a customer order or a part that runs low.',
        'on' => 'rules.orders_from_request',
    ],
    'stock_correction' => [
        'group' => 'Stock',
        'sentence' => 'A stock correction worth more than {value} waits for approval.',
        'value' => 'inventory.correction_approval_above',
        'on' => 'rules.stock_correction',
        'approve' => 'approve.stock-corrections',
    ],
    'expense' => [
        'group' => 'Spending',
        'sentence' => 'An expense above {value} needs approval.',
        'value' => 'money.expense_approval_over',
        'on' => 'rules.expense',
        'approve' => 'approve.expenses',
    ],
    'slip' => [
        'group' => 'Spending',
        'sentence' => 'An expense above {value} needs a photo of the slip.',
        'value' => 'money.slip_required_over',
        'on' => 'rules.slip',
    ],
    'markup' => [
        'group' => 'Prices',
        'sentence' => 'A part without its own price sells at cost plus {value}.',
        'value' => 'sales.default_markup_pct',
        'on' => 'sales.auto_price_from_cost',
    ],
    'quote' => [
        'group' => 'Prices',
        'sentence' => 'A quote is good for {value} days.',
        'value' => 'sales.quote_expiry_days',
    ],
    'own_work' => [
        'group' => 'Approving',
        'sentence' => 'Who may approve something can also approve their own work.',
        'on' => 'approvals.own_work',
    ],
    'remind' => [
        'group' => 'Approving',
        'sentence' => 'Who has not answered after {value} hours is asked again. 0 is never.',
        'value' => 'approvals.remind_after_hours',
    ],
];
