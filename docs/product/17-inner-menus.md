# 17. Inner menus and the Workshop from booking to handover

> Ordered by the owner on 2026-12-23. **The top bar does not change.** Each module's left menu is grouped; the Workshop follows the life of a job. Tasks: [tasks/24](../tasks/24-inner-menus.md).

## 17.1 Rules
- A menu is a list of **sections** (`resources/js/nav/*.js`): daily work first, set-up last. A section can be folded; `setup: true` starts folded. There is no "More".
- Labels are the owner's words of 2026-12-23. The old names still find the screen in Search (`config/search_pages.php`).
- One screen has one place. Only screens that two kinds of staff need every day are in two menus; `NavigationCoverageTest` holds the list.
- Create screens stay the button at the top. Tabs of a job are not menu entries.
- Switches (`config/features.php`) and permissions hide entries, then empty sections, then the module.

## 17.2 Before and after

| Menu | Before | After |
|---|---|---|
| Home | no menu | Overview (Dashboard, Activity Feed, Notifications) · Monitoring (Pending Approvals, Alerts, Outstanding Actions). Approvals and Alerts moved here from My business |
| Sell | 13 in a row + 9 under More | Sales · Till and Payments · Customers · Pricing and Setup |
| Buy | 9 + 7 under More | Procurement · Suppliers · Purchasing Management. Supplier invoices and payments moved to Money |
| Stock | 11 + 12 under More | Stock Overview · Parts Catalogue · Inventory Operations · Warehouse · Workshop Stock Fulfilment · Stock Tools · Vehicle Data · Setup |
| Workshop | 8 + 2 under More | Overview · Vehicle Intake and Jobs · Inspection and Quotations · Workshop Execution · Quality and Vehicle Release · Vehicle Records · Workshop Configuration |
| Money | 12 + 17 under More | Overview · Sales and Receivables · Purchases and Payables · Cash Management · Financial Management · Accounting |
| Reports | 8 + 1 under More | Business · Sales · Purchasing · Inventory · Workshop · Financial |
| My business | 13 + 20 under More | Business Profile · People and Access · Business Configuration · Data · System Management |

## 17.3 Entries that were asked for and share one screen
- *Stock Adjustments* and *Stock Corrections*: one document, one screen.
- *Part Types* and *Categories*: the same list.
- *Warehouses / Stores*: a store is a branch here (stock is kept per branch), so it stays under My business › Branches. Shelves are under Warehouse.
- *Parts Issuing* is done on *Workshop Parts Requests*; *Parts Issued and Returned* is the record.
- *Sales Transactions* and *Sales History*: one screen in Sell; the report is in Reports.
- *My Tasks* and *Outstanding Actions*: the system keeps work per role, not tasks per person, so there is one list.
- Module settings are in their own module; My business has *All Settings* with everything.
- *Customer Accounts, Balances, Statements*: Customer Balances holds all three. The same for suppliers.

## 17.4 New in the Workshop
| Entry | What it is |
|---|---|
| Workshop Dashboard, Activity | figures and what happened, from `job_card_events` |
| Vehicle Reception | cars expected today and cars that just came; *Book in a car* |
| Inspections & Diagnosis | `job_inspections` from own templates; a finding becomes work on the quotation (`EstimateService`) |
| Quotations & Estimates, Pending Customer Approvals | all estimates. A sent one that changes gets a new `revision`; the answer belongs to that revision |
| Technician Schedule, Assignments | who does what on which day; mechanic and bay per job, mechanic per task |
| External Services, Providers | outside work of all jobs. A provider is an ordinary **supplier** with a mark, never a second list |
| Quality Control, Ready for Collection, Vehicle Handover | queues. Handover works also when checklists are off |
| Service History, Comebacks | visits of all cars; jobs that put an earlier job right |
| Service Catalogue | own categories and services; a service puts its labour, package and inspection on the job in one go |
| Service Packages | the kits that have labour in them; the kits themselves are kept once (`kits`) |
| Workshop Bays | `workshop_bays`, chosen on the job |

Not a second purchasing system (staff can also write a requisition, in the same list: [18](18-purchase-requisitions.md)): a part a job misses is a **Purchase Requisition** by itself (`job_card_parts.status = wanted`). *What to order* makes the order; approval is the rule for supplier orders (10.15); goods come in only against the order.

## 17.5 The job card
Twelve tabs, the open one in the address (`?tab=parts`), so a queue can open the right one. The next step stays above the tabs.
