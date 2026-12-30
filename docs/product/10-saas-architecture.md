# 10. SaaS architecture — many customers, one application (Phase 9)

> Part of the [product plan](README.md). Status: proposed 2026-12-22. Tasks: [tasks/12-saas-foundation.md](../tasks/12-saas-foundation.md).
> Code facts below were checked against the repository on 2026-12-22.

## 10.1 Words

| Word | Meaning | On screen |
|------|---------|-----------|
| **Tenant** | One paying customer: a shop or a group. Has its own data | "Business" |
| **Platform** | Us: the company that runs SparesPro | "SparesPro" |
| **Platform console** | Our admin site ([11](11-platform-console.md)) | Never seen by customers |
| **Owner's office** | Where the customer runs their whole business ([12](12-owners-office.md)) | "My business" |
| **Branch** | A shop belonging to a tenant | "Branch" |

Three levels, never mixed: **platform → business → branch**.

## 10.2 The main decision: one database per business

| | One shared database with a `tenant_id` on every row | **One database per business (chosen)** |
|---|---|---|
| Can one shop see another's debtors? | Yes, if one query forgets the filter | No: the other data is not in the connection |
| Work on today's code | Every table, 65 unique indexes, 100+ uniqueness checks, 36 raw queries, all number sequences and ledgers | Almost none in business code |
| Restore one customer | Hard | Restore one database |
| Customer leaves, or wants an in-shop copy | Hard | Hand over one database |
| Cost per small customer | Lowest | Higher: a database each |
| Updating | One migration | One migration per customer, run in waves |
| Reports across all customers | Easy | Needs a nightly summary (§10.9) |

**Why chosen.** SparesPro holds money, debtors and stock. One forgotten filter in a shared database would show a shop its competitor's prices and debtors, and that would end the product. The code is also already written for one business per database.

**The honest cost.** Running very many databases takes more care with migrations and connections. Published opinions put the comfortable range for one server from tens to about a thousand databases; they are not measurements of our system. So the register records **which database server** each business is on from day one, and servers can be added. We measure the real limit in Phase 9 (task 9.9) before promising numbers.

## 10.3 How a request finds its business

```
https://mokwena-spares.<our-domain>        → business "mokwena-spares"
https://console.<our-domain>               → platform console
https://<our-domain>                       → public site: prices, sign up, "find my shop"
https://<our-domain>/verify/{business}/…   → public document check (QR codes)

Request → IdentifyBusiness (by address) → read register → check status
        → switch database, cache, files, queue → existing middleware and code, unchanged
```

- **Web address per business**, not a path. Browsers keep cookies and local storage separate per address, so the held sales and drafts that the till keeps in the browser cannot mix between two businesses opened on one PC.
- Session cookies are host-only. A login at one business is worthless at another.
- Unknown address → friendly "we cannot find that shop" page. Never fall back to a default business.
- Larger customers may use their own domain (later, paid).

## 10.4 Two kinds of database

**Central database** (one): `businesses`, `business_domains`, `database_servers`, `plans`, `plan_features`, `subscriptions`, `platform_invoices`, `platform_payments`, `platform_users`, `platform_audit_logs`, `usage_snapshots`, `announcements`, `support_access_grants`, `releases`, and jobs.

**Business database** (one each): everything that exists today, unchanged, plus a small read-only `business_plan` copy so a business keeps working if the central database is briefly down.

Business data never goes into the central database, except counts used for billing and health (§10.9).

Each business database has its **own database user** that can open only that database. A mistake in code then fails instead of leaking.

## 10.5 Package

Use **stancl/tenancy** (v3 line), which supports database-per-tenant on Laravel 12. It provides identification by address and switching of database, cache, files and queues. Confirm the exact version and run the trial in task 9.1 before committing. nwidart modules are not involved: no active module uses them.

### Trial result (2026-12-22): confirmed

Package 3.10.1 and one database per business are confirmed. Two throwaway shops ran on today's screens on the development PC, then were deleted.

