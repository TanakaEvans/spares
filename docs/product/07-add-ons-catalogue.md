# 7. Add-ons catalogue

> Part of the [product plan](README.md). Status: the first ten approved 2026-12-22; the rest proposed. The first ten are tasks in [tasks/20-selling-add-ons.md](../tasks/20-selling-add-ons.md); the rest are a backlog to pick from as customers ask.

**How to read this.** *Size*: S = days, M = 1–2 weeks, L = 3–5 weeks. *Edition*: S = Starter, B = Business, E = Enterprise; "+" means sold as a paid extra on that edition. *Net* = needs a live line even at the counter; everything else follows the offline rules in [10 §10.10](10-saas-architecture.md). *Worth* = how much it helps sell or earn: ★ to ★★★.

Every add-on sits behind a feature switch (Phase 10), fits one of the seven menus, uses plain words, and ships with tests and a page guide.

Owners buy add-ons themselves in *My plan*; we set the price in the console.

## A. Selling more at the counter

| # | Add-on | What it does | Size | Edition | Net | Worth |
|--:|--------|--------------|:----:|:-------:|:---:|:-----:|
| A1 | **Price rules** | Mark-up by part type, brand or cost band; margin floor; round to .95/.99; price levels (retail, trade, fleet, staff). Replaces one global mark-up | M | S | | ★★★ |
| A2 | **Quote follow-up** | Open quotes list with "call back" dates, reasons lost, win rate per seller | S | S | | ★★ |
| A3 | **WhatsApp documents** | Send quote, invoice, statement as a PDF link or text from any document page; log it | S | S | partly | ★★★ |
| A4 | **Gift vouchers and store credit** | Sell and redeem vouchers; refunds to store credit | M | B | | ★ |
| A5 | **Seller targets and commission** | Sales and profit per seller against a target; commission report | S | B | | ★★ |
| A6 | **Price checker screen** | A customer-facing screen or tablet: scan a part, see price and stock | S | B+ | | ★ |
| A7 | **Second screen at the till** | Customer sees the items and total while the cashier works | S | B | | ★ |
| A8 | **Returns control** | Return reasons, limits per cashier, manager approval above a value, pattern report | S | S | | ★★ |
| A9 | **Cashier shifts and floats** | Open a shift with a float, cash drops, close with a count; over/short per cashier | M | S | | ★★★ |
| A10 | **Fitment "also needed"** | When a part is added, suggest what usually goes with it (pads → discs, wear sensor, brake fluid) from sales history and kits | M | B | | ★★ |

## B. Reaching customers outside the shop

| # | Add-on | What it does | Size | Edition | Net | Worth |
|--:|--------|--------------|:----:|:-------:|:---:|:-----:|
| B1 | **Trade portal** | Account customers (garages, fleets) log in, search by car, see their prices and stock, order, see statements. Orders land as customer orders | L | B+ | yes | ★★★ |
| B2 | **WhatsApp catalogue link** | Share a part or a kit with photo and price; the reply becomes a quote | M | B+ | yes | ★★ |
| B3 | **Online shop feed** | Push parts, prices and stock to an online store; pull orders | L | B+ | yes | ★★ |
| B4 | **Delivery runs** | Group deliveries into a run, driver's phone shows stops, customer signs on the phone, cash collected is banked to the run | M | B | partly | ★★ |
| B5 | **SMS gateway** | Reminders and "your part has arrived" by SMS; sold as bundles | S | S+ | yes | ★★ |
| B6 | **Customer car garage** | A customer's cars and service history on a link they can open; service booking request | M | B+ | yes | ★ |
| B7 | **Fleet accounts** | Fleet customer with many cars: order number required, spend per car, monthly report, service schedule per car | M | B | | ★★★ |
| B8 | **Insurance and warranty-company jobs** | Assessor approval step, excess paid by owner, balance billed to insurer | M | B | | ★★ |

## C. Stock that earns

| # | Add-on | What it does | Size | Edition | Net | Worth |
|--:|--------|--------------|:----:|:-------:|:---:|:-----:|
| C1 | **Stock health** | ABC ranking, days of stock, dead stock (no sale in N days) with clear-out price suggestions, return on stock per part type | M | S | | ★★★ |
| C2 | **Smart ordering** | Suggested quantities from sales history, season, lead time and lost sales; minimum order value per supplier | L | B | | ★★★ |
| C3 | **Phone stock count and receiving** | Count shelves and receive deliveries with a phone camera as the scanner | M | B+ | | ★★★ |
| C4 | **Shelf labels and shelf audit** | Labels for shelves; "what should be on this shelf" check | S | S | | ★ |
| C5 | **Price-file updates** | Load a supplier's new price file; see what went up or down; update selling prices by rule; flag parts now sold below margin | M | S | | ★★★ |
| C6 | **Landed cost** | Spread freight, duty and clearing over an import shipment so parts carry true cost | M | B | | ★★ |
| C7 | **Consignment stock** | Supplier-owned stock on our shelves; pay when sold | M | B | | ★ |
| C8 | **Supplier rebates** | Track volume targets and rebates earned | M | E | | ★ |
| C9 | **Batteries and tyres pack** | Battery serial + warranty months + scrap deposit; tyre size search and DOT age | M | S+ | | ★★ |
| C10 | **Used parts (breakers)** | Buy a vehicle, strip it, put the parts into stock with the cost shared out; sell with condition grades and photos | L | S+ | | ★★ (a separate market) |
| C11 | **Part photos** | Photo per part from a phone; shown at the till and on the portal | S | S | | ★ |
| C12 | **Electronic ordering to the wholesaler** | Send orders to a partner wholesaler and get availability and an order confirmation back | L | partner | yes | ★★★ |

