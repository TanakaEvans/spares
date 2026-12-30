# Running the System

Everything under **My business**: the company, what you do, the people, the rules, health and backups. Mostly set up once, then checked now and then.

## Branches & Approvals (the owner's one-page overview)

[**My business → Branches & Approvals**](route:my-business.overview): what happened today across every branch, what is waiting for approval, what is going amber. Start here each morning.

## What we do

[**My business → What we do**](route:admin.business-profile.index) is a list of switches: counter sales, workshop, deliveries, lay-bys, exchange deposits, loyalty, VAT, kits, two currencies. What you switch off disappears from menus, the till and reports. Old documents still open and print. Unfinished work blocks switching a part off.

## People (users and roles)

1. [**My business → People**](route:auth.users.index) → **Add user**.
2. Enter their name and username. First login gets a **one-time link** or a printed first password — not a shared password you make up.
3. Give them one or more **roles** — Cashier, Buyer, Accountant, Workshop, Inventory Clerk, Manager, Admin. The role decides what screens and actions they get.

[**Roles & permissions**](route:auth.roles.index): each role is a simple yes/no list of what that role may do. Superuser has everything.

## Company details and branding

[**Company**](route:admin.company.index): trading name, address, **VAT and registration numbers**, **banking details**, **logo**. These print on every invoice, receipt and statement — entered once, used everywhere.

## Business rules

[**My business → Business rules**](route:admin.settings.index) — VAT rate, default markup for parts without a price list, document footers, credit limits, security policy, more. Most settings can be set **per branch**. Changes are audited.

Related: [**Currencies & rates**](route:admin.currencies.index), [**Number sequences**](route:admin.sequences.index), [**Branches**](route:admin.branches.index).

## Branches and approvals

[**My business → Branches & Approvals**](route:my-business.overview). Open the day on a branch, close it at night, see who needs a supervisor to sign off. Approvals are set in [Business rules](route:my-business.rules): who may discount how much, who may write off, who may go over a credit limit.

## System check

[**My business → System check**](route:admin.health): live integrity checks — books balanced, stock = inventory account, AR = debtors, AP = creditors, period open, no negative stock, scheduler running, last backup fresh, deployment ready. **All green** = the data is trustworthy. Each amber/red line has a one-click fix or a link.

## Activity log

[**Activity log**](route:system.logs): every posted financial event — who, when, which document and which journal — all linked. Append-only; a line cannot be changed or deleted.

## My data

[**My data**](route:admin.my-data): take a ZIP of your business data whenever you want. (Hosted sites also receive nightly encrypted backups off-site.)

## Backups

[**Backup management**](route:admin.backups.index): take a database backup before big changes; the nightly scheduler runs one on its own at 22:00. Keep copies off the machine.

## Loading data

See [data-upload guide](guide:data-upload) for the Excel/CSV upload of parts, stock, suppliers and customers.

## What's in the My business menu

- **Business profile** — [Branches & approvals](route:my-business.overview) · [Business information](route:admin.company.index) · [Companies](route:admin.companies.index) · [Branches & locations](route:admin.branches.index) · [First steps](route:my-business.setup).
- **People & access** — [Users](route:auth.users.index) · [Employees](route:admin.employees.index) · [Roles & permissions](route:auth.roles.index) · [Departments](route:admin.departments.index) · [Sections](route:admin.sections.index) · [Sign-in & safety](route:admin.password-policy.index).
- **How we work** — [Business capabilities](route:admin.business-profile.index) · [Business rules](route:my-business.rules) · [Tax configuration](route:my-business.tax) · [Fiscal receipts](route:my-business.fiscal) · [Currencies & payment methods](route:admin.currencies.index) · [Document numbering](route:admin.sequences.index) · [Slip & invoice layout](route:admin.print-templates.index) · [All settings](route:admin.settings.index).
- **My data** (folded) — [Import from Excel](route:imports.index) · [Backups](route:admin.backups.index) · [My data](route:my-business.data) · [Integrations](route:my-business.connections.index).
- **System** (folded) — [Notifications](route:admin.notifications-centre.index) · [Email & SMS](route:admin.comms.index) · [Audit logs](route:admin.audit-log.index) · [System check](route:admin.health) · [Technical log](route:system.logs) · [My plan](route:my-business.plan) · [Licence](route:my-business.licence) · [Let SparesPro help](route:my-business.support).

## The platform console (for whoever sells SparesPro)

If you are running SparesPro as a hosted business, you have a separate admin panel at **`console.<your-base-domain>`** for managing customer shops, plans and billing — see [Platform Console guide](guide:platform-console).

## Connections

- [sales guide](guide:sales), [purchasing guide](guide:purchasing), [workshop guide](guide:workshop) — day-to-day work.
- [finance guide](guide:finance) — the books.
- [reports guide](guide:reports) — the dashboard and report suites.
