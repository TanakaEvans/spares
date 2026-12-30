# Buy

> Part of the [module map](README.md). Written 2026-12-23 from the menus and routes in the program.

## 1. What it does

Getting parts in: deciding what to order, ordering, receiving, checking and sending back, and the supplier records.

- See what is low, asked for by customers or needed by jobs, and make the orders from it
- Compare supplier prices and load new price files
- Order, receive against the order, enter the supplier’s bill
- Check bill, order and delivery against each other
- Return goods and follow the credit
- Import shipments with freight and duty in the cost
- One order for all branches

## 2. At a glance

| | |
|---|---|
| Menu entries | 18, in 5 sections |
| Screens that open from them | 16 |
| Entries on port 8002 today | 16 (9 daily, 7 under More) |
| Button at the top | New order (`purchasing.orders.create`) |
| Opens on | Purchase Overview |
| Routes in total | 67 |

## 3. The menu

Write in the last column what you want: keep, move, rename, hide or join.

### Deciding What to Buy

| # | Entry | What it is for | Address | Route | On 8002 today | Your wish |
|---|---|---|---|---|---|---|
| 1 | **Purchase Overview** | What must be ordered, what is coming, and what is late. | `/purchasing` | `purchasing.overview` | new | |
| 2 | **Purchase Requisitions** | Ask for parts to be bought, and see what staff, jobs and customers wait for. Opens *New requisition* and the page of one requisition. | `/purchasing/requisitions` | `purchasing.requisitions.index` | new | |
| 3 | **What to Order** | See what is asked for or running low and tick what you want. Also in Stock. | `/inventory/reorder` | `inventory.reorder.index` | What to order | |
| 4 | **Compare Prices** | See which supplier is cheapest for the part. | `/purchasing/price-comparison` | `purchasing.price-comparison.index` | Compare prices | |

### Ordering

| # | Entry | What it is for | Address | Route | On 8002 today | Your wish |
|---|---|---|---|---|---|---|
| 5 | **Purchase Orders** | Send the order and see what is still coming. | `/purchasing/orders` | `purchasing.orders.index` | Orders to suppliers | |
| 6 | **Order for All Branches** | What every branch needs, in one list. | `/purchasing/for-all-branches` | `purchasing.group-orders.index` | Order for all branches | |
| 7 | **Import Shipments** | Goods from other countries, with freight and duty added to the cost. | `/purchasing/imports` | `purchasing.imports.index` | Import shipments (More) | |

### Goods Coming In

| # | Entry | What it is for | Address | Route | On 8002 today | Your wish |
|---|---|---|---|---|---|---|
| 8 | **Goods Received** | Count what arrived. It goes straight into stock. | `/purchasing/grns` | `purchasing.grns.index` | Receive goods | |
| 9 | **Purchase Returns** | Return wrong or damaged parts. | `/purchasing/returns` | `purchasing.returns.index` | Send goods back | |
| 10 | **Supplier Credits** | Check that the supplier gave the money back. | `/purchasing/supplier-credits` | `purchasing.supplier-credits.index` | Supplier credits | |
| 11 | **Purchase History** | Every part that came in, from whom and at what cost. | `/purchasing/history` | `purchasing.history.index` | new | |

### Suppliers

| # | Entry | What it is for | Address | Route | On 8002 today | Your wish |
|---|---|---|---|---|---|---|
| 12 | **Suppliers** | One record for each supplier. | `/suppliers` | `suppliers.index` | Suppliers (More) | |
| 13 | **Supplier Contacts** | The people to call at each supplier. | `/suppliers/lists/contacts` | `suppliers.contacts.index` | Supplier contacts (More) | |
| 14 | **Supplier Performance** | Who delivers on time and in full. | `/suppliers/lists/performance` | `suppliers.performance.index` | Supplier scorecard (More) | |

### Set-up (folded at first)

