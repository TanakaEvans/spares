# 8. Launch readiness and enterprise scale (Phases 14 and 18)

> Part of the [product plan](README.md). Status: proposed; rewritten 2026-12-22 for the hosted product. Tasks: [tasks/17-launch-readiness.md](../tasks/17-launch-readiness.md), [tasks/21-enterprise-scale.md](../tasks/21-enterprise-scale.md).

---

## Part A — Launch readiness (Phase 14)

Most of what a sellable product needs now lives in its own phase: tenancy, updates, backups and hosting in [10](10-saas-architecture.md); plans, billing, sign-up and support in [11](11-platform-console.md); set-up steps and data export in [12](12-owners-office.md). What is left before we take money from strangers:

### A1. Selling offline
Design in [10 §10.10](10-saas-architecture.md). The one feature that makes hosted software safe for a South African counter.

### A2. Practice business
A sample-data copy for demos and staff training, clearly marked, on its own database.

### A3. In-shop edition (option)
Same code with tenancy off, a signed licence file checked without internet, a safe update command and an off-site backup. A business can move from in-shop to hosted and back because each business is one database.

### A4. Proof
Outside security test, practised restore and breach procedures, status page, and one month with three to five paying businesses before open sign-up.

### A5. Legal and brand
Terms, privacy notice, operator agreement (POPIA), and partner logo and colours through the existing theme settings.

---

## Part B — Enterprise scale (Phase 18)

> These are for a large customer **inside its own business database**, and for the platform that carries it.

### B1. Many companies in one system

Groups run several legal companies (each with its own VAT number and books) and want one login and one view.

- Today there is one `Company` and many branches. Add `company_id` to branches (each branch belongs to one company) and to the ledger tables through the branch.
- Books, VAT returns, period closing, document numbers and document headers are **per company**.
- **Group view**: consolidated profit and loss and balance sheet with inter-company balances removed; debtors, creditors and stock across the group.
- **Between companies**: a transfer between branches of different companies is a sale by one and a purchase by the other, at a set transfer price, with matching inter-company accounts.
- User access is by company and branch; "all companies" is a separate permission.

This is the largest single change in the plan because it touches every posting. It is done behind the existing services (`GlPostingService`, `StockLedgerService`) and proven by running the whole existing test suite once per company.

### B2. Head office tools

- **Central buying**: head office sees every branch's needs in one *What to order*, places group orders, and receives into a distribution centre.
- **Branch top-up**: suggested transfers from the distribution centre to branches by their minimum and maximum levels; pick lists; a delivery run.
- **Group price lists** with branch overrides (already supported per branch) and effective dates.
- **Franchise mode**: head office sets catalogue and prices; each store owns its books; royalty report on sales.

### B3. Approvals

A general approval engine that grows out of the owner's Rules (Phase 12): rules by document type, value, margin and branch ("supplier order above R 50 000 needs the buyer's manager"; "expense above R 5 000 needs the branch manager"; "credit limit above R 100 000 needs finance"). Steps, stand-ins when someone is away, reminders, and a full record. The existing supervisor sign-in becomes one kind of approval.

### B4. Finance depth

Cost centres and departments on every posting (departments already exist as a table); budgets; fixed assets; recurring journals; accruals and prepayments; multi-currency revaluation at month end; year-end roll-over; audit pack export (every journal with its source document).

### B5. Speed and size

Targets: 500 000 parts, 5 million stock movements, 200 users at once, part search under 300 ms, till sale saved under 1 second.

- Search: MySQL full-text index for parts first; a search engine (for example Meilisearch) as an optional extra for the largest catalogues.
- Balances: period balance tables for the ledger and stock so reports do not add up every row; rebuilt and checked by the System check.
- Lists: all list screens already use one query contract (`ListQuery`); add keyset paging and the missing indexes found by a query-log review.
- Heavy work (exports, statement runs, price updates) moves to queues with progress shown.
- A load test script and a recorded baseline, run before each release.

### B6. Connections to other systems

- **API** (versioned, token-based, per-company scopes) for parts, stock, prices, customers, orders, invoices, payments.
- **Webhooks** for events (invoice saved, stock low, payment received).
- **Import/export jobs** on a schedule (SFTP/CSV) for customers that cannot use an API.
- Ready-made connectors as add-ons: accounting packages, online shops, a wholesaler's ordering system.

### B7. Security

Single sign-on (SAML/OIDC); compulsory two-step login (offered to all from Phase 12); password rules already exist; session limits per user; IP allow-list for head-office screens; field-level audit already exists — add a tamper check on the audit log (each entry carries a hash of the one before); data-retention rules; a yearly external security test before enterprise sales.

### B8. Running it for a large customer

High-availability set-up guide (two app servers, database replica, queue workers, shared storage), monitoring hooks, a staging copy for the customer to test updates, agreed response times, and a named contact.

### B9. Large customers on the platform

Own database server, own web domain, own test copy, a chosen update window, a reading copy for heavy reports, and agreed service levels. The register already records the server per business (Phase 9), so moving one is routine.

---

## What "enterprise ready" means — the checklist a buyer's IT team will ask

Answered on 2026-12-23. *Proof* is what was really done; *Not yet* is what we must not promise.

| Question | Answer | Proof | Not yet |
|---|---|---|---|
| Can it hold all our companies and branches? | Yes. Each company has its own books, VAT, months, numbers and name; one login for all ([10.14](../modules/10-system-administration/10.14-companies.md)) | `CompaniesTest`; on a real database: one person sold in two companies, each got its own invoice number and VAT, both books in balance, and the group report grew by exactly the two sales | The whole test suite inside a second company |
| Can head office see and control everything? | Yes. Group report, what each branch needs, deliveries, prices from a later day, franchise fee ([1.13](../modules/01-inventory-management/1.13-head-office.md)) | `HeadOfficeTest`, group report above | |
| Does it connect to our other systems? | Yes. API, messages, files on a schedule ([API guide](../operations/api.md)) | `ConnectionsTest`; an outside program with only a key read stock and price, made an order that kept the stock aside, sent it again without making it twice, and was refused without the key | A real webshop, a customer's own file server |
| Who approved what? | Steps by amount and branch, stand-ins, reminders ([10.15](../modules/10-system-administration/10.15-approvals.md)). The record of changes is sealed: a changed line is found | `ApprovalStepsTest`, `SafetyTest` | |
| Is it secure? | Two-step login, work account (OpenID Connect), office addresses, limit on sessions, how long things are kept ([10.17](../modules/10-system-administration/10.17-safety.md)) | `SafetyTest` | SAML; a try with a real Microsoft or Google organisation; **the security test by an outside company** |
| Will it cope with our size? | 500 000 parts, 5 million movements, 2 million documents ([figures](../operations/speed-and-size.md)) | `load:measure`, `load-users.mjs` | The figure for 200 people on the real server. On a laptop it is above our target |
| What if it goes down? | Guide for two servers and a reading copy, backups in two places, watching ([large set-up](../operations/large-setup.md)) | A shop of 313,000 rows moved to another database server in 26 seconds, everything compared; a reading copy that fell behind was left alone by itself; one login worked on both servers | The four drills on real servers |
| What do you promise us? | Agreed hours and a monthly report from our console ([draft terms](../operations/support-terms.md)) | `LargeCustomerTest` | The numbers and the lawyer |
| Can we leave with our data? | Yes, always: *My business › My data*, one ZIP | `MyDataTest` | |
