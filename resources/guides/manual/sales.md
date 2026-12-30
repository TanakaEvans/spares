# Selling

Everything for serving a customer — from a quick cash sale to an account invoice, a quote, a lay-by or a return.

## What happens when you make a sale

```
Till → Charge → Pay → Complete sale
          ↓
   stock drops  (Stock)
          ↓
   books posted (Money)  ·  shows on Business today (Reports)
          ↓
   receipt prints with QR verification stamp
```

## Counter sale — cash sale

Open the till at [**Sell → Counter sale**](route:sales.pos).

1. **Scan or search** in the big search box (barcode, part number, OEM, cross-reference, or part of the name — the search also understands misspellings and short car names). Press **Enter** to add the top match. Type `3*CODE` to add three of a code at once.
2. Adjust the **quantity** or add a **discount %** on any line. A big discount asks a supervisor to log in on the spot.
3. Click **Charge**.
4. In **Take payment**, choose **Cash**, **Card** or **EFT**. For cash, type what the customer handed over — change is worked out.
5. **Complete sale.** Stock comes down and the slip prints.

> **No price on the part?** Two cases. If the system knows the **cost**, it prices it automatically at *cost × (1 + markup)* — you see an *Auto* tag; the markup is set in [Business rules](route:admin.settings.index). If the cost is unknown, the line shows **No list price** and a *Selling price* box — the cashier types it (the system blocks going below cost).

### Shortcuts on the till
`F2` change customer · `F3` clear cart · `F4` split tender · `F5` cash · `F6` card · `F7` account · `F8` suspend sale · `F9` recall sale · `F10` full screen · `Esc` close dialog.

## Sell on account (credit sale)

1. Click **Change** and pick the account customer. Account balance and available credit show at once.
2. Add items, click **Charge**.
3. Click **Full amount on account**. (Blocked if they are over their credit limit or on hold.)
4. **Complete sale.** The customer owes the amount — you will see it under [Who owes us](route:finance.owed-to-us.index).

## Take a part-payment (deposit now, rest on account)

1. With an account customer selected, click **Charge**.
2. Type the cash/card amount they are paying now.
3. Click **Put balance on account.**
4. **Complete sale.**

## Quotes → Orders → Invoices

1. [**Sell → Quotes → New quote**](route:sales.quotes.index). Pick the customer, add parts, save and print.
2. Customer says yes and pays now: open the quote, press **Take payment** — the quote converts to an invoice.
3. They will pay later and want the parts kept aside: press **Keep the parts aside**. This makes a [customer order](route:sales.orders.index) that reserves stock. When they come, open it and **Take payment**.

## Returns and refunds

1. Open the invoice, press **Return or refund**.
2. Choose what came back and how many. Tick **restock** if it can be sold again.
3. Refund by cash, card or credit to the account.

A credit note reverses the sale: stock goes back, the customer's debt or the till shrinks, and the books undo themselves — no manual entries.

## Selling without internet

When the line drops, the till keeps selling. Go to [**Sell without internet**](route:sales.offline) once a day to warm it up; from there, everything a cashier does is stored locally and syncs up the moment the connection is back. Prices are the same as online. (Available on hosted sites.)

## Service kits

1. At the counter, type the kit name and choose it.
2. Pick the oil, swap a part, or leave one out — the price follows.
3. **Add to sale** and take payment.

Set kits up under [Service kits](route:sales.kits.index).

## Exchange deposits (old batteries, starters)

Some parts hold a deposit until the old one comes in. If the old is there at the till, tick **Old unit is here**. If it comes later, open the invoice or [Exchange deposits](route:sales.exchange-deposits.index) and press **Old unit is here** — the deposit goes back.

## Order a part in for a customer

1. Find the part. If out of stock, press **Order it for the customer**.
2. Take a deposit. The part goes to [What to order](route:inventory.reorder.index) with the customer's name.
3. When it arrives, call them from [Ordered for customers](route:sales.special-orders.index) and press **Collect and pay**.

## Lay-bys and deliveries

- [**Lay-bys**](route:sales.laybys.index) — the customer pays in parts, goods are held aside, invoice is made at hand-over.
- [**Deliveries**](route:sales.delivery-notes.index) — goods that leave with a driver.

## End of day

See [End-of-day cash-up](route:reports.cashup) in [finance guide](guide:finance).

## What's in the Sell menu

- **Selling** — [Point of Sale](route:sales.pos) · [Find parts for a vehicle](route:vehicle-ref.fitment).
- **Before the sale** — [Quotations](route:sales.quotes.index) · [Customer orders](route:sales.orders.index) · [Online orders](route:sales.online-orders.index) · [Ordered for customers](route:sales.special-orders.index).
- **After the sale** — [Past sales](route:sales.invoices.index) · [Deliveries](route:sales.delivery-notes.index) · [Lay-bys](route:sales.laybys.index) · [Returns & refunds](route:sales.credit-notes.index).
- **Till & payments** — [Cashier shifts](route:finance.shifts.index) · [Money received](route:finance.receipts.index) · [End-of-day cash-up](route:reports.cashup) · [Exchange deposits](route:sales.exchange-deposits.index).
- **Customers** — [Customers](route:customers.index) · [Customer history](route:customers.comms.index) · [Groups](route:customers.groups.index) · [Loyalty](route:customers.loyalty.index).
- **Prices & set-up** (folded) — [Price lists](route:sales.price-lists.index) · [Price rules](route:sales.price-rules.index) · [Discounts & specials](route:sales.promotions.index) · [Selling without internet](route:sales.offline.index) · [Sales settings](route:admin.settings.sales).

## What comes after a sale

- Stock dropped — see [Stock on hand](route:inventory.stock.index) ([inventory guide](guide:inventory)).
- Credit sale? The customer now owes you — manage it in [Who owes us](route:finance.owed-to-us.index) ([finance guide](guide:finance)).
- Takings, VAT, profit — all live on the dashboard in [reports guide](guide:reports).
