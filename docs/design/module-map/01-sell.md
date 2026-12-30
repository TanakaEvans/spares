# Sell

> Part of the [module map](README.md). Written 2026-12-23 from the menus and routes in the program.

## 1. What it does

Everything between the shop and its customers: prices, quotations, orders, the till, lay-bys, deliveries, returns and the customer records.

- Sell at the till: scan or search, take cash, card or other ways to pay, print the slip
- Sell with and without an account; stop at the credit limit
- Quotation → customer order (stock is kept aside) → sale
- Lay-bys, deliveries, exchange deposits, returns and refunds
- Prices: customer, group, branch and standard lists; price rules; specials; otherwise worked out from cost
- Customer records, groups, notes and points
- Keep selling when the internet is down; customers with an account can order online

## 2. At a glance

| | |
|---|---|
| Menu entries | 23, in 6 sections |
| Screens that open from them | 14 |
| Entries on port 8002 today | 22 (13 daily, 9 under More) |
| Button at the top | New sale (`sales.pos`) |
| Opens on | Point of Sale |
| Routes in total | 108 |

## 3. The menu

Write in the last column what you want: keep, move, rename, hide or join.

### Selling

| # | Entry | What it is for | Address | Route | On 8002 today | Your wish |
|---|---|---|---|---|---|---|
| 1 | **Point of Sale** | Scan or search the part, take the money, print the slip. | `/sales/pos` | `sales.pos` | Counter sale | |
| 2 | **Find Parts for a Vehicle** | Pick the make, model and year to see what fits. Also in Stock. | `/vehicle-ref/fitment` | `vehicle-ref.fitment` | Find parts for a car | |

### Before the Sale

| # | Entry | What it is for | Address | Route | On 8002 today | Your wish |
|---|---|---|---|---|---|---|
| 3 | **Quotations** | Give a price now. Turn it into an order when the customer agrees. Quotations for repairs are in Workshop. | `/sales/quotes` | `sales.quotes.index` | Quotes | |
| 4 | **Customer Orders** | Keep stock aside for a customer who has said yes. | `/sales/orders` | `sales.orders.index` | Customer orders | |
| 5 | **Online Orders** | What customers ordered by themselves. Say yes or no. | `/sales/online-orders` | `sales.online-orders.index` | Online orders | |
| 6 | **Ordered for Customers** | Parts we ordered in for one customer: who to call, who still waits. | `/sales/special-orders` | `sales.special-orders.index` | Ordered for customers | |

### After the Sale

| # | Entry | What it is for | Address | Route | On 8002 today | Your wish |
|---|---|---|---|---|---|---|
| 7 | **Past Sales** | Find, open or reprint any past sale. | `/sales/invoices` | `sales.invoices.index` | Invoices | |
| 8 | **Deliveries** | Send goods out and get the note signed. | `/sales/delivery-notes` | `sales.delivery-notes.index` | Deliveries | |
| 9 | **Lay-bys** | Take a deposit and collect the rest over time. | `/sales/laybys` | `sales.laybys.index` | Lay-bys | |
| 10 | **Sales Returns & Refunds** | A customer brings a part back. | `/sales/credit-notes` | `sales.credit-notes.index` | Returns and refunds | |

### Till & Payments

| # | Entry | What it is for | Address | Route | On 8002 today | Your wish |
|---|---|---|---|---|---|---|
| 11 | **Cashier Shifts** | Count the drawer at the start and at the end. Also in Money. | `/finance/shifts` | `finance.shifts.index` | Cashier shifts | |
| 12 | **Money Received** | An account customer pays what they owe. Also in Money. | `/finance/receipts` | `finance.receipts.index` | Money received | |
| 13 | **End-of-Day Cash-Up** | Count the drawer and compare it with the day’s sales. | `/reports/cashup` | `reports.cashup` | End-of-day cash-up | |
| 14 | **Exchange Deposits** | Deposits held until the customer brings the old battery or starter back. | `/sales/exchange-deposits` | `sales.exchange-deposits.index` | Exchange deposits (More) | |

### Customers

| # | Entry | What it is for | Address | Route | On 8002 today | Your wish |
|---|---|---|---|---|---|---|
| 15 | **Customers** | One record for each customer, used by Sell, Workshop and Money. Open one to see their history. | `/customers` | `customers.index` | Customers (More) | |
| 16 | **Customer History** | Calls, visits and notes about customers. | `/customers/comms/log` | `customers.comms.index` | Calls and notes (More) | |
| 17 | **Customer Groups** | Groups that share one price list. | `/customers/groups` | `customers.groups.index` | Customer groups (More) | |
| 18 | **Loyalty Points** | Points earned and used. | `/customers/loyalty/programme` | `customers.loyalty.index` | Loyalty points (More) | |

