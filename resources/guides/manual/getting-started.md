# Getting Started

Welcome to the system. This page takes you from your first login to a business that is ready to trade.

## 1. Sign in for the first time

1. Open the system in your web browser and go to the sign-in page.
2. Type your **username** (or email) and **password**. The first login uses the administrator account your installer set up.
3. The system asks you to **set a new password** — you cannot skip it.
4. Where you start depends on your job: a cashier on the till, a buyer on *What to order*, a mechanic on *Today's board*. Others start on **Home**. The **Home** button top-left always takes you back.

> Press **F1** on any page for the short help panel. This User Guide (the book icon) is the longer version.

## 2. Find your way around

- **The top bar** holds the seven parts of the business you work in: **Sell · Buy · Stock · Workshop · Money · Reports · My business**. You only see the ones your role uses.
- **The left menu** lists the screens inside the part you are in, in the order the work happens. Set-up is the last group and starts folded.
- **Home** has big buttons for your everyday jobs and *Waiting for you* — approvals, overdue orders, red health checks.
- **Ctrl+K** anywhere: jump to any part, customer, supplier, invoice or screen by name.
- **Everything is linked.** A part number, customer, invoice or supplier shown on any screen is a link — click to open its page. Every document has a *Connected to* card that traces its whole story.

## 3. How it all flows between parts of the business

The modules are the stages of one story. The system threads them together for you — every document posts to the books and moves stock live, and each page shows the next step.

```
   Buy ─ Order → Receive → Supplier invoice → Pay
            ↓                ↓
          Stock  ←────────  stock arrives
            ↓
   Sell ─ Counter sale / Invoice / Quote / Order
            ↓                ↓
        stock drops      customer owes
            ↓                ↓
   Workshop ─ Job card ── parts taken ── labour ── invoice
            ↓
   Money ─ Receipts in · Supplier payments out · Expenses · VAT
            ↓
   Reports · My business · Business today
```

**You never post to the books by hand.** A till sale, a GRN, a job invoice, a receipt — each one writes its own journal, moves its stock, and shows up at once on *Money today* and the dashboard.

## 4. Set up the business (admin, once)

Do these in order before you start trading — they live under **My business**:

1. **Company details** — trading name, address, VAT and registration numbers, **banking details**, logo. These print on every invoice and statement. [(open)](route:admin.company.index)
2. **What we do** — switch on the parts you use: counter sales, workshop, deliveries, lay-bys, exchange deposits, loyalty. What you switch off disappears from menus and the till. [(open)](route:admin.business-profile.index)
3. **Business rules** — VAT rate, pricing (default markup for parts without a price list), document numbering, credit limits, security. [(open)](route:admin.settings.index)
4. **People** — add staff and give each a role (Cashier, Buyer, Accountant, Workshop, Manager…). First login gets a one-time link or a printed first password. [(open)](route:auth.users.index)
5. **Workshop labour rates** — if you run a workshop. [(open)](route:workshop.labour.index)

## 5. Load your data

Now bring in your real parts, stock, suppliers and customers from Excel — see [data-upload guide](guide:data-upload). Then start selling in [sales guide](guide:sales).

## Where to next

- **See a full chain across modules** → [End-to-end workflows](guide:workflows) *(start here if you want to see how one module's work flows into the next)*
- Selling at the till → [sales guide](guide:sales)
- Loading your parts and stock → [data-upload guide](guide:data-upload)
- Ordering from suppliers → [purchasing guide](guide:purchasing)
- Opening a job on a car → [workshop guide](guide:workshop)
- The money side → [finance guide](guide:finance)
- Every setting, explained → [all settings](guide:settings)
- Running SparesPro as a hosted business → [Platform Console](guide:platform-console)
