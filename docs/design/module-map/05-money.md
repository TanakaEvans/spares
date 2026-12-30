# Money

> Part of the [module map](README.md). Written 2026-12-23 from the menus and routes in the program.

## 1. What it does

The money and the books. Most entries arrive by themselves from Sell, Buy and Workshop. People come here to receive and pay money, record expenses, watch the bank, and let the accountant close the month.

- Today’s money: what we have, who owes us, whom we owe
- Money received from account customers; statements and reminders
- Supplier bills and payments, one or many at once
- Shifts, takings to the bank, petty cash, owner’s money, bank statement
- Expenses and bills that repeat
- VAT return, profit, balance sheet, departments and budget
- Books: journals, accounts, closing months, things we own

## 2. At a glance

| | |
|---|---|
| Menu entries | 33, in 7 sections |
| Screens that open from them | 11 |
| Entries on port 8002 today | 29 (12 daily, 17 under More) |
| Button at the top | Record money received (`finance.receipts.create`), or Record an expense (`finance.expenses.create`) |
| Opens on | Money Today |
| Routes in total | 114 |

## 3. The menu

Write in the last column what you want: keep, move, rename, hide or join.

### Money Today

| # | Entry | What it is for | Address | Route | On 8002 today | Your wish |
|---|---|---|---|---|---|---|
| 1 | **Money Today** | What we have, who owes us, whom we owe. | `/finance/today` | `finance.today` | Money today | |

### Money In — Customers

| # | Entry | What it is for | Address | Route | On 8002 today | Your wish |
|---|---|---|---|---|---|---|
| 2 | **Invoices** | Invoices of the shop and the workshop, and what is still unpaid. | `/finance/invoices` | `finance.invoices.index` | new | |
| 3 | **Money Received** | An account customer pays what they owe. Also in Sell. | `/finance/receipts` | `finance.receipts.index` | Money received | |
| 4 | **Customer Balances & Statements** | Who owes us and since when. Remind them, or send a statement. | `/finance/owed-to-us` | `finance.owed-to-us.index` | Who owes us | |
| 5 | **Credit Notes & Refunds** | What was given back to customers. | `/finance/credit-notes` | `finance.credit-notes.index` | new | |

### Money Out — Suppliers

| # | Entry | What it is for | Address | Route | On 8002 today | Your wish |
|---|---|---|---|---|---|---|
| 6 | **Supplier Bills** | Enter their invoice. The system checks it against what arrived. | `/purchasing/invoices` | `purchasing.invoices.index` | Buy: Supplier invoices | |
| 7 | **Supplier Payments** | Record one payment to one supplier. | `/finance/payments` | `finance.payments.index` | Pay suppliers | |
| 8 | **Pay Many Suppliers** | Choose many bills and pay them in one go. | `/finance/payment-run` | `finance.payment-run.index` | Pay many suppliers (More) | |
| 9 | **Supplier Balances & Statements** | Suppliers and bills, the most urgent first. | `/finance/we-owe` | `finance.we-owe.index` | Whom we owe | |

### Cash & Bank

| # | Entry | What it is for | Address | Route | On 8002 today | Your wish |
|---|---|---|---|---|---|---|
| 10 | **Cashier Shifts** | Count the drawer at the start and at the end. Also in Sell. | `/finance/shifts` | `finance.shifts.index` | Cashier shifts | |
| 11 | **Bank the Takings** | Count the till and take the cash to the bank. | `/finance/takings` | `finance.takings.index` | Bank the takings | |
| 12 | **Expenses** | Rent, wages, fuel and everything that is not stock. | `/finance/expenses` | `finance.expenses.index` | Expenses | |
| 13 | **Bills That Repeat** | Rent and other bills that come every month. | `/finance/repeating-bills` | `finance.repeating-bills.index` | Bills that repeat (More) | |
| 14 | **Petty Cash** | Small cash kept in the office. | `/finance/petty-cash` | `finance.petty-cash.index` | Petty cash (More) | |
| 15 | **Bank Transactions** | Put the statement of the bank beside your books. | `/finance/bank` | `finance.bank.index` | Bank | |
| 16 | **Owner's Money** | What the owner put in and took out. | `/finance/owner-money` | `finance.owner-money.index` | Owner's money (More) | |

### Financial Reports