## D. Money and control

| # | Add-on | What it does | Size | Edition | Net | Worth |
|--:|--------|--------------|:----:|:-------:|:---:|:-----:|
| D1 | **Bank statement import** | Load the bank's CSV/OFX file; match lines to receipts, payments and expenses automatically; unknown lines become expenses in two clicks | M | S | | ★★★ |
| D2 | **Accountant export** | Export journals, customers, suppliers and trial balance in Sage and Xero import layouts; read-only accountant login | M | S | | ★★★ |
| D3 | **VAT201 worksheet** | The VAT return laid out in the boxes of the SARS form, with the list behind each box | S | S | | ★★ |
| D4 | **Card machine and QR payments** | Send the amount to the card machine; record QR-wallet payments with their reference | M | S+ | yes | ★★ (depends on the provider) |
| D5 | **Payment links** | A link in the reminder that lets the customer pay; the receipt is recorded when paid | M | B+ | yes | ★★ |
| D6 | **Credit applications** | Form, references, approval, limit and terms; review dates | S | B | | ★ |
| D7 | **Interest and handover** | Interest on late accounts; hand a debtor over to a collector with the papers | S | B | | ★ |
| D8 | **Supplier invoice reading** | Photograph a supplier invoice; the lines are read and matched to the order, ready to check | L | B+ | yes | ★★ |
| D9 | **Staff loans and advances** | Record advances given from the till and their repayment | S | S | | ★★ |
| D10 | **Timesheets and wages export** | Hours per employee from clocking; export for payroll | M | B | | ★ |
| D11 | **Fixed assets** | Register, depreciation journals | M | E | | ★ |
| D12 | **Budgets** | Budget per expense kind and branch; actual against budget on Money today | M | E | | ★★ |

## E. Workshop extras (beyond Phase 16)

| # | Add-on | What it does | Size | Edition | Net | Worth |
|--:|--------|--------------|:----:|:-------:|:---:|:-----:|
| E1 | **Online approval link** | Customer taps *Yes* on a link with photos of the fault | S | B+ | yes | ★★★ |
| E2 | **Labour times guide** | Standard hours per job per car, entered locally or loaded from a file | M | B | | ★★ |
| E3 | **Bays and lifts** | Book work to a bay; see bay use | S | B | | ★ |
| E4 | **Tyre and battery fitting quick jobs** | A two-screen job for fit-while-you-wait work | S | B | | ★★ |
| E5 | **Service plans** | Prepaid service packages per car, used up visit by visit | M | B | | ★★ |
| E6 | **Courtesy and loan cars** | Which loan car is with which customer | S | B | | ★ |
| E7 | **Tools and equipment register** | Who has which special tool; calibration dates | S | B | | ★ |
| E8 | **Roadworthy and inspection reports** | Printed multi-point inspection with traffic-light results | S | B | | ★★ |

## F. Owner and group

| # | Add-on | What it does | Size | Edition | Net | Worth |
|--:|--------|--------------|:----:|:-------:|:---:|:-----:|
| F1 | **Owner's phone app** | The Overview (Phase 12) is already on the phone; this adds push alerts and a home-screen app | M | S+ | yes | ★★★ |
| F2 | **Daily and weekly summary** | Sent by email or WhatsApp at closing | S | S | partly | ★★ |
| F3 | **Ask your business** | Type a question ("which parts made the most profit last month?") and get the answer with the list behind it. Uses an AI service; answers come only from the business's own figures | L | B+ | yes | ★★ |
| F4 | **Smart part search** | Describe the problem or part in everyday words or a photo; get the likely parts for that car | L | B+ | yes | ★★ |
| F5 | **Branch league table** | Branches ranked on sales, profit, debtors, stock days | S | B | | ★★ |
| F6 | **Exception alerts** | Told at once: sale below margin, large refund, stock correction above a value, price changed, till short | S | S | | ★★★ |
| F7 | **Report builder** | Choose columns and filters, save, schedule | L | E | | ★★ |
| F8 | **Document storage** | Attach files to any customer, supplier, part, job or expense | S | S | | ★ |

## G. Not planned (decided)

- **Other screen languages** — owner decided English only (2026-12-22).
- **Receiving goods without an order** — owner decided no; quick order-and-receive covers the need.

## Suggested first ten (Phase 17)

Chosen for worth against size, and because each can be shown in a sales demo:

1. A1 Price rules · 2. C1 Stock health · 3. D1 Bank statement import · 4. D2 Accountant export · 5. A9 Cashier shifts and floats · 6. C5 Price-file updates · 7. A3 WhatsApp documents · 8. F6 Exception alerts · 9. C3 Phone stock count and receiving · 10. B1 Trade portal

Then by demand: B7 Fleet accounts, C2 Smart ordering, F1 Owner's phone app, E1 Online approval link, C12 Electronic ordering (when a wholesaler partner signs).