### Prices & Set-up (folded at first)

| # | Entry | What it is for | Address | Route | On 8002 today | Your wish |
|---|---|---|---|---|---|---|
| 19 | **Price Lists** | Retail, trade and other lists, with a price for each part. | `/sales/price-lists` | `sales.price-lists.index` | Price lists (More) | |
| 20 | **Price Rules** | Prices worked out from cost, by rule. | `/sales/price-rules` | `sales.price-rules.index` | Price rules (More) | |
| 21 | **Discounts & Specials** | Lower prices between two days; they count at the till by themselves. | `/sales/promotions` | `sales.promotions.index` | Specials (More) | |
| 22 | **Selling without Internet** | Sales made while the internet was down, and which tills are ready for it. | `/sales/offline` | `sales.offline.index` | Selling without internet (More) | |
| 23 | **Sales Settings** | The settings of Sell only. | `/admin/settings/sales` | `admin.settings.sales` | new | |

## 4. Screens that open from these

They are not in the menu. You reach them with a button or by opening a line.

| From | Screen | Address | Route |
|---|---|---|---|
| Customers | New customer | `/customers/create` | `customers.create` |
| Customers | One customer: balance, credit left, account activity, their cars and papers | `/customers/{customer}` | `customers.show` |
| Customers | Change a customer | `/customers/{customer}/edit` | `customers.edit` |
| Sales Returns & Refunds | One return or refund | `/sales/credit-notes/{creditNote}` | `sales.credit-notes.show` |
| Deliveries | One delivery and its signature | `/sales/delivery-notes/{deliveryNote}` | `sales.delivery-notes.show` |
| Past Sales | One invoice: print, send, take a return | `/sales/invoices/{invoice}` | `sales.invoices.show` |
| Sales Returns & Refunds | Return parts from an invoice (three steps) | `/sales/invoices/{invoice}/credit` | `sales.credit-notes.create` |
| Lay-bys | New lay-by | `/sales/laybys/create` | `sales.laybys.create` |
| Lay-bys | One lay-by: payments, hand-over, cancel | `/sales/laybys/{layby}` | `sales.laybys.show` |
| Customer Orders | New customer order | `/sales/orders/create` | `sales.orders.create` |
| Customer Orders | One customer order: keep aside, take a deposit, turn into a sale | `/sales/orders/{order}` | `sales.orders.show` |
| Price Lists | One price list and its prices | `/sales/price-lists/{priceList}` | `sales.price-lists.show` |
| Quotations | New quotation | `/sales/quotes/create` | `sales.quotes.create` |
| Quotations | One quotation: send it, turn it into an order or a sale | `/sales/quotes/{quote}` | `sales.quotes.show` |

## 5. Connections with other modules

**It gives to**

| Module | What |
|---|---|
| Stock | A sale takes parts off the shelf; a return puts them back; an order or lay-by keeps them aside |
| Money | Each sale, deposit and refund goes into the books; a sale on account becomes money owed to us |
| Buy | *Ordered for Customers* puts the part on *What to Order* |
| Reports | All sales reports |
| Home | Below-cost sales and large refunds become alerts |

**It gets from**

| Module | What |
|---|---|
| Stock | Parts, quantities, shelf, kits, and which part fits which car |
| Workshop | A finished job becomes an invoice in *Sales Transactions* |
| Buy | Tells when a customer’s part has come in |
| Money | Receipts lower what a customer owes |
| My business | VAT, slip layout, numbers, discount limits |

## 6. Who sees what at first

An owner can change this under My business, *Roles & Permissions*. *Superuser* sees everything.

| Role | Entries |
|---|---|
| Admin | all except Point of Sale, Find Parts for a Vehicle |
| Manager | all 23 |
| Cashier | all except Customer Groups, Price Rules, Selling without Internet, Sales Settings |
| Buyer | Find Parts for a Vehicle |
| Accountant | Find Parts for a Vehicle, Past Sales, Sales Returns & Refunds, Cashier Shifts, Money Received, End-of-Day Cash-Up, Customers, Customer Groups |
| Workshop | Find Parts for a Vehicle, Past Sales, Cashier Shifts, Customers |
| Inventory Clerk | Find Parts for a Vehicle |
| Branch manager | all except Sales Settings |
| Mechanic | Find Parts for a Vehicle |
| Outside accountant | Find Parts for a Vehicle, Past Sales, Sales Returns & Refunds, Money Received, Customers |
| Workshop tablet | Find Parts for a Vehicle |