| # | Entry | What it is for | Address | Route | On 8002 today | Your wish |
|---|---|---|---|---|---|---|
| 17 | **Income & Expenditure** | Did the business make money this month? Also in Reports. | `/finance/reports/income-statement` | `finance.reports.income-statement` | Profit and loss | |
| 18 | **Balance Sheet** | What the business has and owes on one day. | `/finance/reports/balance-sheet` | `finance.reports.balance-sheet` | Balance sheet (More) | |
| 19 | **Where the Money Went** | Costs by kind. | `/finance/reports/expenses` | `finance.reports.expenses` | Where the money went (More) | |
| 20 | **By Department** | Income and costs of each department. | `/finance/reports/departments` | `finance.reports.departments` | By department (More) | |
| 21 | **Budget and Real** | The plan beside what really happened. | `/finance/reports/budget` | `finance.reports.budget` | Budget and real (More) | |
| 22 | **VAT Return** | See what is owed to the tax office for the period. | `/finance/vat` | `finance.vat.index` | VAT return | |

### Accounting (folded at first)

| # | Entry | What it is for | Address | Route | On 8002 today | Your wish |
|---|---|---|---|---|---|---|
| 23 | **Close the Month** | Lock the month so nothing in it can change. | `/finance/periods` | `finance.periods.index` | Close the month | |
| 24 | **For the Accountant** | The whole month in one file. | `/finance/accountant` | `finance.accountant.index` | For the accountant (More) | |
| 25 | **Journals** | Every entry in the books; corrections by the accountant. | `/finance/journals` | `finance.journals.index` | Journals (More) | |
| 26 | **Ledger Enquiry** | All entries on one account. | `/finance/gl` | `finance.gl.index` | Ledger enquiry (More) | |
| 27 | **Trial Balance** | All accounts with their balances. | `/finance/reports/trial-balance` | `finance.reports.trial-balance` | Trial balance (More) | |
| 28 | **Things We Own** | Cars, lifts and computers, and what they lose in value. | `/finance/things-we-own` | `finance.assets.index` | Things we own (More) | |
| 29 | **Entries That Repeat** | Entries the system makes each month. | `/finance/entries-that-repeat` | `finance.standing-entries.index` | Entries that repeat (More) | |

### Financial Settings (folded at first)

| # | Entry | What it is for | Address | Route | On 8002 today | Your wish |
|---|---|---|---|---|---|---|
| 30 | **Chart of Accounts** | The list of accounts. | `/finance/coa` | `finance.coa.index` | Chart of accounts (More) | |
| 31 | **Kinds of Expense** | The names of the costs you can choose. | `/finance/expense-kinds` | `finance.expense-kinds.index` | Kinds of expense (More) | |
| 32 | **Budget** | Fill in the plan for the year. | `/finance/budgets` | `finance.budgets.index` | Budget (More) | |
| 33 | **Money Settings** | The settings of Money only. | `/admin/settings/money` | `admin.settings.money` | new | |

## 4. Screens that open from these

They are not in the menu. You reach them with a button or by opening a line.

| From | Screen | Address | Route |
|---|---|---|---|
| Expenses | Record an expense | `/finance/expenses/create` | `finance.expenses.create` |
| Expenses | One expense and its slip | `/finance/expenses/{expense}` | `finance.expenses.show` |
| Journals | New journal | `/finance/journals/create` | `finance.journals.create` |
| Journals | One journal | `/finance/journals/{journal}` | `finance.journals.show` |
| Supplier Payments | Pay a supplier | `/finance/payments/create` | `finance.payments.create` |
| Supplier Payments | One payment to a supplier | `/finance/payments/{payment}` | `finance.payments.show` |
| Money Received | Record money received | `/finance/receipts/create` | `finance.receipts.create` |
| Money Received | One receipt and the invoices it paid | `/finance/receipts/{receipt}` | `finance.receipts.show` |
| Cashier Shifts | One cashier shift | `/finance/shifts/{shift}` | `finance.shifts.show` |
| Supplier Bills | Enter the supplier’s bill for a delivery | `/purchasing/grns/{grn}/invoice` | `purchasing.invoices.create` |
| Supplier Bills | One supplier bill: checked against order and delivery | `/purchasing/invoices/{supplierInvoice}` | `purchasing.invoices.show` |

## 5. Connections with other modules

**It gives to**

| Module | What |
|---|---|
| Sell | A receipt lowers what a customer owes, so they can buy again |
| Buy | A payment settles supplier bills |
| Reports | All money reports read the books |
| Home | Money that is missing or late |

**It gets from**

| Module | What |
|---|---|
| Sell | Sales, deposits and refunds |
| Workshop | Invoices for jobs |
| Buy | Supplier bills and credits |
| Stock | Corrections and stock value |
| My business | VAT, currencies, ways to pay, companies |

## 6. Who sees what at first

An owner can change this under My business, *Roles & Permissions*. *Superuser* sees everything.

