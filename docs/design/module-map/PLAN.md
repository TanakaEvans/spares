# Sidebar plan: simple navigation for beginners

> **Approved by the owner on 2026-12-23 and built the same day.** The owner asked to build at once, so it went on top of the still-uncommitted phase 25 menus instead of waiting for them to land first.
> It builds on the menus of 2026-12-23 ([product/17](../../product/17-inner-menus.md), phase 25) and on the [module map](README.md), which lists every entry with its address. Tasks: [tasks/25](../../tasks/25-sidebar-restructure.md).

## 1. The rules this plan follows

Plain words for the usual principles of human–computer interaction:

| # | Rule | What it means here |
|---|---|---|
| R1 | **The day comes first** | Each menu starts with the work people do all day. Set-up sits last, folded. |
| R2 | **One step leads to the next** | Inside a section, entries stand in the order the work happens: quotation → order → sale → delivery → return. The page itself offers the next step too (the *Next step* bar), so the menu never has to. |
| R3 | **Small groups** | 2–8 entries per section. A section name says the step of the work ("Before the sale"), not a department. |
| R4 | **One screen, one name** | The same screen never has two names. Today *What to Order* (Buy) and *Low Stock & Reorder Alerts* (Stock) are one screen with two names — that confuses. |
| R5 | **Words a beginner knows** | No "transactions", "receivables", "procurement" in menus. Legal words stay on printed papers (a slip still says *Tax Invoice*). Old names keep finding the screen in Search. |
| R6 | **Nothing is hidden** | No "More". A folded section still shows its name, so everything can be found by reading the menu once. Only set-up sections start folded; every section can be folded and the choice is remembered per person. |
| R7 | **Don't make people count** | Entries that are queues show how many wait (a small number on the right), so nobody opens a screen to find it empty. |
| R8 | **The same thing looks the same everywhere** | The Reports menu mirrors the top bar, section for section. Every "…Settings" entry is the last entry of its module. |

**What never changes:** addresses (`/sales/pos` stays `/sales/pos`), routes, rights, and the screens themselves. This plan only moves, renames and groups menu entries.

## 2. Renames: one name, plain words

| Today | Becomes | Why |
|---|---|---|
| Receipts (Sell and Money) | **Money Received** | "Receipts" clashes with *Goods Received* in Buy; cashiers mixed them up. |
| Sales Transactions (Sell) | **Past Sales** | "Transactions" is bank language. The slip itself still says Tax Invoice. |
| Low Stock & Reorder Alerts (Stock) | **What to Order** | Same screen as *What to Order* in Buy (R4). |
| Financial Dashboard (Money) | **Money Today** | Shorter, and it is what the screen shows. |
| Business Overview (Reports) | **Business Today** | Three screens are called Overview/Dashboard today (see below). |
| Overview (My business) | **Branches & Approvals** | Says what is on it; stops the three-overviews confusion. |
| Workshop Work Board (Workshop) | **Work Board** | The word Workshop is already on the top bar. |
| Sales Quotations (Sell) | **Quotations** | The menu is already called Sell. |
| Supplier Product References (Buy) | **Who Supplies What** | Nobody outside purchasing knows "product references". |

