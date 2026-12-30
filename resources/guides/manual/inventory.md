# Stock & Parts

Find any part, see where it lives and how much you have, and keep the numbers honest with corrections, transfers and counts.

## How stock moves between modules

```
Buy → Receive goods     ──► stock UP
Sell → Counter sale     ──► stock DOWN   (books posted at AVCO cost)
Workshop → Issue to job ──► stock DOWN
Stock → Correct / count ──► stock adjusted (approval if over threshold)
Stock → Move branches   ──► out of one branch, into another
```

Every move is written to the ledger — *Recent movements* on a part shows the whole story back.

## Find a part

[**Stock → Parts**](route:inventory.parts.index). Search by part number, OEM, barcode, description, cross-reference, brand, make, model, engine code, chassis — even misspellings and short car names work. You can also type a VIN, number plate, engine number, frame or serial number and the search opens the car it belongs to and the parts that fit it.

## The part's page

Everything about a part, all linked:

- **Stock per branch** and the **shelf** it is on.
- **Suppliers** who stock it (preferred first) and their cost.
- **Fits these cars.**
- **Matching numbers** and **replaced numbers** (supersessions).
- **Recent movements** — every sale, delivery, correction or job that changed the quantity.
- **Print labels** — one barcode label per unit on hand.

## Check stock levels

[**Stock → Stock on hand**](route:inventory.stock.index): on-hand, reserved, available and value for every part, filterable by branch. Click a shelf code to see what else is on it.

## Print labels

[**Stock → Print labels**](route:inventory.labels.index). Fill a batch from a part, a GRN (one per unit received), *Add everything in stock* (optionally one category — the go-live labelling run), or scan/search (`5*CODE`).

- **A4 sheet** — click the starting cell to reuse part-used sheets.
- **Label printer** — one label per page (default 50×30 mm).
- **80 mm receipt roll** — for the till printer.

Labels print a Code 128 or EAN-13 barcode that the till recognises as the part. If the code is too long for the label size, the batch warns you.

## Correct a quantity

1. [**Stock → Correct a quantity → New**](route:inventory.adjustments.index).
2. Pick the parts, how many to add or take off, and a **reason**.
3. Save. A write-off above a threshold needs a supervisor's approval.

## Buy a drum, sell a litre

Open the part, press **Edit** → **More details**. Choose how you buy it and how many are in one. Orders and receiving are in drums; stock and sales are in litres.

## Move stock between branches

1. [**Stock → Move between branches → New**](route:inventory.transfers.index).
2. Choose **from** and **to** branch and the parts.
3. Press **Send now**. The other branch presses **Receive** when the goods arrive. Stock *in transit* shows on both sides so the System check stays green.

## Do a stock count

1. [**Stock → Count stock → New**](route:inventory.stock-takes.index) — snapshots current levels.
2. Count the shelf and key in the **counted** quantity for each part.
3. Review the differences, then **save the count**. Stock is corrected to match with one adjustment journal.

## What to order

[**Stock → What to order**](route:inventory.reorder.index) — see [purchasing guide](guide:purchasing).

## Shelves and reference data

- [**Shelves**](route:inventory.bins.index) — your shelf locations.
- [**Part types**](route:inventory.categories.index) and [**Brands**](route:inventory.brands.index).
- [**Serial numbers**](route:inventory.serials.index) — for parts you track one by one.

## What's in the Stock menu

- **Stock today** — [Stock dashboard](route:inventory.overview) · [Stock on hand](route:inventory.stock.index) · [What to order](route:inventory.reorder.index) · [Stock health](route:inventory.health.index).
- **Parts catalogue** — [Parts](route:inventory.parts.index) · [Find parts for a vehicle](route:vehicle-ref.fitment) · [Matching parts](route:vehicle-ref.cross-ref) · [Replaced part numbers](route:vehicle-ref.supersessions.index) · [Brands](route:inventory.brands.index) · [Part types & categories](route:inventory.categories.index).
- **Stock work** — [Stock movements](route:inventory.movements.index) · [Count stock](route:inventory.stock-takes.index) · [Count with a phone](route:inventory.phone.index) · [Corrections](route:inventory.adjustments.index) · [Transfers](route:inventory.transfers.index) · [Top up branches](route:inventory.top-up.index).
- **For the workshop** — [Workshop parts requests](route:workshop.parts.index) · [Parts issued & returned](route:workshop.parts.issued).
- **Tools** — [Print labels](route:inventory.labels.index) · [Shelf locations](route:inventory.bins.index) · [Serial numbers](route:inventory.serials.index) · [Stock kits](route:sales.kits.index) · [Pack kits](route:inventory.kit-packing.index) · [Import from Excel](route:imports.index).
- **Vehicle data & settings** (folded) — [Makes](route:vehicle-ref.makes.index) · [Models](route:vehicle-ref.models.index) · [Engine codes](route:vehicle-ref.engines.index) · [Fitting warnings](route:vehicle-ref.bulletins.index) · [Stock settings](route:admin.settings.stock).

## What comes after a stock change

- A correction or stock count → posts a write-off/write-on to the books — see it in [Business today](route:finance.today) ([finance guide](guide:finance)).
- Stock value on the dashboard reconciles to the Inventory account live; if the two drift, [System check](route:admin.health) says so.