| # | Entry | What it is for | Address | Route | On 8002 today | Your wish |
|---|---|---|---|---|---|---|
| 15 | **Who Supplies What** | Which supplier has which part, and whom you prefer. | `/suppliers/lists/approved` | `suppliers.approved.index` | Preferred suppliers (More) | |
| 16 | **Supplier Prices** | Load a price file and see what changed. | `/suppliers/price-files` | `suppliers.pricelists.index` | Supplier prices (More) | |
| 17 | **What Customers Asked For** | Parts customers wanted that could not be sold. | `/inventory/asked-for` | `inventory.asked-for.index` | What customers asked for (More) | |
| 18 | **Purchasing Settings** | The settings of Buy only. | `/admin/settings/purchasing` | `admin.settings.purchasing` | new | |

**No longer in this menu**

- Supplier invoices (`purchasing.invoices.index`): now in Money, as *Supplier Bills*
- Pay suppliers (`finance.payments.index`): now in Money, as *Supplier Payments*

## 4. Screens that open from these

They are not in the menu. You reach them with a button or by opening a line.

| From | Screen | Address | Route |
|---|---|---|---|
| Goods Received | One delivery: labels, supplier bill | `/purchasing/grns/{grn}` | `purchasing.grns.show` |
| Import Shipments | One import shipment and its extra costs | `/purchasing/imports/{shipment}` | `purchasing.imports.show` |
| Purchase Orders | New order to a supplier | `/purchasing/orders/create` | `purchasing.orders.create` |
| Purchase Orders | One order: send, receive, close | `/purchasing/orders/{order}` | `purchasing.orders.show` |
| Goods Received | Receive goods with a phone | `/purchasing/orders/{order}/phone` | `purchasing.grns.phone` |
| Goods Received | Receive goods against an order | `/purchasing/orders/{order}/receive` | `purchasing.grns.create` |
| Purchase Returns | Send goods back to a supplier | `/purchasing/returns/create` | `purchasing.returns.create` |
| Purchase Returns | One return to a supplier | `/purchasing/returns/{supplierReturn}` | `purchasing.returns.show` |
| Suppliers | New supplier | `/suppliers/create` | `suppliers.create` |
| Suppliers | One supplier. Tabs: Orders, Receipts, Invoices, Payments, Returns, Price Lists, Sent, Contacts | `/suppliers/{supplier}` | `suppliers.show` |
| Suppliers | Change a supplier | `/suppliers/{supplier}/edit` | `suppliers.edit` |
| Supplier Prices | Load a price file of a supplier | `/suppliers/{supplier}/price-lists/import` | `suppliers.pricelists.import` |
| Supplier Prices | What went up or down in a new price file | `/suppliers/{supplier}/price-lists/{priceList}/changes` | `suppliers.pricelists.changes` |

## 5. Connections with other modules

**It gives to**

| Module | What |
|---|---|
| Stock | Goods received go straight into stock and set the average cost |
| Money | A supplier bill becomes money we owe; a return lowers it |
| Workshop | Parts ordered for a job are marked as arrived on that job |
| Sell | A customer’s special order is ready to collect |
| Reports | Purchasing reports |

**It gets from**

| Module | What |
|---|---|
| Stock | Low stock, brands, shelves and labels |
| Workshop | Missing parts of jobs become *Purchase Requisitions* |
| Sell | Parts ordered in for customers, and what they asked for |
| Money | Payments to suppliers |
| My business | Large orders wait for a yes |

## 6. Who sees what at first

An owner can change this under My business, *Roles & Permissions*. *Superuser* sees everything.

| Role | Entries |
|---|---|
| Admin | all except Purchase Overview |
| Manager | all 18 |
| Cashier | none |
| Buyer | all except Purchasing Settings |
| Accountant | Purchase Orders, Goods Received, Supplier Credits, Suppliers |
| Workshop | none |
| Inventory Clerk | What to Order, Purchase Orders, Goods Received, Purchase Returns, Suppliers, What Customers Asked For |
| Branch manager | all except Purchasing Settings |
| Mechanic | none |
| Outside accountant | Suppliers |
| Workshop tablet | none |