| Role | Entries |
|---|---|
| Admin | all except Income & Expenditure, Balance Sheet, Where the Money Went, By Department, Budget and Real, Trial Balance |
| Manager | all 33 |
| Cashier | Money Received, Cashier Shifts |
| Buyer | Supplier Bills |
| Accountant | all except Money Settings |
| Workshop | Cashier Shifts |
| Inventory Clerk | none |
| Branch manager | Money Today, Money Received, Customer Balances & Statements, Supplier Bills, Supplier Payments, Supplier Balances & Statements, Cashier Shifts, Bank the Takings, Expenses, Bills That Repeat, Petty Cash |
| Mechanic | none |
| Outside accountant | 22 of 33; not: Pay Many Suppliers, Cashier Shifts, Bank the Takings, Bills That Repeat, Petty Cash, Owner's Money, Things We Own, Entries That Repeat, Kinds of Expense, Budget, Money Settings |
| Workshop tablet | none |

**Switches.** These entries only show when the business says yes under My business, *Business Capabilities*:

| Switch | At first | Entries |
|---|---|---|
| Each cashier counts their own drawer (shifts) | off | Cashier Shifts |
| We want to see the result of each department | off | By Department |
| We make a budget | off | Budget and Real, Budget |
| We are registered for VAT | on | VAT Return |
| Our accountant works in another program (Sage, Xero, Excel) | off | For the Accountant |
| Show the accountant’s screens (journals, trial balance, accounts) | on | Journals, Ledger Enquiry, Trial Balance, Chart of Accounts |
| We keep a list of things we own | off | Things We Own |
| Entries that repeat, costs paid ahead, bills still to come | off | Entries That Repeat |

## 7. Worth knowing when you rearrange

- *Money Received* was *Receipts* until 2026-12-23: it no longer clashes with *Goods Received* in Buy.
- *Income & Expenditure* is in Money and in Reports.

## 8. All other routes

Buttons, files and lookups behind the screens. They never need a menu entry.

