# Module map: every menu, screen and route

> Written 2026-12-23 from the menus and routes in the program; refreshed the same day after the sidebar plan in [PLAN.md](PLAN.md) was approved and built. One file per module.

**Which menu is this?** The menus as they stand after the approved restructure of 2026-12-23 (grouping, order and names from [PLAN.md](PLAN.md), on top of [product/17](../../product/17-inner-menus.md)). They are **not on port 8002 yet**; the column *On 8002 today* shows where the same screen is there.

## How many modules

There are **7 modules** on the top bar, plus **Home**.

| Module | What it is for | Sections | Menu entries | Entries on 8002 today | More screens behind them | File |
|---|---|---|---|---|---|---|
| **Home** | What waits for you today | 2 | 6 | no menu | 0 | [00-home.md](00-home.md) |
| **Sell** | Prices, till, orders, returns, customers | 6 | 23 | 22 | 14 | [01-sell.md](01-sell.md) |
| **Buy** | Ordering, receiving, suppliers | 5 | 18 | 16 | 13 | [02-buy.md](02-buy.md) |
| **Stock** | Parts, quantities, shelves, which part fits | 6 | 29 | 23 | 18 | [03-stock.md](03-stock.md) |
| **Workshop** | Cars from booking to handover | 7 | 30 | 10 | 7 | [04-workshop.md](04-workshop.md) |
| **Money** | Money in and out, and the books | 7 | 33 | 29 | 11 | [05-money.md](05-money.md) |
| **Reports** | Reading what happened | 6 | 29 | 9 | 0 | [06-reports.md](06-reports.md) |
| **My business** | Set-up, people, rules, tax, system | 5 | 31 | 33 | 12 | [07-my-business.md](07-my-business.md) |
| **Together** | | 44 | 199 (192 different screens) | 142 | 75 | |

The program was first planned as ten modules. Three were joined to others: Customers is in Sell, Suppliers is in Buy, Vehicle Reference is in Stock. Their addresses still begin with `/customers`, `/suppliers` and `/vehicle-ref`.

## All menus side by side

**Home**

- *Overview*: Business Dashboard · Activity Feed · Notifications
- *Monitoring*: Pending Approvals · Alerts · Outstanding Actions

**Sell**

- *Selling*: Point of Sale · Find Parts for a Vehicle
- *Before the Sale*: Quotations · Customer Orders · Online Orders · Ordered for Customers
- *After the Sale*: Past Sales · Deliveries · Lay-bys · Sales Returns & Refunds
- *Till & Payments*: Cashier Shifts · Money Received · End-of-Day Cash-Up · Exchange Deposits
- *Customers*: Customers · Customer History · Customer Groups · Loyalty Points
- *Prices & Set-up (folded at first)*: Price Lists · Price Rules · Discounts & Specials · Selling without Internet · Sales Settings

**Buy**

- *Deciding What to Buy*: Purchase Overview · Purchase Requisitions · What to Order · Compare Prices
- *Ordering*: Purchase Orders · Order for All Branches · Import Shipments
- *Goods Coming In*: Goods Received · Purchase Returns · Supplier Credits · Purchase History
- *Suppliers*: Suppliers · Supplier Contacts · Supplier Performance
- *Set-up (folded at first)*: Who Supplies What · Supplier Prices · What Customers Asked For · Purchasing Settings

**Stock**

- *Stock Today*: Stock Dashboard · Stock on Hand · What to Order · Stock Health
- *Parts Catalogue*: Parts · Find Parts for a Vehicle · Matching Parts · Replaced Part Numbers · Brands · Part Types & Categories
- *Stock Work*: Stock Movements · Count Stock · Count with a Phone · Adjustments & Corrections · Stock Transfers · Top Up Branches
- *For the Workshop*: Workshop Parts Requests · Parts Issued & Returned
- *Tools*: Print Labels · Shelf Locations · Serial Numbers · Stock Kits · Pack Kits · Import from Excel
- *Vehicle Data & Settings (folded at first)*: Vehicle Makes · Vehicle Models · Engine Codes · Fitting Warnings · Stock Settings

**Workshop**

- *Workshop Overview*: Workshop Dashboard · Appointments & Calendar · Workshop Activity
- *Cars Coming In*: Vehicle Reception · Job Cards · Work Board
- *Inspection & Quotations*: Inspections & Diagnosis · Quotations & Estimates · Pending Customer Approvals
- *Doing the Work*: Parts & Materials · Technician Schedule · Workshop Assignments · My Jobs · External Services
- *Done & Collection*: Quality Control · Ready for Collection · Vehicle Handover
- *Vehicle Records*: Vehicles · Service History · Maintenance Reminders · Warranty Claims · Comebacks
- *Workshop Set-up (folded at first)*: Service Catalogue · Service Packages · Inspection Templates · Labour Rates & Pricing · Technicians & Skills · Workshop Bays · External Service Providers · Workshop Settings

**Money**

- *Money Today*: Money Today
- *Money In — Customers*: Invoices · Money Received · Customer Balances & Statements · Credit Notes & Refunds
- *Money Out — Suppliers*: Supplier Bills · Supplier Payments · Pay Many Suppliers · Supplier Balances & Statements
- *Cash & Bank*: Cashier Shifts · Bank the Takings · Expenses · Bills That Repeat · Petty Cash · Bank Transactions · Owner's Money
- *Financial Reports*: Income & Expenditure · Balance Sheet · Where the Money Went · By Department · Budget and Real · VAT Return
- *Accounting (folded at first)*: Close the Month · For the Accountant · Journals · Ledger Enquiry · Trial Balance · Things We Own · Entries That Repeat
- *Financial Settings (folded at first)*: Chart of Accounts · Kinds of Expense · Budget · Money Settings

