# Tasks — Phase 27: Purchase requisitions

> **Approved 2026-12-23.** Spec: [product/18](../product/18-purchase-requisitions.md). `[x]` needs automated tests and a functional pass.

- [x] 27.0 Owner approves the plan and answers the three decisions (§18.11) — done 2026-12-23
- [x] 27.1 Data: two tables, `purchase_order_lines.requisition_line_id`, models, branch scope, audit trail — done 2026-12-23
- [x] 27.2 `RequisitionService`: save, send, take back, cancel, statuses worked out from the orders — done 2026-12-23
- [x] 27.3 Approval: rule `requisition`, yes and no with a reason, unknown cost always waits, messages to who asked — done 2026-12-23
- [x] 27.4 Permissions: two lines on the roles page, defaults per role, own or all requisitions, cost hidden — done 2026-12-23
- [x] 27.5 Screens: list with views, new and change, the requisition page, print — done 2026-12-23
- [x] 27.6 *What to Order*: block *Staff asked for these*; `createOrders()` accepts approved lines only, never twice — done 2026-12-23
- [x] 27.7 Rule *orders only from a request* (off): hides and refuses *New order* — done 2026-12-23
- [x] 27.8 Menu number, Home button, Purchase Overview, search, page guides, what's new — done 2026-12-23
- [x] 27.9 Docs: 3.1, 17 §17.4, module map, procure-to-pay workflow, AGENTS.md — done 2026-12-23

## Tests that must pass
- [x] A clerk asks, the manager says yes, the buyer orders from two suppliers, both deliveries come in: status *Done*, stock and books right, System check green
- [x] No with a reason → changed → sent again → approved
- [x] An unapproved line cannot be ordered, also not by a request made by hand; the same line cannot be ordered twice by two buyers at once
- [x] A cancelled order puts its lines back; a part delivery leaves the rest open; rejected goods stay open
- [x] A large order from an approved requisition still waits for its own approval
- [x] A clerk sees only their own, no costs, and no other branch
- [x] Jobs and customer orders work as before and are never ordered twice
- [x] The whole suite, both ways; then the same walk through the screens on the test copy — done 2026-12-23
