# 5. Service kits and trade basics (Phase 15)

> Part of the [product plan](README.md). Status: built 2026-12-22; how it works now: specs 2.10–2.12, 1.9 and 1.10. Tasks: [tasks/18-service-kits.md](../tasks/18-service-kits.md).
> Touches Sell, Stock and Workshop. All stock movements still go through `StockLedgerService`.

## Purpose

Shops and workshops sell the same groups of parts again and again: a minor service, a major service, a brake job, a clutch job. Today each part is found and added one at a time. A kit adds the whole group in one click, at the right price, and takes each part out of stock correctly.

This phase also adds four small things every spares counter needs and we do not have: **oil by the litre**, **exchange deposits**, **special orders** and **lost sales**.

## 5.1 Kits — the idea

A kit is a **named list** — not a boxed item on a shelf. Example:

> **Hilux 2.8 GD-6 — minor service**
> 1 × oil filter · 1 × air filter · 7 L engine oil 5W-30 · 1 × sump plug washer · 1.5 h labour (workshop only)
> Service again after 10 000 km or 12 months

Selling it puts each part on the invoice and takes each out of stock. Nothing is packed beforehand, so stock counts stay simple and no stock is "trapped" inside kits.

**Three ways shops sell them — all supported:**

| Way | How it works here |
|-----|-------------------|
| Parts picked for the customer, sold as a set | A kit with pricing *add up the parts* or *one kit price* |
| The customer chooses quality | **Good / Better / Best**: one kit, three price levels. Each line names a part per level (economy filter, standard, original). The till shows three prices side by side |
| Boxes packed in advance and sold off the shelf | *Packed kit*: a normal part with its own stock, made by a **Pack kits** step that moves the parts into the kit (§5.5). Optional; off by default |

## 5.2 Kit set-up (Stock › More › Service kits)

Fields: name, code (sequence KIT), kind (`service|repair|bundle`), which cars it fits, pricing, service interval (km and months, optional), active, branch (blank = all).

Lines, each one of:
- **Part** — a specific part and quantity. Optional per-level parts for Good/Better/Best. *May swap* allows the seller to change it at the till.
- **Choose at sale** — a part type with a rule, for example "engine oil, 5W-30, 7 litres". The seller picks from what is in stock.
- **Labour** — a labour code and hours. Used on job cards and workshop quotes; left out at the counter.
- **Note** — a printed line such as "Check brake fluid".

**Which cars** — same pattern as part fitments (make, model, variant, engine, year range). A kit with no cars is general (for example "Wiper pair + washer fluid").

**Build it for me** — choose a car and a kit kind; the system proposes lines from the fitment data (the oil filter, air filter, plugs and pads that fit that car) and the user confirms. This makes setting up fifty kits a morning's work instead of a week's.

**Pricing modes**
1. *Add up the parts* — each line at its normal price for that customer.
2. *Parts less a percentage* — for example 5 % off for buying the set.
3. *One kit price* — a fixed price including VAT. The price is shared across the lines in proportion to their normal prices; the last line takes the rounding cents so the invoice adds up exactly. Each line keeps its own VAT and cost, so profit per part stays correct.

A kit price below the total cost of its parts is blocked, as single parts are.

## 5.3 Using a kit

- **Find parts for a car** shows a *Kits for this car* strip above the parts.
- **Till, quotes, customer orders** — search finds kits (a *Kit* tag); adding one opens a small panel: choose the level (Good/Better/Best), answer any *choose at sale* lines, see "we can make 4" and which part limits it. *Add to sale* puts all lines in the cart under a kit heading. Lines can still be removed or swapped where allowed.
- **Job card** — *Add a kit* adds the parts (taken from stock at once, as parts are today) and the labour lines together.
- **Booking** (Phase 16) — a booked service names its kit, and the parts are kept aside for that day.
- **Printed documents** — kit name as a heading, parts indented under it, one kit total; or parts only, per `sales.kit_print_style`.
- **Returns** — each part is returned on its own at the price it was sold for.

`KitService::explode(Kit $kit, ?CustomerVehicle $car, array $choices, Customer $customer, int $branchId): array` returns priced lines and is the only way a kit becomes document lines. `availability(Kit, branch)` returns how many can be made and the limiting part.

Data: `kits`, `kit_lines`, `kit_line_options` (level → part), `kit_fitments`. Document lines gain `kit_id` and `kit_ref` (groups lines of one kit instance) on `sales_document_lines` and `job_card_parts`.

