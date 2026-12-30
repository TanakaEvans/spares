# Tasks — Phase 15: Service kits and trade basics

> Legend: `[ ]` todo · `[~]` in progress · `[x]` done — a task is only `[x]` when code is written, automated tests pass, AND the feature was functionally exercised per [testing-strategy.md](../testing-strategy.md).
>
> **Status: built 2026-12-22.** Open lines below say what is left. Spec: [product/05-service-kits.md](../product/05-service-kits.md). Each block is behind its own feature switch (Phase 10) and can ship alone.

---

## 15.1 Kits — set-up (`sales.kits`)
### Backend
- [x] Migrations: `kits`, `kit_lines`, `kit_line_options`, `kit_fitments`; sequence `KIT`; models with `Auditable` — done 2026-12-22
- [x] `KitService::explode()` — priced lines for a customer, car, level and choices, via `PricingService` — done 2026-12-22
- [x] Pricing modes: add up · less a percentage · one kit price (shared in proportion, last line takes the cents) — done 2026-12-22
- [x] Below-cost block on the kit total — done 2026-12-22
- [x] `KitService::availability()` — how many can be made and the limiting part, per branch — done 2026-12-22
- [x] `KitService::suggestFor(vehicle, kind)` — *Build it for me* from fitment data — done 2026-12-22
- [x] `KitController` (list with `ListQuery`, create, edit, show, copy, deactivate); Form Requests; Policy — done 2026-12-22
### Frontend
- [x] **Service kits** list (Stock › More) and kit form: lines editor (part / choose at sale / labour / note), Good-Better-Best columns, cars it fits, pricing, service interval — done 2026-12-22
- [x] *Build it for me* dialog — done 2026-12-22
### Tests
- [x] `KitPricingTest`: three modes; rounding adds up to the cent incl. VAT; level prices; below-cost block — done 2026-12-22
- [x] `KitAvailabilityTest` — done 2026-12-22

## 15.2 Kits — selling
- [x] Migration: `kit_id`, `kit_ref` on `sales_document_lines` and `job_card_parts` — done 2026-12-22
- [x] Till, quote and customer-order search return kits with a *Kit* tag (`PosTerminalService`) — done 2026-12-22
- [x] Kit panel: level, choices, "we can make N", *Add to sale*; lines grouped under a kit heading in the cart — done 2026-12-22
- [x] Find parts for a car: *Kits for this car* strip — done 2026-12-22
- [x] Job card: *Add a kit* adds parts (taken from stock) and labour lines — done 2026-12-22
- [x] Print templates: kit heading with indented parts or parts only (`sales.kit_print_style`) — done 2026-12-22
- [x] Returns: each part separately at its sold price — done 2026-12-22
- [x] Invoicing a kit with an interval sets the car's next service due — done 2026-12-22
- [x] Reports: kits sold, profit per kit, most-swapped lines — done 2026-12-22
- [x] Tests: `KitSaleFlowTest` — till and job card; every part leaves stock; ledger and GL balanced; return one part; next service set — done 2026-12-22

## 15.3 Oil by the litre (`stock.bulk_units`)
- [x] Migration `part_units` (unit, factor, buying default, barcode); `sold_by_measure` on parts — done 2026-12-22
- [x] Supplier orders and receiving in buying units; `GrnPostingService` converts quantity and cost before `StockLedgerService` — done 2026-12-22
- [x] Till accepts decimals for measured parts; What to order suggests whole buying units — done 2026-12-22
- [x] Part form: *How we buy it* section under More details — done 2026-12-22
- [x] Tests: `BulkUnitTest` — receive one drum, stock 208 L at cost ÷ 208, sell 0.5 L, average cost correct — done 2026-12-22

## 15.4 Packed kits (`stock.packed_kits`, optional)
- [x] `KitAssemblyService` — pack and unpack through `StockLedgerService` (`ASSEMBLY_OUT`/`ASSEMBLY_IN`) in one transaction; value unchanged — done 2026-12-22
- [x] **Pack kits** screen (Stock › More) — done 2026-12-22
- [x] Tests: `PackedKitTest` — stock value before = after; unpack restores; short part refuses — done 2026-12-22

## 15.5 Exchange deposits (`sales.cores`)
- [x] Account 2310 Exchange Deposits Held; `deposit_amount` on parts; `exchange_deposits` table (invoice line, amount, status `held|returned|released`, old unit received) — done 2026-12-22
- [x] `SalesPostingService`: deposit line posts to 2310, not income; *Old unit brought now* removes it — done 2026-12-22
- [x] **Give deposit back** from the invoice (cash or account); old units held list; send to supplier or scrap — done 2026-12-22
- [x] Release unclaimed deposits after `sales.deposit_expiry_days` (manager) — done 2026-12-22
- [x] Tests: `ExchangeDepositTest` — done 2026-12-22

## 15.6 Special orders (`sales.special_orders`)
- [x] *Order it for the customer* from till and quote: customer order + deposit (`sales.special_order_deposit_pct`) + tagged line in What to order — done 2026-12-22
- [x] Supplier order line carries the customer order reference; receiving keeps the part aside for that customer — done 2026-12-22
- [x] **Tell the customer** list with WhatsApp message; uncollected flag after `sales.special_order_hold_days` — done 2026-12-22
- [x] Tests: `SpecialOrderFlowTest` — deposit → supplier order → receive keeps aside → collect and pay the balance — done 2026-12-22

## 15.7 Lost sales (`sales.lost_sales`)
- [x] Migration `lost_sales`; *We could not help* at the till and on Find parts for a car; searches with no result logged — done 2026-12-22
- [x] **What customers asked for** (Stock) and a panel in What to order; *Start stocking this* — done 2026-12-22
- [x] Tests: `LostSalesTest` — done 2026-12-22

## 15.8 Menus, guides, docs
- [x] Menu, `config/navigation.php`, `config/search_pages.php`, SystemRoute seeds, role grants for every new screen — done 2026-12-22
- [x] Page guides; `manual/sales.md` and `manual/inventory.md` sections — done 2026-12-22
- [x] New specs: `docs/modules/02-sales-pos/2.10-kits.md`, `2.11-exchange-deposits.md`, `2.12-special-orders.md`; `01-inventory-management/1.9-buying-units.md`, `1.10-lost-sales.md` — done 2026-12-22
- [x] Glossary: *kit*, *exchange deposit*, *special order*, *lost sale*, *buying unit* — done 2026-12-22
- [x] AGENTS.md current-state entry — done 2026-12-22

## 15.9 Functional pass
- [x] Build a Hilux minor-service kit with *Build it for me*, saved with three levels; a kit sold at the till at one price — done 2026-12-22. Selling each level is covered by `KitPricingTest`
- [x] Add the kit to a job card; parts leave stock, labour added — done 2026-12-22
- [~] Receive a drum, sell half a litre — *half a litre sold and the buying unit set by hand; receiving the drum is covered by `BulkUnitTest`*
- [x] Sell a battery with a deposit; give the deposit back next day — done 2026-12-22
- [x] Special order from deposit to collection — done 2026-12-22
- [x] Log lost sales; see them in What to order — done 2026-12-22
- [x] System check green; full suite green — done 2026-12-22

## 15.10 Found while building
- [x] A part never bought before was ordered at R0,00 and would have come into stock for nothing: *What to order* now asks for the cost — done 2026-12-22
- [x] *We could not help* on Find parts for a car — done 2026-12-22
- [ ] Sell kits, and take exchange deposits, while the internet is down
- [ ] Pick the parts of a kit ahead of a booked service (Phase 16)
- [ ] Accountant to confirm: VAT on deposits we keep and on money for old units