| Checked | Result |
|---------|--------|
| Login, stock upload, till sale, invoice PDF, both shops holding the same part number and id | Nothing mixed |
| Shop A's login or uploaded file used at Shop B | Refused |
| Shop A's database user reading Shop B, the central database or `spares` | Refused by the database |
| One background worker taking jobs from both shops in turn | Right shop every time, **only with our own cache switcher**; without it Shop B got Shop A's settings |
| Restoring Shop A alone after damage | Restored; Shop B byte-for-byte unchanged |
| Document code from Shop A checked at Shop B | **Wrongly "Authentic"**: confirms fix 10 below |
| Create a business: tables and starting data / copy of a ready one | 14 s / about 2 s |
| Size of an almost empty business | 6.4 MB, 103 tables |
| Add one column to 52 businesses | 2 s (small change, nearly empty tables) |
| Switching business | about 12 ms |

Not covered: load from many users at once, large databases, MySQL 8 (the PC runs MariaDB 10.4), email sending, logos and the scheduler. These belong to tasks 9.4–9.9.

## 10.6 What in today's code would mix customers — must be fixed

| # | Found in the code | Danger | Fix |
|--:|-------------------|--------|-----|
| 1 | `SettingsService` keeps values in memory **and** in cache under one key `settings.all` | Business B gets A's VAT rate and prices, especially in background jobs | Per-business cache prefix; forget memory on every switch |
| 2 | `CurrencyService` keeps the base currency in memory | Same | Same |
| 3 | `rbac.enforcement_active` and `scheduler.heartbeat` cache keys | One business's state read by all | Per-business prefix; heartbeat becomes a platform check |
| 4 | Logos in `public/uploads/company` | Files of all businesses in one public folder | Per-business storage, served through a checked route |
| 5 | Imports, price files and slips under `storage/app/private` | Same | Per-business storage root |
| 6 | System check counts errors in the server's log, and shows server paths | A shop would see the state of the whole server | Shops see only their own checks. **Correction:** the *Technical log* screen lists only the shop's own posted entries, so it stays |
| 7 | `BackupService` dumps "the database" to `storage/app/backups` | Wrong or mixed backups | Back up per business, from the platform |
| 8 | Emails and notifications sent by the queue | Job runs for the wrong business | Jobs carry the business id and switch before running |
| 9 | Scheduler jobs run once | Only one business gets nightly checks | Run per business, spread through the night |
| 10 | Document stamp signs with `APP_KEY` | All businesses share one signing key | Own signing key per business. **The pilot shop keeps the current key, so QR codes already printed stay valid** |
| 11 | Public document check has no business in its address | Cannot know whose key to use | Business id in the address; old links open the pilot shop |
| 12 | `Superuser` role skips every permission | Must never reach another business or the server | Means "owner of this business" only. Our staff use a separate login in a separate database |
| 13 | Six places read "the first company" | Fine: one per database | No change until many companies (Phase 18) |
| 14 | Debug bar installed | Shows queries to users | Never installed on the hosted servers |

## 10.7 Life of a business

```
Sign up → create → trial → active → payment late → limited → paused → closed → deleted
```

**Creating one (target: under two minutes, no hands):** choose name and address → register → database and user → tables → clean starting data (accounts, roles, car makes, VAT) → owner's login by email → set-up steps ([12](12-owners-office.md)) → *Ready to trade*. If a step fails it is undone and we are alerted; the visitor never sees half a shop.

To make it quick, a **template database** is prepared with each release and copied, instead of running every seeder at sign-up.

**What each stage allows** is in [11 §11.6](11-platform-console.md). The rule: **a shop is never locked out of its own records.**

**Leaving:** the owner downloads everything (Excel files plus a full database copy). The database is deleted after the kept-for period in the contract, with a record that it was done.

## 10.8 Updates without breaking anyone

1. New release tested on copies of three real-sized businesses.
2. Database changes are **add first, remove later**: old and new code must both work during the change-over.
3. Waves: our own test business → volunteers → 10 % → everyone. A wave stops by itself when a migration fails or a System check turns red.
4. Each business is backed up just before its own migration. A failure affects that business only, and it stays on the old version.
5. The console shows which version each business is on.