**Switches.** These entries only show when the business says yes under My business, *Business Capabilities*:

| Switch | At first | Entries |
|---|---|---|
| We keep parts on our own shelves | depends on the kind of business | What to Order, Compare Prices, Supplier Performance, Who Supplies What |
| One branch or store supplies the others | off | Order for All Branches |
| We import from other countries | off | Import Shipments |
| We look at new supplier prices before we use them | off | Supplier Prices |
| We keep a list of what customers asked for and we could not sell | on | What Customers Asked For |

## 7. Worth knowing when you rearrange

- *Supplier Bills* and *Supplier Payments* live in Money; the bill is still entered from the delivery page in Buy.
- *What to Order* is the same screen as in Stock, now under one name in both.

## 8. All other routes

Buttons, files and lookups behind the screens. They never need a menu entry.

| Belongs to | Kind | Address | Route |
|---|---|---|---|
| What Customers Asked For | save or do | `/inventory/asked-for` | `inventory.asked-for.store` |
| What Customers Asked For | save or do | `/inventory/asked-for/{part}/stock` | `inventory.asked-for.stock` |
| Order for All Branches | save or do | `/purchasing/for-all-branches` | `purchasing.group-orders.store` |
| Goods Received | file or print | `/purchasing/grns/export` | `purchasing.grns.export` |
| Goods Received | save or do | `/purchasing/orders/{order}/receive` | `purchasing.grns.store` |
| Import Shipments | save or do | `/purchasing/imports` | `purchasing.imports.store` |
| Import Shipments | save or do | `/purchasing/imports/{shipment}/transition` | `purchasing.imports.transition` |
| Purchase Orders | save or do | `/purchasing/orders` | `purchasing.orders.store` |
| Purchase Orders | file or print | `/purchasing/orders/export` | `purchasing.orders.export` |
| Purchase Orders | lookup | `/purchasing/orders/part-lookup` | `purchasing.orders.part-lookup` |
| Purchase Orders | file or print | `/purchasing/orders/{order}/print` | `purchasing.orders.print` |
| Purchase Orders | save or do | `/purchasing/orders/{order}/transition` | `purchasing.orders.transition` |
| Purchase Returns | save or do | `/purchasing/returns` | `purchasing.returns.store` |
| Purchase Returns | file or print | `/purchasing/returns/export` | `purchasing.returns.export` |
| Purchase Returns | save or do | `/purchasing/returns/{return}/credit` | `purchasing.returns.credit` |
| Purchase Returns | save or do | `/purchasing/returns/{return}/ship` | `purchasing.returns.ship` |
| Supplier Credits | file or print | `/purchasing/supplier-credits/export` | `purchasing.supplier-credits.export` |
| Suppliers | save or do | `/suppliers` | `suppliers.store` |
| Suppliers | file or print | `/suppliers/export` | `suppliers.export` |
| Suppliers | change | `/suppliers/{supplier}` | `suppliers.update` |
| Supplier Contacts | save or do | `/suppliers/{supplier}/contacts` | `suppliers.contacts.store` |
| Supplier Prices | save or do | `/suppliers/{supplier}/price-lists` | `suppliers.pricelists.store` |
| Supplier Prices | save or do | `/suppliers/{supplier}/price-lists/preview` | `suppliers.pricelists.preview` |
| Supplier Prices | file or print | `/suppliers/{supplier}/price-lists/template` | `suppliers.pricelists.template` |
| Supplier Prices | remove | `/suppliers/{supplier}/price-lists/{priceList}` | `suppliers.pricelists.destroy` |
| Supplier Prices | save or do | `/suppliers/{supplier}/price-lists/{priceList}/activate` | `suppliers.pricelists.activate` |
| Supplier Prices | change | `/suppliers/{supplier}/price-lists/{priceList}/selling` | `suppliers.pricelists.selling` |
