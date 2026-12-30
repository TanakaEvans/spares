# 4. Money centre (Phase 13)

> Part of the [product plan](README.md). Status: proposed. Tasks: [tasks/16-money-centre.md](../tasks/16-money-centre.md).
> Extends [Module 7 — Finance](../modules/07-finance-accounts.md). All postings go through `GlPostingService`; nothing here writes to the ledger directly.

> In the hosted product this runs inside each business. What the business pays **us** is separate: it is in *My plan* ([12](12-owners-office.md)) and the console ([11](11-platform-console.md)).

## Purpose

Small and medium businesses fail on cash, not on profit. They do not know who owes them, whom they owe, or where the money went. The books in SparesPro are already correct; this phase puts the answers on one page, in plain words, and makes every kind of money movement easy to record so the answers stay true.

**Five questions the owner must be able to answer in ten seconds:**
1. How much money do we have, and where is it (till, bank, petty cash)?
2. Who owes us, how much, and how late?
3. Whom do we owe, how much, and when is it due?
4. Where did the money go this month (every kind of expense)?
5. Will we have enough for the next 30 days?

## 4.1 The Money menu after this phase

| # | Screen | Route | New? |
|--:|--------|-------|:----:|
| 1 | **Money today** | `finance.today` | new |
| 2 | **Who owes us** | `finance.owed-to-us.index` | new |
| 3 | **Whom we owe** | `finance.we-owe.index` | new |
| 4 | Money received | `finance.receipts.*` | |
| 5 | Pay suppliers | `finance.payments.*` | |
| 6 | **Expenses** | `finance.expenses.*` | new |
| 7 | Bank | `finance.bank.*` | |
| 8 | VAT return | `finance.vat.*` | |
| 9 | Profit and loss | | |
| 10 | Close the month | | |
| More | Pay many suppliers · **Bills that repeat** · **Petty cash** · **Bank the takings** · **Owner's money** · **Where the money went** · Balance sheet · Journals · Ledger enquiry · Trial balance · Chart of accounts | | new in bold |

The menu button becomes **Record an expense** when the user cannot take receipts, otherwise stays *Record money received*.

## 4.2 Money today (`finance.today`)

Operational page, read-only, for Owner, Manager, Accountant. Branch chooser; "all branches" for those permitted.

```
┌ We have ──────────────┬ Owed to us ───────────┬ We owe ───────────────┐
│ Till        R 4 310   │ Total      R 86 400   │ Total      R 52 900   │
│ Petty cash  R   650   │ Late       R 31 200 ▲ │ Due 7 days R 18 300 ▲ │
│ Bank        R 71 220  │ 14 people             │ 6 suppliers, 3 bills  │
├ This month ───────────┴───────────────────────┴───────────────────────┤
│ Money in R 212 000   Money out R 187 400   Kept R 24 600              │
│ [bar: in vs out, by week]                                              │
├ Where it went ─────────────────┬ Next 30 days ─────────────────────────┤
│ Stock bought   R 131 000       │ Expected in    R 64 000               │
│ Wages          R  28 000       │ To pay         R 71 500               │
│ Rent           R  12 000       │ Lowest point   R 9 800 on 14 Jan  ▲   │
│ Fuel           R   4 300  …    │                                       │
├ Do today ──────────────────────────────────────────────────────────────┤
│ • 3 customers promised to pay today      • Rent is due in 2 days       │
│ • Till has R 4 310 — bank the takings    • 2 supplier invoices overdue │
└────────────────────────────────────────────────────────────────────────┘
```

Every figure is a link to the list behind it. `MoneyTodayService` computes it from the ledger and sub-ledgers (no stored totals). "Money in/out" is cash movement on till, petty cash and bank accounts, not sales and purchases, so it matches what the owner feels.

## 4.3 Who owes us (`finance.owed-to-us.*`)

List: one line per customer — name, phone, total owed, not yet due, 1–30, 31–60, 61–90, 90+ days late, last payment, **promise** (date + amount), credit limit used. Sort by "most late first". Filters: late only, over limit, promised, no contact in 14 days.

Row actions: **Take payment** (opens `finance.receipts.create?customer_id=`), **Send reminder**, **Record a promise**, **Statement** (PDF, already exists), **Stop credit** (uses the existing hold).

