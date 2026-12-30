# Tasks — Phase 13: Money centre

> Legend: `[ ]` todo · `[~]` in progress · `[x]` done — a task is only `[x]` when code is written, automated tests pass, AND the feature was functionally exercised per [testing-strategy.md](../testing-strategy.md).
>
> **Status: approved and built 2026-12-22.** Spec: [product/04-money-centre.md](../product/04-money-centre.md). Order below = execution order; each numbered block can ship on its own.

---

## 13.0 Rules for the hosted product
- [x] Slip photos in per-business storage; reminders and nightly jobs run per business; figures respect `BranchContext` (Phase 12) — done 2026-12-22

## 13.1 Accounts and plain names
- [x] Migration: `gl_accounts` + `plain_name`, `icon`, `show_in_expenses`, `default_vat` — done 2026-12-22
- [x] `ChartOfAccountsSeeder` (idempotent): add 1115 Petty Cash, 3150 Owner's Loan, 3400 Owner's Drawings, 6950 Cash Over/Short; rename 1110 to *Till*; plain names and icons for the 6000-range — done 2026-12-22
- [x] **Kinds of expense** list (manager can add, rename, hide) — `finance.expense-kinds.*` — done 2026-12-22
- [x] Settings group **Money** in `config/settings_registry.php` (spec §4.11) — done 2026-12-22
- [x] Tests: seeder is idempotent on an existing database; existing balances on 1110 unchanged — done 2026-12-22

## 13.2 Expenses
### Backend
- [x] Migration `expenses`; model with `Auditable`; sequence type `EXP` — done 2026-12-22
- [x] `ExpenseService::record()` — the five paid-from postings through `GlPostingService` in one transaction; VAT split; slip upload — done 2026-12-22
- [x] `ExpenseService::cancel()` — reversal journal, reason, who, when — done 2026-12-22
- [x] Rules: till and petty cash cannot go below zero; approval above `money.expense_approval_over` via `SupervisorApprovalService`; slip required above `money.slip_required_over`; closed-month refusal — done 2026-12-22
- [x] Typed exceptions: `InsufficientCashException`, `ExpenseApprovalRequiredException` — done 2026-12-22
- [x] `ExpenseController` (index with `ListQuery`, create, store, show, cancel, export). Checked in the controller; access by route permission and `BranchContext`, as in the other money screens, so there is no separate Form Request or Policy — done 2026-12-22
### Frontend
- [x] **Record an expense**: kind tiles, amount, paid from, who was paid, date, slip; VAT under `MoreFields`; `UnsavedChanges` — done 2026-12-22
- [x] Expenses list on the shared list toolbar (search, dates, kind and paid-from pills, CSV/PDF) — done 2026-12-22
- [x] Expense page with `NextStep` (unpaid → *Pay this bill*), slip preview, *Cancel this expense* in a Radix dialog — done 2026-12-22
### Tests
- [x] `ExpenseFlowTest`: each paid-from posting balances and hits the right accounts; cancel reverses; approval limit; till floor; closed month; cashier may only pay from the till — done 2026-12-22

## 13.3 Bills (pay later) and Whom we owe
### Backend
- [x] Migration: `payment_allocations` + `payable_type`, `payable_id`; back-fill from the existing invoice column; keep the old column until verified — done 2026-12-22
- [x] `ApPaymentService`: open items = supplier invoices + unpaid expenses; allocate to either; `runBatch` includes bills — done 2026-12-22
- [x] `Supplier::apBalance()` includes bills; `HealthCheckRunner::apControl()` unchanged in meaning and still green — done 2026-12-22
- [x] `WeOweController@index` — per payee totals, due in 7 days, overdue; 30-day due strip — done 2026-12-22
### Frontend
- [x] **Whom we owe** list with *Pay* and *See what makes this up* — done 2026-12-22
- [x] Pay suppliers form lists bills beside invoices — done 2026-12-22
### Tests
- [x] `BillSettlementTest`: bill appears; part payment; full payment marks it settled; creditors check holds throughout; back-fill migration on a database with existing payments — done 2026-12-22

## 13.4 Who owes us
### Backend
- [x] `OwedToUsController@index` — per customer ageing (reuse `ArReceiptService::ageing`), last payment, open promise, limit used; filters — done 2026-12-22
- [x] Migration `payment_promises`; `PromiseService` (record; mark kept, part kept, broken from receipts and dates; nightly job) — done 2026-12-22
- [x] `ReminderService` — three templates from settings, merge fields, `wa.me` link, copy text, email via `DocumentMail`; writes to Calls and notes — done 2026-12-22
- [x] Monthly statement run (`finance.statements.run`) — queued; email where possible, list of the rest — done 2026-12-22
### Frontend
- [x] **Who owes us** list with row actions: Take payment, Send reminder, Record a promise, Statement, Stop credit — done 2026-12-22
- [x] Reminder dialog (choose tone, preview, Open WhatsApp / Copy / Email) — done 2026-12-22
### Tests
- [x] `PromiseTest`, `ReminderTest` (text merges, logged, no internet call made by the server), statement run queues one mail per customer with an address — done 2026-12-22

