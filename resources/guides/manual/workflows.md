# End-to-End Workflows

The full story of a part — from the moment somebody asks for it, through buying, receiving, selling or using it on a job, to the money hitting the bank. Each stage writes to the books live, so nothing is ever posted by hand.

> Every workflow below is **one chain across several modules**. Click the module names in the diagrams to jump to the matching guide.

---

## 1. Requisition → Order → Stock → Sold (the main stock-to-sale chain)

A buyer wants to be asked before ordering. A staff member asks for a part, the buyer orders it, the goods arrive, and later the part is sold.

```
STOCK                    BUY                        STOCK                     SELL                MONEY
─────                    ───                        ─────                     ────                ─────
Running low?           Purchase Requisition      Goods Received              Counter sale        Receipts /
What to Order    ───►  (ask to buy)         ───► Receive the goods     ───► or Invoice   ─────► On account
       │               │                         │                          │                     │
       │               │ Approved? (Business Rules)                         │                     │
       │               ▼                         │                          │                     │
       │          Purchase Order                 ▼                          ▼                     ▼
       │          (sent to supplier)        stock UP           stock DOWN, COGS posted       Who owes us →
       │               │                         │                  (AVCO cost)             Money today
       │               ▼                         ▼                          │                     │
       │        Supplier Invoice            Books: DR Stock,                │                     │
       │        3-way match                      CR Goods Received                                │
       │               │                              not invoiced                                │
       │               ▼                                                                          │
       │         Pay suppliers ◄─────────────────── Whom we owe                                   │
       ▼                                                                                          │
   Stock on Hand reconciles live to the Inventory account on the ledger ◄───────────────── System check: green
```

### Step by step

1. **Spot the need.** Either **Stock → What to Order** flags a part below its lowest number, or a staff member raises a **Purchase Requisition** ([Buy → Requisitions](route:purchasing.requisitions.index)).
2. **Approve** — the rules in [Business Rules](route:my-business.rules) decide whether the requisition needs a manager's yes.
3. **Place the order.** Open the approved requisition and press **Make an order**, or go to [Buy → Purchase Orders → New](route:purchasing.orders.create). Pick the supplier, add the parts, press **Place order**, print and send.
4. **Receive the goods.** When the goods arrive, open the PO and press **Receive goods**. Count what came in; reject broken items (they never enter stock). Stock on the shelf goes up at once.
5. **Enter the supplier's invoice.** Either tick *Invoice is with the delivery* on the GRN, or open it later and press **Enter supplier invoice**. The system three-way-matches **PO × GRN × invoice**; a mismatch flags for approval.
6. **Pay the supplier.** [Money → Pay suppliers](route:finance.payments.index) one at a time, or [Pay many suppliers](route:finance.payment-run.index) for a run.
7. **Sell it.** The till ([Sell → Point of Sale](route:sales.pos)) finds the part by barcode, number or description. On *Charge*, stock drops and the sale posts.
8. **If on account**, the balance shows on [Who owes us](route:finance.owed-to-us.index) until the customer pays — recorded as [Money Received](route:finance.receipts.index).

> The whole chain is visible on the part's own page — *Recent movements* lists every link: the GRN, the supplier invoice, the till sale, the receipt.

---

## 2. Requisition → Stock → Workshop job → Invoice

The same stock chain, but the part is used on a car instead of sold at the counter.

```
STOCK                WORKSHOP                             SELL             MONEY
─────                ────────                             ────             ─────
Stock on Hand   ──► Parts & Materials   ──► Issue to job ──► stock DOWN, COGS posted
                    (on the job card)                           │
                        │                                       ▼
                    not in stock? ──► What to Order (Buy) ──► PO → GRN → stock arrives on the job
                        │
                        ▼
               Quality Control → Ready for Collection → Workshop Invoice ──► Receipts
                                                                               │
                                                                  (or on account → Who owes us)
```

### Step by step

1. **Open the job card** from [Workshop → Job Cards → New](route:workshop.jobs.create) (or press **Book in a car**).
2. **Make the estimate** — pick the labour, add the parts (estimates only, nothing leaves stock).
3. **Customer approves** — the quote converts to real work.
4. **Issue parts.** On the job card, press **Hand over to technician** for each part. Stock drops and COGS posts at the AVCO cost at once.
5. **Short of stock?** Press **Order it in** on the parts tab. It appears in [What to Order](route:inventory.reorder.index) tagged with the job; the buyer orders it (Workflow 1), and when the GRN posts, the part is reserved for the job automatically.
6. **Finish work** — mechanic clocks off, Quality Control passes, car is ready.
7. **Invoice and take payment** — [Ready for Collection](route:workshop.ready) → **Make invoice and take payment**. Parts have already costed; the invoice posts labour revenue + parts revenue only.

---

## 3. Quote → Order → Invoice → Receipt (the account customer chain)