**Reports**

- *Business*: Business Today · All Companies Together · Franchise Fees · Automatic Reports
- *Sell*: Sales Performance · Sales History · Customer Sales
- *Buy*: Supplier Purchases · Purchases by Part
- *Stock*: Stock Valuation · Stock Movement Summary · Stock Adjustments · Low Stock · Parts Consumption
- *Workshop*: Job Profitability · Workshop Job Register · Jobs by Status · Workshop Revenue · Technician Performance · Technician Utilisation · Parts Used in Jobs · Outsourced Services · Vehicle Service History · Warranty & Comebacks
- *Money*: Income & Expenditure · Customer Balances · Supplier Balances · Receipts · Outstanding Invoices

**My business**

- *Business Profile*: Branches & Approvals · Business Information · Companies · Branches & Locations · First Steps
- *People & Access*: Users · Employees · Roles & Permissions · Departments · Sections · Sign-in and Safety
- *How We Work*: Business Capabilities · Business Rules · Tax Configuration · Fiscal Receipts · Currencies & Payment Methods · Document Numbering · Slip and Invoice Layout · All Settings
- *My Data (folded at first)*: Import from Excel · Backups · My Data · Integrations
- *System (folded at first)*: Notifications · Email and SMS · Audit Logs · System Check · Technical Log · My Plan · Licence · Let SparesPro Help

## How the modules work together

```mermaid
flowchart LR
    Buy -- goods received --> Stock
    Stock -- low stock --> Buy
    Stock -- parts --> Sell
    Stock -- parts for jobs --> Workshop
    Workshop -- missing parts --> Buy
    Workshop -- finished job = invoice --> Sell
    Sell -- parts for a customer --> Buy
    Sell -- sales and refunds --> Money
    Buy -- supplier bills --> Money
    Workshop -- labour, deposits --> Money
    Stock -- corrections --> Money
    Money --> Reports
    Sell --> Reports
    Stock --> Reports
    Workshop --> Reports
    Buy --> Reports
```

*My business* sets the rules, rights and tax for all of them. *Home* shows what waits in all of them.

| Work | Path through the modules |
|---|---|
| Counter sale | Sell (till) → Stock goes down → Money → Reports |
| Buying stock | Stock (low) → Buy (order, receive) → Stock goes up → Money (bill, payment) |
| Repair | Workshop (book, inspect, quote) → Stock or Buy (parts) → Workshop (repair, check) → Sell (invoice) → Money |
| Part ordered in for a customer | Sell (order) → Buy (order, receive) → Sell (collect) → Money |
| Return by a customer | Sell (return) → Stock goes up → Money (refund) |
| Return to a supplier | Buy (return) → Stock goes down → Money (credit) |

## Screens that are in two menus

| Address | Is called |
|---|---|
| `/vehicle-ref/fitment` | *Find Parts for a Vehicle* in Sell, *Find Parts for a Vehicle* in Stock |
| `/finance/shifts` | *Cashier Shifts* in Sell, *Cashier Shifts* in Money |
| `/finance/receipts` | *Money Received* in Sell, *Money Received* in Money |
| `/inventory/reorder` | *What to Order* in Buy, *What to Order* in Stock |
| `/workshop/parts` | *Workshop Parts Requests* in Stock, *Parts & Materials* in Workshop |
| `/imports` | *Import from Excel* in Stock, *Import from Excel* in My business |
| `/finance/reports/income-statement` | *Income & Expenditure* in Money, *Income & Expenditure* in Reports |

Each other screen is in one menu only.

## Numbers on menu entries

Entries that are queues show how many wait for a person (`MenuCounts`, shared as `navCounts`): Pending Approvals and Alerts on Home, Online Orders in Sell, and Pending Customer Approvals, Parts & Materials, Quality Control and Ready for Collection in Workshop (Parts & Materials also as Workshop Parts Requests in Stock). Only somebody who may open the screen sees its number.

## Pages outside the menus

| Page | Address | For whom |
|---|---|---|
| Sign in, code from the phone, change password | `/login`, `/login/code`, `/password/change` | everybody |
| My sign-in (two-step login) | `/my-sign-in` | everybody |
| Search (`Ctrl+K`) | opens over any page | everybody |
| Guide, What’s new, Ask for help | `/guide`, `/help/whats-new`, `/help/ask` | everybody |
| Selling without internet | `/sell-offline` | the till |
| Online ordering | `/portal` | customers with an account |
| A paper sent to a customer; check a paper | `/paper/…`, `/verify/document` | anybody with the link |
| Connection for other programs | `/api/v1/…` | other programs, with a key |
| Our own console | a separate address | the people who run SparesPro, never a shop |

## How to give your wishes

1. Open the file of a module and go to **3. The menu**.
2. Write in *Your wish*: `keep`, `hide`, `rename: …`, `move to: …`, `first`, or `join with: …`.
3. You can also just say it: "in Sell, put Customers above Till & Payments."

Good to keep in mind:

- An address does not change when a menu entry moves, so links keep working.
- Hiding an entry does not take away the right to use it. Rights are set under *Roles & Permissions*.
- 5 to 9 entries in a section are easy to read. Longer sections are worth splitting.
- The work somebody does every day belongs at the top; set-up at the bottom, folded.