| Belongs to | Kind | Address | Route |
|---|---|---|---|
| For the Accountant | file or print | `/finance/accountant/audit` | `finance.accountant.download.audit` |
| For the Accountant | change | `/finance/accountant/codes` | `finance.accountant.codes` |
| For the Accountant | file or print | `/finance/accountant/journals` | `finance.accountant.download.journals` |
| For the Accountant | file or print | `/finance/accountant/pack` | `finance.accountant.download.pack` |
| For the Accountant | file or print | `/finance/accountant/people` | `finance.accountant.download.people` |
| Bank Transactions | save or do | `/finance/bank` | `finance.bank.store` |
| Bank Transactions | lookup | `/finance/bank/customer-lookup` | `finance.bank.customer-lookup` |
| Bank Transactions | remove | `/finance/bank/import/file` | `finance.bank.import.cancel` |
| Bank Transactions | remove | `/finance/bank/import/{load}` | `finance.bank.import.take-back` |
| Bank Transactions | save or do | `/finance/bank/lines/{line}/match` | `finance.bank.match` |
| Bank Transactions | lookup | `/finance/bank/lines/{line}/search` | `finance.bank.lines.search` |
| Bank Transactions | save or do | `/finance/bank/lines/{line}/unmatch` | `finance.bank.unmatch` |
| Bank Transactions | save or do | `/finance/bank/lines/{line}/write-down` | `finance.bank.write-down` |
| Bank Transactions | change | `/finance/bank/{bankAccount}` | `finance.bank.update` |
| Bank Transactions | save or do | `/finance/bank/{bankAccount}/balance` | `finance.bank.balance` |
| Bank Transactions | save or do | `/finance/bank/{bankAccount}/finish` | `finance.bank.finish` |
| Bank Transactions | save or do | `/finance/bank/{bankAccount}/import` | `finance.bank.import.store` |
| Bank Transactions | save or do | `/finance/bank/{bankAccount}/import/columns` | `finance.bank.import.columns` |
| Bank Transactions | save or do | `/finance/bank/{bankAccount}/lines` | `finance.bank.lines.store` |
| Budget | save or do | `/finance/budgets` | `finance.budgets.store` |
| Budget | change | `/finance/budgets/{budget}` | `finance.budgets.update` |
| Budget | save or do | `/finance/budgets/{budget}/fill` | `finance.budgets.fill` |
| Other | save or do | `/finance/cash-movements/{movement}/cancel` | `finance.cash-movements.cancel` |
| Other | save or do | `/finance/owed-to-us/statements` | `finance.statements.run` |
| Entries That Repeat | save or do | `/finance/entries-that-repeat` | `finance.standing-entries.store` |
| Entries That Repeat | save or do | `/finance/entries-that-repeat/{entry}/stop` | `finance.standing-entries.stop` |
| Kinds of Expense | save or do | `/finance/expense-kinds` | `finance.expense-kinds.store` |
| Kinds of Expense | change | `/finance/expense-kinds/{kind}` | `finance.expense-kinds.update` |
| Expenses | save or do | `/finance/expenses` | `finance.expenses.store` |
| Expenses | file or print | `/finance/expenses/export` | `finance.expenses.export` |
| Expenses | save or do | `/finance/expenses/{expense}/cancel` | `finance.expenses.cancel` |
| Expenses | other | `/finance/expenses/{expense}/slip` | `finance.expenses.slip` |
| Journals | save or do | `/finance/journals` | `finance.journals.store` |
| Journals | file or print | `/finance/journals/export` | `finance.journals.export` |
| Journals | save or do | `/finance/journals/{journal}/reverse` | `finance.journals.reverse` |
| Customer Balances & Statements | file or print | `/finance/owed-to-us/export` | `finance.owed-to-us.export` |
| Customer Balances & Statements | save or do | `/finance/owed-to-us/{customer}/promise` | `finance.owed-to-us.promise` |
| Customer Balances & Statements | lookup | `/finance/owed-to-us/{customer}/reminder` | `finance.owed-to-us.reminder` |
| Customer Balances & Statements | save or do | `/finance/owed-to-us/{customer}/reminder` | `finance.owed-to-us.remind` |
| Owner's Money | save or do | `/finance/owner-money` | `finance.owner-money.store` |
| Pay Many Suppliers | save or do | `/finance/payment-run` | `finance.payment-run.execute` |
| Supplier Payments | save or do | `/finance/payments` | `finance.payments.store` |
| Supplier Payments | file or print | `/finance/payments/export` | `finance.payments.export` |
| Supplier Payments | lookup | `/finance/payments/supplier-lookup` | `finance.payments.supplier-lookup` |
| Close the Month | save or do | `/finance/periods/{period}/transition` | `finance.periods.transition` |
| Close the Month | save or do | `/finance/years/{year}/close` | `finance.periods.close-year` |
| Petty Cash | save or do | `/finance/petty-cash/count` | `finance.petty-cash.count` |
| Petty Cash | save or do | `/finance/petty-cash/top-up` | `finance.petty-cash.top-up` |
| Money Received | save or do | `/finance/receipts` | `finance.receipts.store` |
| Money Received | lookup | `/finance/receipts/customer-lookup` | `finance.receipts.customer-lookup` |
| Money Received | file or print | `/finance/receipts/export` | `finance.receipts.export` |
| Bills That Repeat | save or do | `/finance/repeating-bills` | `finance.repeating-bills.store` |
| Bills That Repeat | change | `/finance/repeating-bills/{bill}` | `finance.repeating-bills.update` |
| Bills That Repeat | save or do | `/finance/repeating-bills/{bill}/skip` | `finance.repeating-bills.skip` |
| Cashier Shifts | save or do | `/finance/shifts` | `finance.shifts.open` |
| Cashier Shifts | change | `/finance/shifts/{shift}/count` | `finance.shifts.correct` |
| Cashier Shifts | save or do | `/finance/shifts/{shift}/end` | `finance.shifts.close` |
| Cashier Shifts | save or do | `/finance/shifts/{shift}/safe` | `finance.shifts.drop` |
| Bank the Takings | save or do | `/finance/takings` | `finance.takings.store` |
| Bank the Takings | save or do | `/finance/takings/count` | `finance.takings.count` |
| Bank the Takings | save or do | `/finance/takings/move` | `finance.takings.move` |
| Things We Own | save or do | `/finance/things-we-own` | `finance.assets.store` |
| Things We Own | change | `/finance/things-we-own/{asset}` | `finance.assets.update` |
| Things We Own | save or do | `/finance/things-we-own/{asset}/gone` | `finance.assets.gone` |
| VAT Return | save or do | `/finance/vat/generate` | `finance.vat.generate` |
| VAT Return | save or do | `/finance/vat/{vatReturn}/transition` | `finance.vat.transition` |
| Supplier Balances & Statements | file or print | `/finance/we-owe/export` | `finance.we-owe.export` |
| Supplier Bills | save or do | `/purchasing/grns/{grn}/invoice` | `purchasing.invoices.store` |
| Supplier Bills | file or print | `/purchasing/invoices/export` | `purchasing.invoices.export` |
| Supplier Bills | save or do | `/purchasing/invoices/{invoice}/post` | `purchasing.invoices.post` |
