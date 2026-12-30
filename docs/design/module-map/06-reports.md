# Reports

> Part of the [module map](README.md). Written 2026-12-23 from the menus and routes in the program.

## 1. What it does

Reading only. Reports show what the other modules recorded; nothing is entered here, except which reports are sent by email.

- Business overview on one page
- Sales, purchasing, stock, workshop and money reports
- Choose days and branch; most lists can be saved as a file
- Reports sent by email by themselves
- All companies together; franchise fees

## 2. At a glance

| | |
|---|---|
| Menu entries | 29, in 6 sections |
| Screens that open from them | 0 |
| Entries on port 8002 today | 9 (8 daily, 1 under More) |
| Opens on | Business Today |
| Routes in total | 33 |

## 3. The menu

Write in the last column what you want: keep, move, rename, hide or join.

### Business

| # | Entry | What it is for | Address | Route | On 8002 today | Your wish |
|---|---|---|---|---|---|---|
| 1 | **Business Today** | Sales, money owed and stock value on one page. | `/reports/dashboard` | `reports.dashboard` | Business today | |
| 2 | **All Companies Together** | What the companies made and have, without what they sold each other. | `/reports/group` | `reports.group` | All companies together | |
| 3 | **Franchise Fees** | What shops under your name owe for their sales. | `/reports/franchise-fees` | `reports.franchise-fees` | Franchise fees | |
| 4 | **Automatic Reports** | Reports that are sent by email by themselves. | `/reports/scheduled` | `reports.scheduled.index` | Automatic reports (More) | |

### Sell

| # | Entry | What it is for | Address | Route | On 8002 today | Your wish |
|---|---|---|---|---|---|---|
| 5 | **Sales Performance** | What sold, and to whom. | `/reports/sales` | `reports.sales.index` | Sales | |
| 6 | **Sales History** | Every invoice of the days you choose. | `/reports/sales/history` | `reports.sales.history` | new | |
| 7 | **Customer Sales** | What each customer bought. | `/reports/sales/customers` | `reports.sales.customers` | new | |

### Buy

| # | Entry | What it is for | Address | Route | On 8002 today | Your wish |
|---|---|---|---|---|---|---|
| 8 | **Supplier Purchases** | What was spent and what is still on order. | `/reports/suppliers` | `reports.suppliers.index` | Suppliers | |
| 9 | **Purchases by Part** | How many of each part came in, and what they cost. | `/reports/suppliers/parts` | `reports.suppliers.parts` | new | |

### Stock

| # | Entry | What it is for | Address | Route | On 8002 today | Your wish |
|---|---|---|---|---|---|---|
| 10 | **Stock Valuation** | What the shelves are worth and what is not moving. | `/reports/inventory` | `reports.inventory.index` | Stock | |
| 11 | **Stock Movement Summary** | How much went in and out, by kind of movement. | `/reports/inventory/movements` | `reports.inventory.movements` | new | |
| 12 | **Stock Adjustments** | Corrections and write-offs, with the reason. | `/reports/inventory/adjustments` | `reports.inventory.adjustments` | new | |
| 13 | **Low Stock** | Parts at or below their lowest number. | `/reports/inventory/low` | `reports.inventory.low` | new | |
| 14 | **Parts Consumption** | What was used, at the counter and in the workshop. | `/reports/inventory/consumption` | `reports.inventory.consumption` | new | |

### Workshop

| # | Entry | What it is for | Address | Route | On 8002 today | Your wish |
|---|---|---|---|---|---|---|
| 15 | **Job Profitability** | Which jobs made money. | `/reports/workshop` | `reports.workshop.index` | Workshop | |
| 16 | **Workshop Job Register** | Every job of the days you choose. | `/reports/workshop/register` | `reports.workshop.register` | new | |
| 17 | **Jobs by Status** | Where the jobs of these days are now. | `/reports/workshop/status` | `reports.workshop.status` | new | |
| 18 | **Workshop Revenue** | What was invoiced, day by day. Quotations do not count. | `/reports/workshop/revenue` | `reports.workshop.revenue` | new | |
| 19 | **Technician Performance** | Jobs finished, hours sold and cars that came back. | `/reports/workshop/technicians` | `reports.workshop.technicians` | new | |
| 20 | **Technician Utilisation** | Hours at work, and hours on jobs. Technicians must use My Jobs. | `/reports/workshop/utilisation` | `reports.workshop.utilisation` | new | |
| 21 | **Parts Used in Jobs** | What went from the shelf into cars. | `/reports/workshop/parts` | `reports.workshop.parts` | new | |
| 22 | **Outsourced Services** | Work by other businesses, what it cost and what was charged. | `/reports/workshop/outsourced` | `reports.workshop.outsourced` | new | |
| 23 | **Vehicle Service History** | How often each car came, and what it brought in. | `/reports/workshop/vehicles` | `reports.workshop.vehicles` | new | |
| 24 | **Warranty & Comebacks** | Jobs done again, and claims on suppliers. | `/reports/workshop/comebacks` | `reports.workshop.comebacks` | new | |