New permission keys, settings and reference data are added to every business by the same run, never overwriting what the owner changed.

## 10.9 What we may see

| We see | We do not see without permission |
|--------|----------------------------------|
| Name, plan, payment status, version | Sales, debtors, customers, prices |
| Counts: branches, users, parts, documents a month, storage | Any document |
| System check: green or red, and which check | The figures behind it |
| Errors, with personal data removed | |

`usage_snapshots` collects those counts nightly. It feeds billing limits and the "needs a call" list.

**Support access:** the owner presses *Let SparesPro help* (1, 4 or 24 hours) or approves our request. While inside, a band on every page says so, passwords and exports are blocked, and everything is written to the owner's own audit trail. No approval, no entry. A legal order or a serious fault uses a two-person procedure that is also recorded.

## 10.10 When the internet or power fails

Today's rule is "trading never needs the internet". Hosted software breaks that rule unless we design for it. This is the biggest risk in moving to SaaS in South Africa, so it is part of the plan, not an extra.

**Selling offline (Phase 14).** The till installs on the PC like an app. It keeps a copy of parts, prices, barcodes and last known stock. When the line drops:

| Works offline | Waits for the line |
|---------------|--------------------|
| Find a part, scan, cash and card-machine sales, print a slip | Selling on account above the last known limit |
| Hold a sale, cash drops, end-of-day count | Receiving, orders, job cards, reports |

How it stays correct:
- Every till has **its own number series** (for example `INV-T2-000123`), so offline slips never clash and every invoice number is used once.
- Each sale carries a unique key. Sending it twice makes one invoice.
- When the line returns, sales go through the normal `SalesPostingService`, so stock and books follow the usual rules. The sale has already happened, so it is accepted even if stock goes below zero, and shows on a **Check these sales** list.
- Prices are those on the slip the customer holds.
- The stored copy is tied to that PC, needs a login, expires after a set number of days, and leaves out cost prices and other customers' balances.

**In-shop edition.** A customer with very poor internet can still have today's set-up: one PC as the server. It is the same code with tenancy switched off and a licence file. It is an option, not the main product.

## 10.11 Hosting

- Start small: one app server, one database server, one worker, file storage, and off-site backups in a second place. Everything scripted so a new server can be built the same way.
- Prefer a **South African data centre**: faster for shops and simpler for POPIA. Confirm the choice with the lawyer.
- Backups per business: nightly full plus continuous change logs, so a shop can go back to a chosen minute. Restore is tested every month on a random business.
- Targets for the first year: up 99.5 % of the month; a page under one second on a normal connection; at most 15 minutes of data at risk; one business restored within two hours. Offline selling covers the counter during an outage.
- Alarms: site down, queue stuck, backup missing, disk filling, one business using far more than its share.
- Limits per business (requests, imports, exports) so one busy group cannot slow the rest. Large customers can be moved to their own database server.

## 10.12 Security

Isolation tests (§10.14) · separate platform login with two-step login compulsory · owners offered two-step login · encryption in transit, and at rest for backups · secrets outside the code · locked accounts already exist · sign-up protected against robots · an outside security test before public launch · breach procedure with who tells whom and when.

**POPIA:** the shop is the responsible party for its customers' information; we are its operator. Needs an operator agreement, a privacy notice, and export and deletion on request. Get legal advice.

## 10.13 Moving the pilot shop

1. Put the code under git. Take a full backup.
2. Create the central database and register the pilot shop as **business number one**, using a copy of its present database.
3. Give it today's signing key so printed QR codes still work.
4. Compare trial balance, stock value, debtors and creditors before and after. They must match to the cent.
5. The old copy stays untouched until the owner signs off. Until then it runs exactly as now.

## 10.14 Tests that must always pass

`TenancyIsolationTest`, run on every release:
- With two businesses holding the same ids, no screen, search, export, file, cached setting, background job, email, print or public link of A shows anything of B. It walks **every named route**, so a new screen is covered automatically.
- A login, session or signed link from A is refused at B.
- After a background job for A, a job for B reads B's settings.
- A failed creation leaves nothing behind.
- The whole existing suite passes with tenancy on **and** off.