- **Reminder** — `ReminderService` builds a message from a template (settings: `money.reminder_template_*`, three tones: friendly, firm, final) with name, amount, oldest invoice and banking details from the document identity. Buttons: *Open WhatsApp* (a `wa.me` link with the text filled in — free, a person presses send), *Copy text*, *Send email*, *Send SMS* (only when an SMS gateway add-on is on). Each send is written to Calls and notes.
- **Promise to pay** — `payment_promises` (customer, amount, promised date, taken by, note, status `open|kept|broken`). Kept or broken is set automatically when receipts arrive or the date passes. Broken promises show on Money today and on the customer's page.
- **Monthly statement run** — one button prepares statements for everyone who owes; sends by email where an address exists and lists the rest for printing or WhatsApp.

## 4.4 Whom we owe (`finance.we-owe.*`)

List: one line per supplier or payee — total, due in 7 days, overdue, oldest item, their payment terms. Two kinds of debt appear together: **supplier invoices** (stock, existing) and **bills** (unpaid expenses, new). Row actions: **Pay** (`finance.payments.create?supplier_id=`), **See what makes this up**.

A calendar strip across the top shows what falls due each day for the next 30 days.

## 4.5 Expenses (`finance.expenses.*`)

The everyday way to record money going out that is not stock. Replaces the need to write journals.

**Record an expense** (form, six fields):

| Field | Notes |
|-------|-------|
| What was it for? | Big tiles of **expense kinds** with icons: Rent, Wages, Electricity and water, Fuel, Phone and internet, Repairs, Bank charges, Stationery, Transport and delivery, Security, Cleaning, Licences, Insurance, Advertising, Other. Each kind is a chart-of-accounts expense account with a plain name |
| Amount | Including VAT; the VAT part is worked out when the kind and payee carry VAT and the business is VAT-registered. Editable under *More details* |
| Paid from | **Till** · **Petty cash** · **Bank** (choose account) · **Owner's pocket** · **Not paid yet** |
| Who was paid | Free text, or pick a supplier. Required for *Not paid yet* |
| Date | Today by default |
| Slip | Photo or file of the receipt (optional; required above `money.slip_required_over`) |

Posting (`ExpenseService::record`):

| Paid from | Debit | Credit |
|-----------|-------|--------|
| Till | Expense kind (+ VAT input) | 1110 Till |
| Petty cash | Expense kind (+ VAT input) | 1115 Petty Cash |
| Bank | Expense kind (+ VAT input) | The bank account's GL account |
| Owner's pocket | Expense kind (+ VAT input) | 3150 Owner's Loan |
| Not paid yet (a **bill**) | Expense kind (+ VAT input) | 2110 Creditors (supplier required) |

Rules
1. An expense is immutable once saved. *Cancel this expense* posts the reversal and marks it cancelled (who, when, why).
2. Amounts above `money.expense_approval_over` need a supervisor's own login (reuses `SupervisorApprovalService`).
3. Paying from the till cannot take the till below zero; the message says how much is in it.
4. A bill reduces to zero through the normal supplier payment screens. `payment_allocations` becomes able to settle a bill as well as a supplier invoice (`payable_type`, `payable_id`).
5. `Supplier::apBalance()` and the System check "what we owe = Creditors account" include bills.
6. Expense kinds are managed in *Chart of accounts* (accountant) or a simple **Kinds of expense** list (manager): add, rename, hide. New columns on `gl_accounts`: `plain_name`, `icon`, `show_in_expenses`, `default_vat`.

**Bills that repeat** (`finance.repeating.*`) — rent, salaries, subscriptions: name, kind, usual amount, payee, day of month. Three days before the day it appears on Money today under *Do today* with **Record it** (opens the expense form filled in). It never posts by itself: the amount may differ and a person must confirm money really left.

**Where the money went** (`finance.reports.expenses`) — expenses by kind, this month against last month and the same month last year, with the list of slips behind each figure. Export through the shared list toolbar.

## 4.6 Cash handling

| Screen | What it does | Posting |
|--------|--------------|---------|
| **Petty cash** | Shows the float. *Top up* from till or bank; spending is an expense paid from petty cash; *Count it* records a count and posts any difference to *Cash over/short* | DR 1115 / CR 1110 or bank |
| **Bank the takings** | After cash-up: how much is in the till, how much to leave as float (`money.till_float`), amount taken to the bank, deposit slip number | DR bank / CR 1110 |
| **Owner's money** | *Owner took money out* (drawings) and *Owner put money in*; from/to till or bank | DR 3400 Drawings / CR cash; DR cash / CR 3150 Owner's Loan |