### Money

| # | Entry | What it is for | Address | Route | On 8002 today | Your wish |
|---|---|---|---|---|---|---|
| 25 | **Income & Expenditure** | Did the business make money this month? Also in Money. | `/finance/reports/income-statement` | `finance.reports.income-statement` | Money: Profit and loss | |
| 26 | **Customer Balances** | Accounts that are late, and by how much. | `/reports/customers` | `reports.customers.index` | Who owes us | |
| 27 | **Supplier Balances** | What we owe each supplier today. | `/reports/money/suppliers` | `reports.money.suppliers` | new | |
| 28 | **Receipts** | Money that account customers paid. | `/reports/money/receipts` | `reports.money.receipts` | new | |
| 29 | **Outstanding Invoices** | Invoices that are not fully paid. | `/reports/money/outstanding` | `reports.money.outstanding` | new | |

## 4. Screens that open from these

None. Lines open the screens of other modules.

## 5. Connections with other modules

**It gives to**

| Module | What |
|---|---|
| Sell, Buy, Stock, Workshop, Money | Numbers in a report open the invoice, part, customer or job behind them |

**It gets from**

| Module | What |
|---|---|
| Sell, Buy, Stock, Workshop, Money | All figures |
| My business | Branches, companies, and who may see cost and profit |

## 6. Who sees what at first

An owner can change this under My business, *Roles & Permissions*. *Superuser* sees everything.

| Role | Entries |
|---|---|
| Admin | all except Income & Expenditure |
| Manager | all 29 |
| Cashier | none |
| Buyer | Supplier Purchases, Purchases by Part, Stock Valuation, Stock Movement Summary, Stock Adjustments, Low Stock, Parts Consumption |
| Accountant | all 29 |
| Workshop | Job Profitability, Workshop Job Register, Jobs by Status, Workshop Revenue, Technician Performance, Technician Utilisation, Parts Used in Jobs, Outsourced Services, Vehicle Service History, Warranty & Comebacks |
| Inventory Clerk | Stock Valuation, Stock Movement Summary, Stock Adjustments, Low Stock, Parts Consumption |
| Branch manager | all except Income & Expenditure |
| Mechanic | none |
| Outside accountant | Income & Expenditure |
| Workshop tablet | none |

**Switches.** These entries only show when the business says yes under My business, *Business Capabilities*:

| Switch | At first | Entries |
|---|---|---|
| We have more than one company | off | All Companies Together |
| Shops of other people work under our name (franchise) | off | Franchise Fees |
| We keep parts on our own shelves | depends on the kind of business | Low Stock |
| We repair cars (job cards) | depends on the kind of business | Job Profitability, Workshop Job Register, Jobs by Status, Workshop Revenue, Technician Performance, Parts Used in Jobs, Outsourced Services, Vehicle Service History, Warranty & Comebacks |
| Mechanics press start and stop on their own screen | off | Technician Utilisation |

## 7. Worth knowing when you rearrange

- The sections mirror the top bar: Business, Sell, Buy, Stock, Workshop, Money.
- *End-of-Day Cash-Up* is in Sell because the cashier uses it there.

## 8. All other routes

Buttons, files and lookups behind the screens. They never need a menu entry.

| Belongs to | Kind | Address | Route |
|---|---|---|---|
| Other | save or do | `/reports/fiscal-day/close` | `reports.fiscal-day.close` |
| Other | file or print | `/reports/fiscal-day/{day}` | `reports.fiscal-day.print` |
| Franchise Fees | file or print | `/reports/franchise-fees/export` | `reports.franchise-fees.export` |
| Automatic Reports | save or do | `/reports/scheduled` | `reports.scheduled.store` |
| Automatic Reports | save or do | `/reports/scheduled/{scheduledReport}/toggle` | `reports.scheduled.toggle` |