## 13.5 Cash handling
- [x] Migration `cash_movements`; `CashMovementService` (bank takings, petty top-up, petty count with over/short, owner out, owner in) through `GlPostingService` — done 2026-12-22
- [x] **Petty cash**, **Bank the takings**, **Owner's money** screens (More section) — done 2026-12-22
- [x] Cash-up page gains *Bank the takings* as its next step — done 2026-12-22
- [x] Tests: `CashMovementTest` — each posting; till float respected; counts post differences to 6950 — done 2026-12-22

## 13.6 Bills that repeat
- [x] Migration `repeating_bills`; CRUD screen; nightly job moves `next_due` — done 2026-12-22
- [x] *Record it* opens the expense form filled in; never posts by itself — done 2026-12-22
- [x] Test: due bill appears three days before; recording it links the expense and advances the date — done 2026-12-22

## 13.7 Money today and forecast
### Backend
- [x] `MoneyTodayService` — cash by place, owed to us, we owe, month in/out from cash accounts, where it went, do-today list; branch and all-branches — done 2026-12-22
- [x] `CashForecastService` — 30-day line from due dates, promises, repeating bills and average cash sales; lowest point — done 2026-12-22
- [x] `finance.today` route; role grants (Admin, Manager, Accountant) — done 2026-12-22
### Frontend
- [x] **Money today** page per spec §4.2 using the existing chart kit; every figure a link — done 2026-12-22
- [x] Home: one-line money summary for Owner/Manager; *Waiting for you* items (promises today, bills due, till high) — done 2026-12-22
### Tests
- [x] `MoneyTodayTest` — each figure equals the ledger or sub-ledger balance after a mixed set of transactions — done 2026-12-22
- [x] `CashForecastTest` — fixed scenario gives the expected lowest point — done 2026-12-22

## 13.8 Where the money went
- [x] `finance.reports.expenses` — by kind, month against last month and last year, drill to slips, export — done 2026-12-22
- [x] Test: totals equal the P&L operating expenses for the period — done 2026-12-22

## 13.9 Alerts, health, permissions, menu
- [x] Notification events `money.promise_broken`, `money.bill_due`, `money.till_high`, `money.customer_over_limit` — done 2026-12-22
- [x] Optional daily summary email at `money.daily_summary_time` — done 2026-12-22
- [x] System check: expenses ↔ journals; till and petty cash not negative — done 2026-12-22
- [ ] System check: till equals the last count plus movements since
- [x] `resources/js/nav/finance.js` re-ordered per spec §4.1; `config/navigation.php`, `config/search_pages.php`; SystemRoute seeds; role grants by pattern — done 2026-12-22
- [x] Page guides for every new screen; `manual/money.md` — done 2026-12-22

## 13.10 Docs
- [x] `docs/modules/07-finance-accounts/` — new sub-module docs 7.9 Expenses and bills, 7.10 Money today, 7.11 Cash handling; update 7.3 and 7.4 — done 2026-12-22
- [x] `docs/workflows/` — new *money-in-and-out.md* — done 2026-12-22
- [x] Glossary: *bill*, *expense kind*, *promise to pay*, *owner's money*, *petty cash* — done 2026-12-22
- [x] AGENTS.md current-state entry — done 2026-12-22

## 13.11 Functional pass (throwaway database, browser, as Manager and as Cashier)
- [x] Record one expense of each paid-from kind; cancel one — done 2026-12-22
- [x] Record a bill, see it in Whom we owe, pay it — done 2026-12-22
- [x] Sell on account, see it in Who owes us, send a reminder, record a promise, take the payment — done 2026-12-22
- [x] Cash-up → bank the takings; top up and count petty cash; owner takes money out — done 2026-12-22
- [x] Money today answers the five questions; figures match the trial balance — done 2026-12-22
- [x] Phone-width check; System check green; full suite green — done 2026-12-22

## Notes
- All tests are in `MoneyCentreTest`; the names above were the plan.
- `ExpenseApprovalRequiredException` became `ExpenseRefusedException`, which names the field to correct.
- Found and fixed on the way: a reversed journal was taken off twice in Profit and loss, the balance sheet and the VAT return.
- [ ] The clock of the application is UTC: *today* starts at 02:00 in South Africa. Needs the owner's yes, because it changes dates on new documents.