New accounts added by `ChartOfAccountsSeeder` (idempotent): **1115 Petty Cash**, **3150 Owner's Loan**, **3400 Owner's Drawings**, **6950 Cash Over/Short**. 1110 is renamed *Till* (it is "Till / Petty Cash" today).

Why owner's money matters: in small businesses the owner takes cash from the till. Unrecorded, it looks like theft or a stock loss. Recorded as an expense, it understates profit. A proper place for it fixes the till, the profit and the argument.

## 4.7 Next 30 days (cash forecast)

`CashForecastService`: start with cash on hand; add customer invoices by due date (scaled by how late that customer usually pays), promises on their dates, and average daily cash sales for the last 8 weeks; subtract supplier invoices and bills by due date and repeating bills on their day. Shows a line for 30 days and the lowest point. It is an estimate and the screen says so.

## 4.8 Home page and alerts

- Owner's and Manager's Home gain a one-line money summary linking to Money today.
- *Waiting for you* gains: promises due today, bills due in 3 days, till above `money.till_bank_when_over`.
- New notification events: `money.promise_broken`, `money.bill_due`, `money.till_high`, `money.customer_over_limit`.
- Optional daily summary by email at closing time (uses the scheduler that already runs).

## 4.9 Data

| Table | Key columns |
|-------|-------------|
| `expenses` | `expense_number` (sequence EXP), `branch_id`, `expense_date`, `gl_account_id`, `supplier_id?`, `payee`, `amount_excl`, `vat_amount`, `total`, `paid_from`, `bank_account_id?`, `reference`, `note`, `slip_path?`, `status` (`paid|unpaid|settled|cancelled`), `gl_journal_id`, `repeating_bill_id?`, `approved_by?`, `created_by`, soft deletes |
| `repeating_bills` | `name`, `gl_account_id`, `supplier_id?`, `payee`, `usual_amount`, `day_of_month`, `branch_id`, `next_due`, `is_active` |
| `payment_promises` | `customer_id`, `amount`, `promised_for`, `status`, `taken_by`, `note` |
| `cash_movements` | `type` (`bank_takings|petty_topup|petty_count|owner_out|owner_in`), `branch_id`, `from_account_id`, `to_account_id`, `amount`, `reference`, `gl_journal_id`, `created_by` |
| `gl_accounts` (+) | `plain_name`, `icon`, `show_in_expenses`, `default_vat` |
| `payment_allocations` (+) | `payable_type`, `payable_id` (back-filled from the existing invoice column) |

Money `decimal(15,2)`; every table has `branch_id`; sequences through `NumberSequenceService`.

## 4.10 Services

`MoneyTodayService` (read) · `ExpenseService` (record, cancel, settle) · `CashMovementService` (bank takings, petty cash, owner's money) · `ReminderService` (templates, links, log) · `PromiseService` · `CashForecastService` (read) · `ApPaymentService` extended to bills.

## 4.11 Settings (My business › Rules and Money)

`money.till_float` · `money.till_bank_when_over` · `money.expense_approval_over` · `money.slip_required_over` · `money.reminder_template_friendly|firm|final` · `money.statement_day` · `money.daily_summary_time` · `money.daily_summary_to`. All per-branch where it makes sense. No rand values in code.

## 4.12 System check additions

- What we owe (invoices + bills) = Creditors account.
- Petty cash and till are not negative.
- No expense without a journal; no journal of type *expense* without an expense.
- Till balance equals last cash-up plus movements since.

## 4.13 Permissions

Cashier: record an expense paid from the till up to the approval limit; nothing else. Manager: everything except accountant screens. Accountant: everything. Owner's money: Manager and above. Granted by pattern in `RolePermissionSeeder`.

## 4.14 Edge cases

- Expense paid partly from till and partly from bank: record two expenses (keeps the form simple).
- A bill arrives for stock: not an expense. The form says "Stock is entered under Buy › Receive goods" when a stock-like kind is chosen.
- VAT-registered business buys from a non-VAT seller: VAT part is zero; default comes from the payee, editable.
- Expense in a closed month: refused with the month's status and a link for those who may reopen it.
- Customer pays less than promised: promise marked *part kept*; the rest stays on the list.

## 4.15 Tests

`ExpenseFlowTest` (each paid-from posting, cancel reverses, approval limit, till floor, closed month) · `BillSettlementTest` (bill appears in Whom we owe, payment settles it, creditors check holds) · `CashMovementTest` · `PromiseTest` · `MoneyTodayTest` (figures equal ledger balances) · `CashForecastTest` · browser pass of the five owner questions.
