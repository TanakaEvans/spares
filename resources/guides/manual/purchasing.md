# Buying and receiving stock

**Need → Order → Receive → Supplier invoice → Pay.** Each page tells you the next step.

## How the buy flows between modules

```
Stock / Workshop / Customer order
        ↓ (short of stock)
   Request → Approve  →  Order to supplier
                              ↓
                        Receive goods  → stock goes up (Stock)
                              ↓
                   Supplier invoice (3-way match)
                              ↓
                      Pay supplier (Money)
```

## What to order (reorder report)

[**Buy → What to order**](route:inventory.reorder.index) lists every part below its lowest quantity, with customer orders and workshop jobs waiting on it, grouped by preferred supplier. Tick parts, press **Make orders** — one draft PO per supplier appears, ready to send.

## Purchase requisitions (ask before ordering)

For bigger businesses where the buyer is not the same person seeing the need: [**Buy → Requisitions**](route:purchasing.requisitions.index). A manager raises a requisition; whoever's authorised approves; the buyer turns it into an order. The *What's open* status comes live from the orders made — no one has to tick it off.

## 1. Order from a supplier

[**Buy → Orders to suppliers**](route:purchasing.orders.index) → **New order**. Pick the supplier, add parts, press **Place order** (no second confirm), print for the supplier. The expected date fills in from the supplier's lead time; overdue orders flag themselves on the list.

## 2. Receive the goods

Open the order and press **Receive goods**. The bin on each line fills with the part's primary shelf.

- Count what arrived. Put broken items under **Rejected** — they never enter stock.
- Over-receipt beyond the agreed tolerance asks a supervisor to log in on the spot.
- If the invoice came with the goods, tick **Invoice is with the delivery** and type its number — that posts the supplier invoice in the same step.

**Goods can only be received against a purchase order** (the only exception is opening stock through [data-upload](guide:data-upload)).

## 3. Enter the supplier's invoice

If you didn't enter it with the goods, open the delivery and press **Enter supplier invoice**. The system matches goods × price × our order; a mismatch beyond tolerance is marked *Does not match* and someone must approve before it can be paid.

## 4. Pay the supplier

Press **Pay supplier** on the invoice, or go to [Whom we owe](route:finance.owed-by-us.index). To settle many at once use [**Pay many suppliers**](route:finance.payment-run.index) — tick who to pay, the system groups by bank account and produces an EFT file.

## Send goods back

[**Buy → Send goods back**](route:purchasing.returns.index). Enter the supplier's credit note when it comes — stock drops, their account shrinks.

## Price lists from suppliers

Open any supplier and press **Load price list from Excel**. The wizard maps your columns and matches parts by number/OEM/cross-reference. Only one price list per supplier is active at a time.

## Supplier catalogue upload

A new wholesaler? Use [data-upload guide](guide:data-upload) → *Supplier Catalogue*. The wizard brings their whole parts list in under one supplier, matching category labels to our tree.

## What's in the Buy menu

- **Deciding what to buy** — [Purchase overview](route:purchasing.overview) · [Requisitions](route:purchasing.requisitions.index) · [What to order](route:inventory.reorder.index) · [Compare prices](route:purchasing.price-comparison.index).
- **Ordering** — [Purchase orders](route:purchasing.orders.index) · [Order for all branches](route:purchasing.group-orders.index) · [Import shipments](route:purchasing.imports.index).
- **Goods coming in** — [Goods received (GRN)](route:purchasing.grns.index) · [Purchase returns](route:purchasing.returns.index) · [Supplier credits](route:purchasing.supplier-credits.index) · [Purchase history](route:purchasing.history.index).
- **Suppliers** — [Suppliers](route:suppliers.index) · [Contacts](route:suppliers.contacts.index) · [Performance](route:suppliers.performance.index).
- **Set-up** (folded) — [Who supplies what](route:suppliers.approved.index) · [Supplier prices](route:suppliers.pricelists.index) · [What customers asked for](route:inventory.asked-for.index) · [Purchasing settings](route:admin.settings.purchasing).

## What comes after a purchase

- Goods received → the quantity shows at once in [Stock on hand](route:inventory.stock.index) ([inventory guide](guide:inventory)); the till can sell it.
- Supplier invoice posted → you owe the money, visible in [Whom we owe](route:finance.owed-by-us.index) ([finance guide](guide:finance)).
- Payment posted → bank balance drops; see it on [Money today](route:finance.today).