**Switches.** These entries only show when the business says yes under My business, *Business Capabilities*:

| Switch | At first | Entries |
|---|---|---|
| We sell parts over the counter | depends on the kind of business | Point of Sale |
| We keep parts aside for customers (customer orders) | depends on the kind of business | Customer Orders |
| Customers with an account can order online | off | Online Orders |
| We order parts in for a customer | depends on the kind of business | Ordered for Customers |
| We deliver goods | off | Deliveries |
| We sell on lay-by | depends on the kind of business | Lay-bys |
| Each cashier counts their own drawer (shifts) | off | Cashier Shifts |
| We take a deposit until the customer brings the old unit (batteries, starters) | depends on the kind of business | Exchange Deposits |
| We give loyalty points | off | Loyalty Points |
| We keep parts on our own shelves | depends on the kind of business | Price Lists |
| Our prices follow rules: more on some parts, less on others | off | Price Rules |
| We run specials | depends on the kind of business | Discounts & Specials |

## 7. Worth knowing when you rearrange

- *Point of Sale* stands first; on 8002 it is still seventh until this version goes there.
- *Cashier Shifts* and *Money Received* are also in Money; *Find Parts for a Vehicle* is also in Stock.
- *Money Received* was *Receipts*, and *Past Sales* was *Sales Transactions*, until 2026-12-23; Search still knows the old names.

## 8. All other routes

Buttons, files and lookups behind the screens. They never need a menu entry.

