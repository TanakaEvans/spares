# Tasks — Phase 18: Enterprise scale

> Legend: `[ ]` todo · `[~]` in progress · `[x]` done — a task is only `[x]` when code is written, automated tests pass, AND the feature was functionally exercised per [testing-strategy.md](../testing-strategy.md).
>
> **Status: approved. 18.1 (speed and size) 2026-12-22; 18.2–18.10 by the owner on 2026-12-23 ("do the part 18 full").** Spec: [product/08-enterprise-scale.md](../product/08-enterprise-scale.md) Part B. Each block gets its own detailed spec before code.

---

## 18.1 Speed and size
> How it works, the decisions and the figures: [operations/speed-and-size.md](../operations/speed-and-size.md).

- [x] Load data generator (`load:fill`): 500 000 parts, 5 million stock movements, 200 000 customers, 2 million documents — done 2026-12-23
- [x] Load test (`load:measure`, 52 actions; `scripts/load-users.mjs`, many people at once) with a recorded baseline; run before each release — done 2026-12-23
- [x] Query review; missing indexes; long lists stop counting at 10 000 (decided instead of keyset paging) — done 2026-12-23
- [x] Own index of words for part search; a separate search engine is not needed (decided) — done 2026-12-23
- [x] Totals per day for the ledger, proven by the System check; stock already has its balance table (decided) — done 2026-12-23
- [x] Long work behind the screen with progress: long lists, statements to everybody, price updates, large uploads — done 2026-12-23
- [x] Targets for one person at full size: search < 300 ms, till sale < 1 s — done 2026-12-23
- [ ] 200 people at once on the real server (on a laptop: search 0.35 s in the middle, 2.9 s for 19 of 20)
- [x] Slow clicks on a Windows PC: `scripts/serve-fast.cmd`, PHP settings, System check *Program is kept in memory* — done 2026-12-23

## 18.2 Many companies in one business
> Not the same as tenancy. A tenant is one customer; this is one customer with several legal companies, kept in that customer's own database.

- [x] Detailed spec [10.14](../modules/10-system-administration/10.14-companies.md); nothing to migrate: what has no company belongs to the first — done 2026-12-23
- [x] `company_id` on branches; one default company for existing installs (same code path) — done 2026-12-23
- [x] Per company: books, periods, VAT returns, document numbers, document headers — done 2026-12-23
- [x] Access by company and branch; "all companies" permission — done 2026-12-23
- [x] Inter-company transfer = sale + purchase at a transfer price with matching accounts — done 2026-12-23
- [x] Group reports: consolidated P&L and balance sheet with inter-company removed; group debtors, creditors, stock — done 2026-12-23
- [x] System check per company, and *Sister companies agree* — done 2026-12-23
- [ ] The whole test suite once more with every test working in a second company (so far `CompaniesTest` covers the ways of working)

## 18.3 Head office
> Spec: [1.13](../modules/01-inventory-management/1.13-head-office.md)

- [x] Group **What to order** and group supplier orders; distribution centre as a branch type — done 2026-12-23
- [x] Branch top-up suggestions (min/max), pick lists, delivery run — done 2026-12-23
- [x] Group price lists with effective dates — done 2026-12-23
- [x] Franchise mode: central catalogue and prices, store-owned books, royalty report — done 2026-12-23

## 18.4 Approvals
> Spec: [10.15](../modules/10-system-administration/10.15-approvals.md)

- [x] Built on `config/business_rules.php` (Phase 12). Rule engine: document type, value, margin, branch → steps and approvers; stand-ins; reminders; record — done 2026-12-23
- [x] Applied to supplier orders, expenses, credit limits, price overrides, stock corrections, refunds — done 2026-12-23
- [x] Existing supervisor sign-in becomes one approval kind — done 2026-12-23
- [x] **Waiting for my approval** list on Home — done 2026-12-23

## 18.5 Finance depth
- [x] Cost centres and departments on postings and reports — done 2026-12-23
- [x] Budgets with actual-against-budget on Money today — done 2026-12-23
- [x] Fixed assets and depreciation journals — done 2026-12-23
- [x] Recurring journals, accruals and prepayments — done 2026-12-23
- [x] Month-end currency revaluation; year-end roll-over — done 2026-12-23
- [x] Audit pack export — done 2026-12-23

## 18.6 Connections
> Spec: [10.16](../modules/10-system-administration/10.16-connections.md) · guide: [api.md](../operations/api.md)

- [x] Versioned API with tokens and per-company scopes: parts, stock, prices, customers, orders, invoices, payments; all writes through the existing services — done 2026-12-23
- [x] Webhooks with retries and a delivery log — done 2026-12-23
- [x] Scheduled file import and export (SFTP/CSV) — done 2026-12-23
- [x] API guide and a test console — done 2026-12-23
- [x] Tests: scope limits; rate limits; a write through the API leaves the System check green — done 2026-12-23
- [ ] Try it with a real webshop or accounting program and a real SFTP server of a customer (so far: our own test programs)

## 18.7 Security
> Spec: [10.17](../modules/10-system-administration/10.17-safety.md)

- [x] Single sign-on with OpenID Connect (Microsoft, Google and others); two-step login can be made compulsory by the owner — done 2026-12-23
- [ ] Try the work account with a real Microsoft and a real Google organisation (so far: our own imitation of such a service)
- [ ] SAML, for a customer whose service has no OpenID Connect. Needs a library for signed XML (`onelogin/php-saml`): do not write that part by hand
- [x] Session limits; IP allow-list for head-office screens — done 2026-12-23
- [x] Audit log tamper check (each entry carries a hash of the one before); System check verifies the chain — done 2026-12-23
- [x] Data-retention rules — done 2026-12-23
- [ ] External security test by an outside company; fix findings

## 18.8 Running it large
> [large-setup.md](../operations/large-setup.md), with what was really tried and what was not

- [x] High-availability guide: two app servers, database replica, workers, shared storage — done 2026-12-23 (two app servers and a replica tried on one computer)
- [ ] The four drills on real servers: an app server off, the copy takes over, a backup put back, a full disk
- [x] Monitoring hooks; staging copy procedure — done 2026-12-23
- [x] Support terms with response times: draft — done 2026-12-23 ([support-terms.md](../operations/support-terms.md))
- [ ] The owner decides the numbers in it; a lawyer reads it

## 18.9 Large customers on the platform
- [x] Move one business to its own database server without data loss and with minutes of downtime — done 2026-12-23 (109 MB: shut for 26 seconds)
- [x] Own web domain; own test copy; chosen update window — done 2026-12-23
- [ ] HTTPS for an own web address with a real domain and web server (the guide and the question `/certificate-ok` are ready)
- [x] Reading copy of the database for heavy reports — done 2026-12-23
- [x] Agreed service levels with a monthly report — done 2026-12-23

## 18.10 Functional pass
- [x] Two companies, separate VAT and books, one login; group reports consolidate — done 2026-12-23
- [ ] Load test meets targets. One person: the till yes; six other screens were just over on battery at midday, within in the morning. 200 people: not proven, needs the real server ([figures](../operations/speed-and-size.md))
- [x] An outside program reads stock and posts an order through the API — done 2026-12-23
- [x] The enterprise checklist in [the spec](../product/08-enterprise-scale.md) answered with evidence, and with what is still missing — done 2026-12-23
