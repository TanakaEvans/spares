# 13. Selling without internet: design and risk review

> Written before the code (tasks [17 §14.1](../tasks/17-launch-readiness.md)). Extends [10 §10.10](10-saas-architecture.md).

## 13.1 What the shop sees

1. A manager opens **Sell › More › Selling without internet** on the PC at the counter, names the till and chooses a 4-digit PIN. Other cashiers choose theirs the first time they sell on that PC.
2. When the line drops, a band says *No internet. You can keep selling* with one button. If a page cannot open at all, the offline till opens by itself, also after the PC was restarted.
3. The offline till finds parts, sells for cash or card, prints the slip, holds a sale and shows what this PC sold.
4. When the line is back, sales go in by themselves. Anything unusual is on the **Check these sales** list.

## 13.2 How it is built

| Part | Choice | Why |
|---|---|---|
| Offline till | A separate small page (`/sell-offline`), kept by a service worker | The normal till stays as it is; nothing in the big application has to work without a server |
| Copy on the PC | IndexedDB: part number, description, barcodes, price, stock, shelf | Works after a restart. No cost, no customers, no balances |
| Which PC | A `tills` row with a secret only that PC has | A manager decides which PCs may do this, and can stop one |
| Number | `INV-T2-000001`, own series per till; a new registration always gets a new code | Two tills can never give the same number |
| Sale key | Made when the sale starts, also in the normal till, unique in the database | A reply lost when the line drops cannot become two invoices |
| Sending | `offline_sales` first, then `SalesPostingService` | What a customer paid is never refused and lost: a sale that cannot be saved waits on the list with its reason |
| Dates | The day on the slip. In a closed month the invoice keeps its date and the journal goes into today | The books of a closed month do not change |

## 13.3 Rules

- Cash and card machine only. No account sales, EFT, returns or new customers.
- Prices are those on the PC. A part without a price cannot be sold offline.
- Discount up to the shop's limit without approval, and never under the owner's lowest price. The PC gets only the highest discount per part, not the cost.
- Stock is what it was at the last refresh, less what this PC sold since. A sale above it is allowed with a warning, because the part is in the cashier's hand.
- The copy is refreshed every hour with internet and stops working after `offline.days_allowed` days (default 7).
- Needs a PIN after a restart. Five wrong tries lock that person until the internet is back.
- A month cannot be closed while a till may still hold sales from it.

## 13.4 What can go wrong

| Risk | What we do | What is left |
|---|---|---|
| Line drops while a sale is saved | Same key online and offline: one invoice. If the slip shows another number, it is on the list | Someone must read the list |
| Two tills sell the last part | Both accepted, stock goes below zero, on the list | A count is needed; this is true on paper too |
| The PC breaks or its browser is cleared before sending | Band shows how many wait; browser asked to keep the storage; each slip is printed | Those sales must be typed in from the slips |
| Cashier changes the price or the clock | Server compares price, discount and time and lists each difference | Somebody with technical skill can edit the copy; the difference still shows |
| PIN guessed | Five tries, slow check; the PC holds only a price list | A stolen PC shows selling prices |
| PC stolen | Stop the till on the list; the copy ends after the set days | Up to 7 days of a price list |
| Old program in the browser | The kept page is renewed with the copy | A PC off for months sells with the old page until its copy ends |
| VAT rate changes during an outage | The rate on the slip is booked, difference on the list | None |
| A shop on plain `http` | Browsers allow this only on `https` or on the server PC itself | In-shop edition does not need it: its server is in the shop |

## 13.5 Tax wording

The slip says *Tax invoice* with the seller's name, address, VAT number, number, date, description, VAT and total. Above the amount for a full tax invoice (setting `offline.full_invoice_over`, R5,000) the buyer's name and address are needed: the till says so, and the A4 invoice is printed when the line is back. The verification stamp is only on reprints, because the secret never leaves the server.
**To confirm with the accountant:** separate number series per till.
