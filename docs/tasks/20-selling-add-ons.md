# Tasks — Phase 17: Selling add-ons (first ten)

> Legend: `[ ]` todo · `[~]` in progress · `[x]` done — a task is only `[x]` when code is written, automated tests pass, AND the feature was functionally exercised per [testing-strategy.md](../testing-strategy.md).
>
> **Status: approved by the owner 2026-12-22, in this order.** Catalogue and reasons: [product/07-add-ons-catalogue.md](../product/07-add-ons-catalogue.md). **One add-on at a time; finish it before starting the next.** The order below is a suggestion — paying customers decide.

## Definition of done for every add-on
> Checked again for each add-on; an add-on's own list below is only ticked when all of this is true for it.

- Feature switch in `config/features.php`; plan and price set in the console; bought in *My plan*; off = invisible
- Passes `TenancyIsolationTest`; heavy work limited per business
- A short spec in the right `docs/modules/` folder before code
- Menu, `config/navigation.php`, `config/search_pages.php`, SystemRoute seeds, role grants
- Feature tests; full suite green; System check green
- Page guide; browser pass on a throwaway database
- One-page sales sheet in `docs/marketing/` (what it does, who it is for, price)

---

## 17.1 Price rules (A1)
- [x] `price_rules` (scope: part type, brand, cost band, customer group; mark-up %; margin floor %; rounding `none|.95|.99|whole`; priority; dates; branch) — done 2026-12-22
- [x] `PricingService::resolve()` order: customer list → default list → **rules** → global mark-up; returns which rule applied — done 2026-12-22
- [x] **Price rules** screen (Sell › More) with a *Try it* box (enter a part, see the price and why) — done 2026-12-22
- [x] Margin floor blocks or needs a supervisor; audited — done 2026-12-22
- [x] Tests: rule priority; rounding; floor; explanation text — done 2026-12-22

> Spec: [2.13](../modules/02-sales-pos/2.13-price-rules.md). The order is moved with arrows instead of a typed priority.

## 17.2 Stock health (C1)
- [x] `StockHealthService`: ABC by profit, days of stock, last sale, dead after `inventory.dead_stock_days`, return on stock per part type — done 2026-12-22
- [x] **Stock health** screen (Stock) with tabs: Fast movers · Slow · Dead · Too much · Too little; clear-out price suggestion (never below cost without approval) — done 2026-12-22
- [x] Tests on a fixed data set — done 2026-12-22
> Spec: [1.11](../modules/01-inventory-management/1.11-stock-health.md). Worked out every night into `stock_health`, so it stays quick with many parts.
- [x] Found on the way: **Specials** (`promotions`) could be written down, but no price at the till looked at them. Now they count ([2.7](../modules/02-sales-pos/2.7-promotions-discounts.md)) — done 2026-12-23

## 17.3 Bank statement import (D1)
- [x] Parsers for CSV (column mapping remembered per bank account) and OFX — done 2026-12-23 (also Excel; `BankFile`)
- [x] Matching: amount + date window + reference to receipts, payments, expenses, banked takings; confidence shown — done 2026-12-23 (sure ones by themselves, the rest as *Is it this?*)
- [x] Unmatched line → *This was an expense* / *This was a customer payment* in two clicks — done 2026-12-23
- [x] Bank screen: balance per books against balance per statement; reconciled-to date — done 2026-12-23
- [x] Tests: duplicate file refused; matches; unmatched to expense posts correctly — done 2026-12-23 (`BankStatementTest`)
- [ ] Try it with a real file of each bank our first customers use (FNB, Absa, Standard Bank, Nedbank, Capitec; CBZ, Stanbic): only made-up files were tested so far