Reports: kits sold, profit per kit, most-swapped lines (shows where the kit is wrong).

**Next service** — when a kit with an interval is invoiced against a car, the car's *next service due* date and kilometres are set. Phase 16 turns that into reminders.

## 5.4 Oil by the litre (selling from bulk)

Shops buy a 208-litre drum and sell by the litre, or buy a box of 12 and sell singles.

- A part gets **buying units**: "1 drum = 208 litres", "1 box = 12". Stock is always kept in the selling unit (litres, each).
- Orders and receiving are done in the buying unit; `StockLedgerService` receives the converted quantity at the converted cost (drum cost ÷ 208).
- The till sells decimals for parts marked *sold by measure* (0.5 L), which the quantity type already allows.
- *What to order* suggests whole buying units.

Data: `part_units` rows per part (`unit_id`, `factor`, `is_buying_default`, `barcode?`).

## 5.5 Packed kits (optional)

For shops that box kits in advance: a kit can be linked to a normal part ("the box"). **Pack kits** (Stock) takes N sets of parts out (`ASSEMBLY_OUT`) and puts N boxes in (`ASSEMBLY_IN`) at the summed cost, in one transaction. **Unpack** reverses it. The box then sells like any part. Switch: `stock.packed_kits`.

## 5.6 Exchange deposits (cores and scrap batteries)

Batteries, starters, alternators and calipers are sold with a deposit that is given back when the customer brings the old unit.

- A part can carry a **deposit amount**. Selling it adds a deposit line (liability, not income: new account **2310 Exchange Deposits Held**).
- *Old unit brought now* at the till removes the deposit on the spot.
- *Old unit brought later*: **Give deposit back** against the invoice refunds or credits it, and records the old unit received.
- Old units held are listed; sending them to the supplier or scrap dealer clears them (and records any scrap income).
- Unclaimed deposits older than `sales.deposit_expiry_days` can be released to income by a manager.

Switch: `sales.cores`.

## 5.7 Special orders

A customer wants a part we do not stock.

1. From the till or a quote: **Order it for the customer** — creates a customer order (parts cannot be kept aside yet), takes a deposit (`sales.special_order_deposit_pct`), and adds the part to *What to order* tagged with the customer.
2. The buyer places the supplier order as usual; the line carries the customer order reference.
3. On **Receive goods**, the part is kept aside for that customer automatically and the customer is on a *Tell the customer* list with a ready WhatsApp message.
4. Not collected after `sales.special_order_hold_days`: flagged; a manager decides to release it to stock and how to treat the deposit.

This keeps the rule that goods are received only against an order.

## 5.8 Lost sales

Every time a customer asks for something we cannot supply, the sale is lost and nobody records it. Over a year this is the best buying information a shop can have.

- At the till and on Find parts for a car, when the search finds nothing or the part has no stock: **We could not help** — one click, optional reason (*not stocked*, *out of stock*, *too expensive*, *wrong part*), quantity, and the car if known.
- Searches that return nothing are logged automatically with the words typed.
- **What customers asked for** (Stock, and inside What to order): parts and words ranked by times asked and value lost; *Start stocking this* sets a reorder point; out-of-stock losses raise the suggested quantity.

Data: `lost_sales` (`branch_id`, `part_id?`, `search_text?`, `reason`, `qty`, `price_at_time?`, `vehicle?`, `user_id`).

## 5.9 Rules shared by this phase

1. Kit, deposit and special-order prices come from `PricingService`; no price logic in screens.
2. Every new quantity is `decimal(10,2)`; conversions use `decimal(15,6)` factors.
3. Each feature is behind its switch (Phase 10) and off does not break documents that already used it.
4. Page guides for every new screen; glossary gains *kit*, *exchange deposit*, *special order*, *lost sale*.

## 5.10 Tests

`KitPricingTest` (three modes, rounding to the cent, below-cost block, Good/Better/Best) · `KitSaleFlowTest` (till and job card; each part leaves stock; return one part) · `KitAvailabilityTest` · `BulkUnitTest` (receive a drum, sell 0.5 L, average cost per litre) · `PackedKitTest` (stock value unchanged by packing) · `ExchangeDepositTest` (liability, give back, expiry) · `SpecialOrderFlowTest` (deposit → supplier order → receive keeps aside → collect) · `LostSalesTest`.