| Belongs to | Kind | Address | Route |
|---|---|---|---|
| Customers | save or do | `/customers` | `customers.store` |
| Customers | file or print | `/customers/export` | `customers.export` |
| Customers | change | `/customers/{customer}` | `customers.update` |
| Customers | save or do | `/customers/{customer}/forget` | `customers.forget` |
| Customers | save or do | `/customers/{customer}/hold` | `customers.hold` |
| Customers | file or print | `/customers/{customer}/statement` | `customers.statement` |
| Customers | file or print | `/customers/{customer}/statement.csv` | `customers.statement.csv` |
| Customer History | lookup | `/customers/comms/customer-lookup` | `customers.comms.customer-lookup` |
| Customer History | save or do | `/customers/comms/log` | `customers.comms.store` |
| Customer Groups | save or do | `/customers/groups` | `customers.groups.store` |
| Customer Groups | change | `/customers/groups/{group}` | `customers.groups.update` |
| Loyalty Points | save or do | `/customers/{customer}/loyalty` | `customers.loyalty.use` |
| End-of-Day Cash-Up | file or print | `/reports/cashup/print` | `reports.cashup.print` |
| Other | save or do | `/sales/clear-out/{row}` | `sales.clear-out.store` |
| Sales Returns & Refunds | file or print | `/sales/credit-notes/export` | `sales.credit-notes.export` |
| Sales Returns & Refunds | file or print | `/sales/credit-notes/{creditNote}/print` | `sales.credit-notes.print` |
| Sales Returns & Refunds | save or do | `/sales/invoices/{invoice}/credit` | `sales.credit-notes.store` |
| Deliveries | save or do | `/sales/delivery-notes` | `sales.delivery-notes.store` |
| Deliveries | lookup | `/sales/delivery-notes/customer-lookup` | `sales.delivery-notes.customer-lookup` |
| Deliveries | file or print | `/sales/delivery-notes/export` | `sales.delivery-notes.export` |
| Deliveries | save or do | `/sales/delivery-notes/{deliveryNote}/transition` | `sales.delivery-notes.transition` |
| Exchange Deposits | save or do | `/sales/exchange-deposits/send` | `sales.exchange-deposits.send` |
| Exchange Deposits | save or do | `/sales/exchange-deposits/{deposit}/give-back` | `sales.exchange-deposits.give-back` |
| Exchange Deposits | save or do | `/sales/exchange-deposits/{deposit}/keep` | `sales.exchange-deposits.keep` |
| Past Sales | file or print | `/sales/invoices/export` | `sales.invoices.export` |
| Past Sales | save or do | `/sales/invoices/{invoice}/car` | `sales.invoices.car` |
| Past Sales | file or print | `/sales/invoices/{invoice}/print` | `sales.invoices.print` |
| Past Sales | file or print | `/sales/invoices/{invoice}/receipt` | `sales.invoices.receipt` |
| Lay-bys | save or do | `/sales/laybys` | `sales.laybys.store` |
| Lay-bys | file or print | `/sales/laybys/export` | `sales.laybys.export` |
| Lay-bys | save or do | `/sales/laybys/{layby}/cancel` | `sales.laybys.cancel` |
| Lay-bys | save or do | `/sales/laybys/{layby}/goods` | `sales.laybys.goods` |
| Lay-bys | save or do | `/sales/laybys/{layby}/hand-over` | `sales.laybys.hand-over` |
| Lay-bys | save or do | `/sales/laybys/{layby}/payment` | `sales.laybys.payment` |
| Selling without Internet | save or do | `/sales/offline` | `sales.offline.register` |
| Selling without Internet | save or do | `/sales/offline/sales/{sale}/checked` | `sales.offline.checked` |
| Selling without Internet | save or do | `/sales/offline/sales/{sale}/retry` | `sales.offline.retry` |
| Selling without Internet | save or do | `/sales/offline/{till}/stop` | `sales.offline.stop` |
| Online Orders | save or do | `/sales/online-orders/people` | `sales.online-orders.people.store` |
| Online Orders | save or do | `/sales/online-orders/people/{person}/link` | `sales.online-orders.people.link` |
| Online Orders | save or do | `/sales/online-orders/people/{person}/off` | `sales.online-orders.people.off` |
| Online Orders | save or do | `/sales/online-orders/{order}/accept` | `sales.online-orders.accept` |
| Online Orders | save or do | `/sales/online-orders/{order}/decline` | `sales.online-orders.decline` |
| Customer Orders | save or do | `/sales/orders` | `sales.orders.store` |
| Customer Orders | file or print | `/sales/orders/export` | `sales.orders.export` |
| Customer Orders | save or do | `/sales/orders/{order}/cancel` | `sales.orders.cancel` |
| Customer Orders | save or do | `/sales/orders/{order}/fulfil` | `sales.orders.fulfil` |
| Point of Sale | save or do | `/sales/pos` | `sales.pos.store` |
| Point of Sale | save or do | `/sales/pos/approve-discount` | `sales.pos.approve-discount` |
| Point of Sale | lookup | `/sales/pos/customer-lookup` | `sales.pos.customer-lookup` |
| Point of Sale | lookup | `/sales/pos/offline/data` | `sales.pos.offline.data` |
| Point of Sale | save or do | `/sales/pos/offline/send` | `sales.pos.offline.send` |
| Point of Sale | lookup | `/sales/pos/part-lookup` | `sales.pos.part-lookup` |
| Point of Sale | save or do | `/sales/pos/verify-supervisor` | `sales.pos.verify-supervisor` |
| Price Lists | save or do | `/sales/price-lists` | `sales.price-lists.store` |
| Price Lists | save or do | `/sales/price-lists/{priceList}/items` | `sales.price-lists.items.store` |
| Price Lists | change | `/sales/price-lists/{priceList}/items/{item}` | `sales.price-lists.items.update` |
| Price Lists | remove | `/sales/price-lists/{priceList}/items/{item}` | `sales.price-lists.items.destroy` |
| Price Lists | save or do | `/sales/price-lists/{priceList}/planned` | `sales.price-lists.planned.store` |
| Price Lists | remove | `/sales/price-lists/{priceList}/planned` | `sales.price-lists.planned.destroy` |
| Price Rules | save or do | `/sales/price-rules` | `sales.price-rules.store` |
| Price Rules | lookup | `/sales/price-rules/try` | `sales.price-rules.try` |
| Price Rules | change | `/sales/price-rules/{rule}` | `sales.price-rules.update` |
| Price Rules | remove | `/sales/price-rules/{rule}` | `sales.price-rules.destroy` |
| Price Rules | save or do | `/sales/price-rules/{rule}/move` | `sales.price-rules.move` |
| Discounts & Specials | save or do | `/sales/promotions` | `sales.promotions.store` |
| Discounts & Specials | save or do | `/sales/promotions/{promotion}/toggle` | `sales.promotions.toggle` |
| Quotations | save or do | `/sales/quotes` | `sales.quotes.store` |
| Quotations | file or print | `/sales/quotes/export` | `sales.quotes.export` |
| Quotations | save or do | `/sales/quotes/{quote}/convert` | `sales.quotes.convert` |
| Quotations | file or print | `/sales/quotes/{quote}/print` | `sales.quotes.print` |
| Ordered for Customers | save or do | `/sales/special-orders` | `sales.special-orders.store` |
| Ordered for Customers | save or do | `/sales/special-orders/{special}/cancel` | `sales.special-orders.cancel` |
| Ordered for Customers | save or do | `/sales/special-orders/{special}/told` | `sales.special-orders.told` |