## 17.4 Accountant export (D2)
- [x] Export layouts: journals, customers, suppliers, trial balance — generic CSV plus Sage and Xero column layouts — done 2026-12-23 (Sage Accounting and Sage 50 Pastel from Sage's own articles)
- [ ] Let a practising accountant load one file in Sage Accounting, Sage 50 Pastel and Xero. The Xero layout is **not** from Xero itself: its help page could not be read
- [x] Read-only **Accountant** role preset — done 2026-12-23 (role *Outside accountant*)
- [x] Month pack: P&L, balance sheet, trial balance, VAT report, debtors and creditors ageing as one zip — done 2026-12-23 (ageing as on the last day, from the ledger)
- [x] Tests: exported journals total to the trial balance — done 2026-12-23 (`AccountantExportTest`)

## 17.5 Cashier shifts and floats (A9)
- [x] `till_shifts` (cashier, branch, opened with float, cash drops, closed with count, over/short) — done 2026-12-23
- [x] Till requires an open shift when the switch is on; shift handover; over/short to 6950 — done 2026-12-23
- [x] Cash-up reads shifts; over/short per cashier report — done 2026-12-23
- [x] Tests: sale without a shift refused; count difference posts; two cashiers on one till (`TillShiftTest`) — done 2026-12-23

## 17.6 Price-file updates (C5)
- [x] Load a supplier's new file through the existing price-list import; diff screen: new, up, down, gone, with % change — done 2026-12-23
- [x] *Update selling prices* by price rule; list of parts now below margin — done 2026-12-23
- [x] Price history per part — done 2026-12-23
- [x] Tests: diff maths; selling prices follow rules; history written — done 2026-12-23
- [x] Found on the way: loading a price file never worked (the last step looked in another folder) and accepted a path to any file; both fixed — done 2026-12-23
- [ ] Link a row that was not found to a part by hand, and remember it for the next file

## 17.7 WhatsApp documents (A3)
- [x] *Send* on quote, invoice, statement, order to supplier, estimate: WhatsApp link with a short text and a signed link to the PDF; email as today — done 2026-12-23
- [x] Each send logged to Calls and notes or the supplier's notes — done 2026-12-23
- [x] Tests: text merges; signed link verifies; nothing sent by the server without a gateway — done 2026-12-23
- [ ] Send from the lists: statements by WhatsApp one after the other on *Who owes us*

## 17.8 Exception alerts (F6)
- [x] Notification events: sale below margin, refund above a value, stock correction above a value, price changed, till short, credit limit raised, after-hours login — done 2026-12-23
- [x] Thresholds in settings; routed through `NotificationRouterService`; **Alerts** list with links to the document — done 2026-12-23
- [x] Tests: each event fires once with the right link — done 2026-12-23

## 17.9 Phone stock count and receiving (C3)
- [x] Camera barcode scanning in the browser on the count and receive screens (works on the shop phone) — done 2026-12-23
- [x] Phone layouts: one part at a time, big quantity buttons, shelf by shelf — done 2026-12-23
- [x] Two people counting the same stock take at once without overwriting each other — done 2026-12-23
- [x] Tests: concurrent counts; scan of unknown code; receive by scan — done 2026-12-23
- [ ] Try it on the phones of a real shop: iPhone, a cheap Android, bad light, worn labels

## 17.10 Trade portal (B1)
- [x] Separate login area for account customers' staff (not system users); per-customer prices and credit shown — done 2026-12-23
- [x] Search by car and part number; stock shown as *in stock / low / order*; basket → customer order (status *to confirm*) — done 2026-12-23
- [x] Their documents: quotes, orders, invoices, statement, pay reminder — done 2026-12-23
- [x] Shop side: **Orders from the portal** list with *Accept* — done 2026-12-23
- [x] Rate limits, lockout, audit; each portal lives on its business's own address; `TenancyIsolationTest` extended to portal users — done 2026-12-23
- [x] Tests: a portal user sees only their own company's data; prices are theirs; order arrives; no access to any staff route — done 2026-12-23
- [ ] Tell the customer by email or WhatsApp when the counter has answered (now they see it on the portal)
- [ ] "Forgot my password" by email, for shops whose email works (now the shop gives a new link)

---

## Backlog (pick by demand — see the catalogue for sizes)
- [ ] B7 Fleet accounts
- [ ] C2 Smart ordering
- [ ] F1 Owner's phone app
- [ ] E1 Online approval link
- [ ] C12 Electronic ordering to a partner wholesaler
- [ ] C9 Batteries and tyres pack
- [ ] D3 VAT201 worksheet
- [ ] A2 Quote follow-up
- [ ] A8 Returns control
- [ ] D9 Staff loans and advances
- [ ] The remaining items in [the catalogue](../product/07-add-ons-catalogue.md)