```
SELL                  SELL                SELL              MONEY
────                  ────                ────              ─────
New quote ───► Convert to order ───► Invoice on account ──► Who owes us
  │           (reserves stock)             │                    │
  │ (customer says no)                     │                    ▼
  ▼                                        │             Money Received
Cancel; stock stays                        │             (allocate to invoice)
                                           ▼                    │
                                      Parts leave stock          ▼
                                      Books: DR Debtors,    Books: DR Bank
                                            CR Sales+VAT          CR Debtors
                                            DR COGS, CR Stock
```

### Step by step

1. [Sell → Quotations → New](route:sales.quotes.index) — pick the customer, add the parts, save and print/WhatsApp.
2. **Customer agrees** → press **Keep the parts aside**. A customer order is made that reserves the parts.
3. **Customer collects** → open the order, press **Take payment**. The invoice posts; stock drops; the sale is on the books.
4. **Account customer?** The debt sits on [Who owes us](route:finance.owed-to-us.index) with its ageing.
5. **Payment arrives** → [Money → Money Received → New](route:finance.receipts.index). Pick the customer, enter the amount, allocate oldest-first. Bank goes up, debt goes down.

---

## 4. Order a special part for a customer

```
SELL                 BUY                           SELL                  MONEY
────                 ───                           ────                  ─────
Part out of stock
  │
  ▼
"Order it for the customer" ─► Ordered for Customers ─► appears in What to Order (tagged customer)
     (take deposit)                  (list)                     │
                                                                ▼
                                                        PO → GRN → arrives
                                                                │
                                                                ▼
                                                      Call customer ─► Collect and pay ─► Invoice (deposit applied)
```

### Step by step

1. At the till, part is 0 on hand → **Order it for the customer**. Take a deposit (held under Customer order deposits on the books).
2. The buyer sees the need under [What to Order](route:inventory.reorder.index) tagged with the customer, and orders it (Workflow 1).
3. When the GRN posts, [Ordered for Customers](route:sales.special-orders.index) shows it ready. Call the customer.
4. They collect → open the special order → **Collect and pay** — the deposit applies to the invoice; they pay the balance.

---

## 5. Lay-by → Deposit → Deposits → Hand-over

```
SELL                     MONEY                          SELL
────                     ─────                          ────
New lay-by               Deposit 1 → Lay-by deposits account (not revenue yet)
  │                      Deposit 2 → Lay-by deposits
  │                      Final    ─► Invoice at the agreed total, deposits applied
  ▼
Goods kept aside                                      Customer collects, goods leave stock
```

Goods are held aside but never leave stock until the final hand-over. Deposits sit on the balance sheet (not sales) until the invoice is made.

---

## 6. Returns both ways

### Customer brings a part back

```
SELL                     STOCK                 MONEY
────                     ─────                 ─────
Open invoice            Tick "restock" ─► stock UP
Return or refund         Books reversed: DR Sales returns, CR Debtors (or till)
                         DR Stock, CR COGS
```

### We send a part back to a supplier

```
BUY                      STOCK                 MONEY
───                      ─────                 ─────
Send goods back         stock DOWN            Supplier credits
New return               Books: DR Supplier, CR Stock
                         ▼
                   Supplier credit note
                         ▼
                   Enter credit → appears against the supplier's balance
```

---

## 7. Stock count (what was on the shelf ≠ what the system thinks)

```
STOCK                        STOCK                 STOCK
─────                        ─────                 ─────
Count Stock → snapshot ─► key counted qty ─► review differences ─► save
                                                                     │
                                                                     ▼
                                                 One adjustment posts for all lines
                                                 Books: DR/CR Stock & write-off account
                                                 Stock on hand = ledger = System check 9/9 green
```

---

## 8. End-of-day cash-up

```
SELL/MONEY                       MONEY                     MONEY
──────────                       ─────                     ─────
Cashier Shifts (open)
    │  (sales all day)
    ▼
End-of-Day Cash-Up ─► Count ─► Bank the Takings ─► Bank deposit posted
                                                     Over/short goes to Till over/short
```

See [Finance Guide → Daily cash-up](guide:finance).

---

## 9. Month-end close

```
MONEY                    MONEY                     MONEY                    MONEY
─────                    ─────                     ─────                    ─────
Standing entries fire ─► Repeating bills ─► Depreciation (assets) ─► System check green
     │                                                                            │
     ▼                                                                            ▼
Close the Month ─► locks every journal of the month: no more edits ─► For the Accountant (ZIP)
     │
     ▼
VAT Return for the period ─► file with the tax office
```

See [Finance Guide](guide:finance) for each stage.

---

## 10. New shop, zero data to trading in one day

```
MY BUSINESS            STOCK/BUY/SELL          MONEY                  SELL
───────────           ─────────────           ─────                  ────
Business Information
Branches
What we do (switches)
People (users, roles)
     │
     ▼
Load from Excel: Parts & Stock ─► parts, prices, opening qty, bins, preferred suppliers
     │
     ▼
Post opening stock to the books ─► Inventory account seeded
     │
     ▼
Load Suppliers + Customers                                              Point of Sale open ─► first sale
     │
     ▼
Owner's Money: what was in the till and the bank at start ─► first balance sheet ready
     │
     ▼
Workshop labour rates (if you run one)
```

See [Data Upload](guide:data-upload) and [Getting Started](guide:getting-started).
