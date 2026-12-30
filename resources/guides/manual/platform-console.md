# Platform Console (Admin Panel)

> **For whoever runs SparesPro the business** — not the shop staff. This is where you add customer shops, pick their plan, bill them, extend a trial and let support in. It is a separate address from the shops; your shop staff cannot open it.

## Where to open it

The console lives at its own web address:

```
https://console.<your-base-domain>
```

- Live example: `https://console.sparespro.co.za`
- On a development machine: `https://console.sparespro.localhost`
- The base domain is set once in `.env` as `TENANCY_BASE_DOMAIN`.

**You cannot reach the console from a shop's address** (e.g. `limpopo.sparespro.co.za`) — each shop sees only its own pages. The console is served only when *Many businesses on one application* is on (`TENANCY_ENABLED=true` in `.env`); on a single-shop installation there is no console.

> You sign in with your email and password **plus the code from your phone** (two-step login is on for every console user by default). Only the people listed in `config/platform.php` → *roles* may sign in.

---

## What the console does

```
  Sign-up site (public)                       ───►  New business
                                                        │
                                                        ▼
  Console → Customers   ──────── provisions ─────►  shop at shop.yourdomain.com
     │                                                  │
     │                                                  ▼
     ├─► Plans & Add-ons    ─── entitles ──── what the shop can do
     ├─► Invoices & Payments ── settles ───── gapless billing, bank match
     ├─► Rules              ─── sets ──────── trial days, grace periods
     ├─► Support visits     ─── allows ────── help in the shop with the owner's yes
     └─► Countries          ─── drives ────── VAT rate, currency, dialling code
```

## The sidebar

- **Dashboard** — how many shops, which plans, revenue this month, overdue.
- **Customers** — every shop. Open one to see its plan, invoices, last activity, people, support visits.
- **Plans** — versioned plans (Starter, Business, Enterprise…). A plan change makes a new version; existing shops keep the version they signed up with until they move.
- **Add-ons** — extras like extra branches, extra users, Workshop Pro, offline till.
- **Billing**
  - *Invoices* — gapless numbering, printable.
  - *Payments* — bank statement matched to invoices.
  - *Payment runs* — chase overdue shops.
- **Rules** — the numbers the platform runs on (see below).
- **Support visits** — a time-boxed login into a shop, only after the owner clicks *Let SparesPro help*.
- **Countries** — VAT rate, currency sign, dialling code, tax office name, by day. New shops in that country pick these up at sign-up.
- **Partners** — resellers and the shops under each.
- **Audit log** — every console action, sealed, cannot be edited.

---

## Adding a customer shop

1. **Customers → New customer**.
2. Fill in the business name, the owner's email, phone, country.
3. Pick the plan version and any add-ons.
4. Press **Create**. SparesPro:
   - Makes a new, empty database for the shop (~2 seconds).
   - Gives it its web address (e.g. `limpopo.sparespro.co.za`).
   - Emails the owner a **one-time sign-in link** — never a shared password.
5. The owner lands on First Steps inside their shop.

> New shops also register themselves on the public sign-up site; they appear here as *Trial*.

---

## Rules — expiries and grace periods

This is what the user asked about — *managing the expirations*. Edit it at **Rules**:

| Rule | What it controls | Default |
|---|---|---|
| **Length of the free trial** (`trial_days`) | Days from sign-up to first invoice | 14 |
| **Send the invoice this many days before it is due** (`invoice_days_before`) | Lead time on each monthly invoice | 7 |
| **Remind before payment is due** (`remind_days`) | Days (comma-separated) when the shop is reminded | 7,1 |
| **Try a failed card payment again after** (`retry_days`) | Days after a failed charge | 1,3,7 |
| **Days late before the shop may only sell** (`limited_after_days`) | After this, buying/workshop/settings turn off; till still works | 14 |
| **Days late before the shop may only read** (`paused_after_days`) | After this, the till too stops; shop can read its data | 45 |
| **Keep data after closing** (`keep_data_days`) | After a shop closes, we hold its data this long before deletion | 90 |
| **Remove a practice shop nobody opened for** (`practice_days`) | Practice copies expire if idle this long | 60 |
| **Longest support visit** (`support_hours`) | Even with the owner's yes, we auto-sign-out after this many hours | 24 |
| **Discount our staff may give without the owner** (`staff_discount_pct`) | Platform-side discount approvals | 10 |
| **Call a shop that has not worked for** (`quiet_days`) | Nudge a quiet shop | 7 |
| **Offline copy on a till expires after** (`offline_days`) | A disconnected till stops trusting itself after this many days | 7 |
| **Fiscal receipts go to the real tax office** (`fiscal_live`) | 1 = ZIMRA/SARS live, 0 = sandbox | 0 |

A shop can have a **per-shop override** for most rules (e.g. a VIP on a 30-day trial) — set it on the shop's own page.

---

## Our own details (printed on OUR invoices)

Under **Our details** in the console:

- Our business name, address, email, phone/WhatsApp
- Our VAT number (empty = we charge no VAT)
- Our VAT rate (default **15%**)
- Our currency sign
- Our bank name, account name, account number, branch code

These print on every invoice we send to a shop — captured once, used everywhere.

---

## Support visits (inside a shop)

1. In the shop, the owner opens [**Let SparesPro help**](route:my-business.support) and clicks *Allow SparesPro in*.
2. In the console, **Customers → \<shop\> → Start support visit**. Give a reason.
3. You land in the shop's screens as a support user. Every click is logged against the visit.
4. The visit auto-ends after `support_hours`. The owner can end it at any time.

Nobody at SparesPro can enter a shop without the owner's live yes.

---

## Shop statuses (how the console sees a shop)

| Status | Meaning |
|---|---|
| **Trial** | Inside `trial_days`. Everything works. |
| **Active** | Paid up. |
| **Reminded** | Invoice is due soon. |
| **Overdue** | Past due but inside `limited_after_days`. |
| **Limited** | Past `limited_after_days`. Till still sells; everything else is read-only. |
| **Paused** | Past `paused_after_days`. The whole shop is read-only. |
| **Closed** | Shop closed. Data kept for `keep_data_days`, then deleted. |

The shop sees a banner telling them which one they are in and what to do.

---

## Practice shops

**Customers → \<shop\> → Make a practice copy** creates a copy of a shop for training (`practice_of` is set on the copy). Nothing in the practice shop touches the real one; the copy expires after `practice_days` if nobody opens it.

---

## Country values

**Countries → \<country\>** holds, by effective date:

- VAT rate (and whether to charge it)
- Base currency and symbol
- Dialling code
- Tax office name (for VAT return labels)
- Payment-method slugs (EcoCash, InnBucks, SnapScan…)

A shop in that country picks these up at sign-up. A new country value needs a **first day** and a **second person's yes** — audited.

---

## What the console does **not** touch

- A shop's own books, stock, customers, suppliers or prices.
- The shop's own settings — the console sets the *platform* defaults and the rules a shop can be given.
- Anything inside a shop's data is private to that shop. Even a support visit is scoped and logged.

---

## Runbook

The step-by-step operations (DNS, backups, moving a shop between servers, failover) are in `docs/operations/hosted.md` in the codebase — not in this user guide. Send that path to your sysadmin.