The three look-alikes after renaming: **Business Dashboard** (Home — your whole day), **Business Today** (Reports — the figures), **Branches & Approvals** (My business — the owner's control room).

## 3. The menus, before → proposed

Counts per module stay the same unless said; only grouping, order and names change. ✎ = renamed, → = moved.

### Home — keep as it is (6 entries, 2 sections)

Already small and clear. No change.

### Sell — 23 entries: 4 sections → 6 smaller ones

The *Sales* section holds 10 entries today; a beginner reads a wall. Split it along the life of a sale.

| Section | Entries, in working order |
|---|---|
| **Selling** | Point of Sale · Find Parts for a Vehicle |
| **Before the Sale** | Quotations ✎ · Customer Orders · Online Orders · Ordered for Customers |
| **After the Sale** | Past Sales ✎ · Deliveries · Lay-bys · Sales Returns & Refunds |
| **Till & Payments** | Cashier Shifts · Money Received ✎ · End-of-Day Cash-Up · Exchange Deposits |
| **Customers** | Customers · Customer History · Customer Groups · Loyalty Points |
| **Prices & Set-up** (folded) | Price Lists · Price Rules · Discounts & Specials · Selling without Internet · Sales Settings |

A cashier's whole day reads top to bottom: open the shift is in Till & Payments — chronology inside each section; the most-used section first.

### Buy — 18 entries: 3 sections → 5

*Procurement* holds 11 entries today. Split along the buying chain: decide → order → goods come in.

| Section | Entries, in working order |
|---|---|
| **Deciding What to Buy** | Purchase Overview · Purchase Requisitions · What to Order · Compare Prices |
| **Ordering** | Purchase Orders · Order for All Branches · Import Shipments |
| **Goods Coming In** | Goods Received · Purchase Returns · Supplier Credits · Purchase History |
| **Suppliers** | Suppliers · Supplier Contacts · Supplier Performance |
| **Set-up** (folded) | Who Supplies What ✎ · Supplier Prices · What Customers Asked For · Purchasing Settings |

### Stock — 29 entries: 7 sections → 6

| Section | Entries, in working order |
|---|---|
| **Stock Today** | Stock Dashboard · Stock on Hand · What to Order ✎ · Stock Health |
| **Parts Catalogue** | Parts · Find Parts for a Vehicle · Matching Parts · Replaced Part Numbers · Brands · Part Types & Categories |
| **Stock Work** | Stock Movements · Count Stock · Count with a Phone · Adjustments & Corrections · Stock Transfers · Top Up Branches |
| **For the Workshop** | Workshop Parts Requests · Parts Issued & Returned |
| **Tools** | Print Labels · Shelf Locations → · Serial Numbers → · Stock Kits · Pack Kits · Import from Excel |
| **Vehicle Data & Settings** (folded) | Vehicle Makes · Vehicle Models · Engine Codes · Fitting Warnings · Stock Settings |

The two-entry *Warehouse Management* section dissolves into Tools; *Stock Work* runs in the order of a stock clerk's duties.

### Workshop — 30 entries, 7 sections: order already right, names shortened

The workshop menu already follows the life of a car (booking → reception → inspection → quotation → work → quality → handover → records). Keep the structure; shorten names and add queue counts (R7).

| Section | Change |
|---|---|
| Workshop Overview | keep |
| **Cars Coming In** ✎ (was Vehicle Intake & Jobs) | Vehicle Reception · Job Cards · Work Board ✎ |
| Inspection & Quotations | keep; **Pending Customer Approvals** gets a waiting count |
| **Doing the Work** ✎ (was Workshop Execution) | keep entries; **Parts & Materials** gets a waiting count |
| **Done & Collection** ✎ (was Quality & Vehicle Release) | Quality Control · Ready for Collection · Vehicle Handover — each with a count |
| Vehicle Records | keep |
| Workshop Set-up ✎ (folded) | keep entries |

### Money — 33 entries: same 7 sections, beginner names

| Section | Entries |
|---|---|
| **Money Today** ✎ | Money Today ✎ (the dashboard) |
| **Money In — Customers** ✎ | Invoices · Money Received ✎ · Customer Balances & Statements · Credit Notes & Refunds |
| **Money Out — Suppliers** ✎ | Supplier Bills · Supplier Payments · Pay Many Suppliers · Supplier Balances & Statements |
| **Cash & Bank** ✎ | Cashier Shifts · Bank the Takings · Expenses · Bills That Repeat · Petty Cash · Bank Transactions · Owner's Money |
| **Financial Reports** | Income & Expenditure · Balance Sheet · Where the Money Went · By Department · Budget and Real · VAT Return |
| **Accounting** (folded) | Close the Month · For the Accountant · Journals · Ledger Enquiry · Trial Balance · Things We Own · Entries That Repeat |
| **Financial Settings** (folded) | Chart of Accounts · Kinds of Expense · Budget · Money Settings |

In and out stand side by side with mirrored names; everything an accountant-only person needs is in the two folded sections.

### Reports — 29 entries: mirror the top bar (R8)

Sections renamed to the modules' own names, in the top bar's order: **Business · Sell · Buy · Stock · Workshop · Money**. A person who knows the top bar already knows this menu. Entries and order inside each section stay as they are; *Business Overview* becomes **Business Today** ✎.

### My business — 31 entries: 4 sections → 5, the 12-entry tail split

| Section | Entries |
|---|---|
| **Business Profile** | Branches & Approvals ✎ · Business Information · Companies · Branches & Locations · First Steps |
| **People & Access** | Users · Employees · Roles & Permissions · Departments · Sections · Sign-in and Safety |
| **How We Work** ✎ | Business Capabilities · Business Rules · Tax Configuration · Fiscal Receipts · Currencies & Payment Methods · Document Numbering · Slip and Invoice Layout · All Settings |
| **My Data** (folded) | Import from Excel · Backups · My Data · Integrations |
| **System** (folded) | Notifications · Email and SMS · Audit Logs · System Check · Technical Log · My Plan · Licence · Let SparesPro Help |

## 4. Also part of this plan

- **Queue counts (R7).** `ModuleLayout` learns an optional count per entry; used only where a number means "waiting for a person": Pending Approvals and Alerts (Home), Online Orders, Pending Customer Approvals, Parts & Materials, Quality Control, Ready for Collection, Workshop Parts Requests. Counts come with the shared page data, cheap queries only.
- **Old names keep working.** Every rename goes into `config/search_pages.php` as an old name, so Search (`Ctrl+K`) still finds "Receipts" or "Sales Transactions". Page guides and hints change in the same commit.
- **Hints stay.** The one-line hint under the page title is kept for every entry; the handful of entries without one get one (the module map marks them).
- **What stays out of menus on purpose.** The 75 detail screens (one invoice, one job, one part…) are reached by opening a line in a list, never from the menu; *New …* screens stay the button at the top of their list.

## 5. How it was built (2026-12-23)

1. Renames: menu labels and `search_pages` old names (`config/search_pages.php`); page titles and headings follow the menu by themselves (`ModuleLayout`); no guide used an old name.
2. Regrouping: the seven `resources/js/nav/*.js` files; `config/navigation.php` kept in step (`NavigationCoverageTest`).
3. Queue counts: `app/Services/MenuCounts.php`, shared as `navCounts` (`HandleInertiaRequests`), shown by `ModuleLayout`; `MenuCountsTest`.
4. Every menu entry now carries a hint (the sentence under the page title).
5. The [module map](README.md), `module-menus.md` and `navigation-and-layout.md` describe the result.

## 6. Questions for the owner

Built with the plan's first-named choice for each; say the word and any of these flips:

1. **Past Sales** was chosen over keeping *Sales Transactions*. (The printed paper says Tax Invoice either way.)
2. **Money In — Customers / Money Out — Suppliers** was chosen over *Customers Owe Us / We Owe Suppliers*.
3. Queue counts are on everywhere listed in §4, not only in Workshop.
4. Home stayed untouched.
