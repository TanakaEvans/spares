# Money & Accounts

The system keeps a full double-entry ledger for you automatically — every sale, purchase, job invoice, receipt and payment posts itself. This section is how you work with the money side day to day.

## How money flows into and out of the books

```
Sell  → Invoices  → Who owes us  → Receipts        → Bank
Buy   → Supplier invoices → Whom we owe → Payments → Bank (out)
Stock → Movements → Inventory account (reconciled live)
Money → Expenses · Repeating bills · Petty cash · Cash-up
VAT   → VAT return  →  SARS / ZIMRA
```

## Money today

[**Money → Money today**](route:finance.today) answers five questions on one page: how much we have, who owes us, whom we owe, where it went this month, and whether there will be enough for the next 30 days. A new shop first enters what is in the till and the bank under [**Money → More → Owner's money**](route:finance.owner-money.index) → *Money we already had*.

## Who owes us (debtors)

[**Money → Who owes us**](route:finance.owed-to-us.index). Ageing buckets, **Remind** writes a WhatsApp or email message, and promises-to-pay are recorded — the system flags a broken promise.

## Whom we owe (creditors and bills)

[**Money → Whom we owe**](route:finance.owed-by-us.index) lists supplier invoices **and** unpaid expenses. Use [**Pay suppliers**](route:finance.payments.index) one at a time or [**Pay many suppliers**](route:finance.payment-run.index) for a run.

## Expenses and bills that repeat

[**Money → Record an expense**](route:finance.expenses.create): what for, how much, where the money came from, a photo of the slip. *Not paid yet* turns it into a bill. Rent, insurance, salaries → [**Bills that repeat**](route:finance.repeating-bills.index). They run themselves each month.

## Daily cash-up (end of day)

[**Sell → End-of-day cash-up**](route:reports.cashup).

1. Pick the **date** and **branch**.
2. See the day's takings split by **method** (cash, card, EFT, account) and by **cashier**. *Banked* is real money; *On account* is credit given.
3. Press **Count and bank the takings**, type what you counted, then what is going to the bank.
4. **Print cash-up** for the signed slip.

## Record a customer payment (receipt)

An account customer pays what they owe:

1. [**Money → Money received → New**](route:finance.receipts.index).
2. Pick the customer, the amount and the method.
3. **Allocate** against their open invoices — oldest first, or pick them.
4. Post. Their balance drops; the bank goes up.

## Read the books

- [**Trial balance**](route:finance.reports.trial-balance) — every account's balance; debits = credits.
- [**Profit and loss**](route:finance.reports.income-statement) — profit for a period.
- [**Balance sheet**](route:finance.reports.balance-sheet) — what you own and owe.
- [**General ledger**](route:finance.gl.index) — any account's transactions; every line is a link to its document.

## VAT return

[**Money → VAT return**](route:finance.vat.index): output VAT less input VAT, worked out for the period you pick. Mark the return as *filed* to lock it.

## Bank accounts and reconciliation

[**Money → Bank**](route:finance.bank.index): statement lines in, match them to receipts and payments.

## Manual journals

Only for corrections the normal screens can't make — [**Money → More → Journals**](route:finance.journals.index). Control accounts (debtors, creditors, inventory, VAT) are protected; posted documents correct only through a reversing entry so the books cannot be fiddled.

## Is everything balanced?

[**My business → System check**](route:admin.health): books balanced, stock = inventory account, AR = debtors control, AP = creditors control, period open, no negative stock. All green = trustworthy. Amber/red lines come with a one-click fix or a link to the problem.

## What's in the Money menu

- **Money today** — [Money today](route:finance.today) (one-pager).
- **Money in — customers** — [Invoices](route:finance.invoices.index) · [Money received](route:finance.receipts.index) · [Customer balances & statements](route:finance.owed-to-us.index) · [Credit notes & refunds](route:finance.credit-notes.index).
- **Money out — suppliers** — [Supplier bills](route:purchasing.invoices.index) · [Supplier payments](route:finance.payments.index) · [Pay many suppliers](route:finance.payment-run.index) · [Supplier balances & statements](route:finance.we-owe.index).
- **Cash & bank** — [Cashier shifts](route:finance.shifts.index) · [Bank the takings](route:finance.takings.index) · [Expenses](route:finance.expenses.index) · [Bills that repeat](route:finance.repeating-bills.index) · [Petty cash](route:finance.petty-cash.index) · [Bank transactions](route:finance.bank.index) · [Owner's money](route:finance.owner-money.index).
- **Financial reports** — [Income & expenditure](route:finance.reports.income-statement) · [Balance sheet](route:finance.reports.balance-sheet) · [Where the money went](route:finance.reports.expenses) · [By department](route:finance.reports.departments) · [Budget and real](route:finance.reports.budget) · [VAT return](route:finance.vat.index).
- **Accounting** (folded) — [Close the month](route:finance.periods.index) · [For the accountant](route:finance.accountant.index) · [Journals](route:finance.journals.index) · [Ledger enquiry](route:finance.gl.index) · [Trial balance](route:finance.reports.trial-balance) · [Things we own](route:finance.assets.index) · [Entries that repeat](route:finance.standing-entries.index).
- **Financial settings** (folded) — [Chart of accounts](route:finance.coa.index) · [Kinds of expense](route:finance.expense-kinds.index) · [Budget](route:finance.budgets.index) · [Money settings](route:admin.settings.money).

## What comes before and after money work

- Debtors come from [sales guide](guide:sales) (on-account invoices).
- Creditors come from [purchasing guide](guide:purchasing) (supplier invoices) and from expenses.
- The dashboard in [reports guide](guide:reports) reads from the same ledger — one source of truth.
