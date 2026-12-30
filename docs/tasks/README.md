# Tasks Index

The living checklists for building SparesPro. The [implementation plan](../implementation-plan.md) sets the order and the why; each file below holds the what.

| Tasks file | Module | Phase | Link |
|-----------|--------|-------|------|
| 00-foundations.md | System Administration extensions + posting engines + shared UI kit | 0 | [tasks/00-foundations.md](00-foundations.md) |
| 01-inventory.md | Module 1 — Inventory Management | 1 (stock control depth in 2, stock takes in 3) | [tasks/01-inventory.md](01-inventory.md) |
| 02-sales-pos.md | Module 2 — Sales & POS | 3 | [tasks/02-sales-pos.md](02-sales-pos.md) |
| 03-purchasing.md | Module 3 — Purchasing & Procurement | 2 | [tasks/03-purchasing.md](03-purchasing.md) |
| 04-workshop.md | Module 4 — Workshop Management | 5 | [tasks/04-workshop.md](04-workshop.md) |
| 05-customers.md | Module 5 — Customer Management | 3 | [tasks/05-customers.md](05-customers.md) |
| 06-suppliers.md | Module 6 — Supplier Management | 2 | [tasks/06-suppliers.md](06-suppliers.md) |
| 07-finance.md | Module 7 — Finance & Accounts | 4 | [tasks/07-finance.md](07-finance.md) |
| 08-vehicle-reference.md | Module 8 — Vehicle & Parts Reference | 1 (technical bulletins in 6) | [tasks/08-vehicle-reference.md](08-vehicle-reference.md) |
| 09-reports.md | Module 9 — Reports & Analytics | 6 | [tasks/09-reports.md](09-reports.md) |
| 10-system-admin.md | Module 10 — System Administration (extensions) | 0 → 7 (incremental) | [tasks/10-system-admin.md](10-system-admin.md) |
| 11-go-live-hardening.md | Phase 8 — pre-deployment hardening from the [2026-10-20 audit](../audit/2026-10-20-pre-deployment-audit.md) | 8 | [tasks/11-go-live-hardening.md](11-go-live-hardening.md) |
| 12-saas-foundation.md | Phase 9 — SaaS foundation: many businesses, one application (**proposed**) | 9 | [tasks/12-saas-foundation.md](12-saas-foundation.md) |
| 13-business-profile.md | Phase 10 — Business type and feature switches (**proposed**) | 10 | [tasks/13-business-profile.md](13-business-profile.md) |
| 14-platform-console.md | Phase 11 — Platform console: customers, plans, rules, billing (**proposed**) | 11 | [tasks/14-platform-console.md](14-platform-console.md) |
| 15-owners-office.md | Phase 12 — Owner's office and real multi-branch (**proposed**) | 12 | [tasks/15-owners-office.md](15-owners-office.md) |
| 16-money-centre.md | Phase 13 — Money centre: who owes us, whom we owe, expenses (**built 2026-12-22**) | 13 | [tasks/16-money-centre.md](16-money-centre.md) |
| 17-launch-readiness.md | Phase 14 — Launch readiness and selling offline (**built 2026-12-22**, owner's part open) | 14 | [tasks/17-launch-readiness.md](17-launch-readiness.md) |
| 18-service-kits.md | Phase 15 — Service kits and trade basics (**approved**) | 15 | [tasks/18-service-kits.md](18-service-kits.md) |
| 19-workshop-pro.md | Phase 16 — Workshop Pro: booking to follow-up (**approved**) | 16 | [tasks/19-workshop-pro.md](19-workshop-pro.md) |
| 20-selling-add-ons.md | Phase 17 — First ten add-ons + backlog (**approved 2026-12-22, being built**) | 17 | [tasks/20-selling-add-ons.md](20-selling-add-ons.md) |
| 21-enterprise-scale.md | Phase 18 — Many companies, head office, API, speed (**only 18.1 speed approved 2026-12-22**) | 18 | [tasks/21-enterprise-scale.md](21-enterprise-scale.md) |
| 22-clear-screens.md | Clear screens: type, forms and tables on every page | any | [tasks/22-clear-screens.md](22-clear-screens.md) |
| 24-inner-menus.md | Phase 25 — Menus in sections, Workshop from arrival to handover | 25 | [tasks/24-inner-menus.md](24-inner-menus.md) |
| 25-sidebar-restructure.md | Phase 26 — Sidebar in the order of the work, plain names, numbers that wait | 26 | [tasks/25-sidebar-restructure.md](25-sidebar-restructure.md) |
| 26-purchase-requisitions.md | Phase 27 — Purchase requisitions | 27 | [tasks/26-purchase-requisitions.md](26-purchase-requisitions.md) |
| 23-zimbabwe-settings-fiscalisation.md | Phases 19–24 — Settings put right, Zimbabwe, two currencies, ZIMRA (**approved**) | 19–24 | [tasks/23-zimbabwe-settings-fiscalisation.md](23-zimbabwe-settings-fiscalisation.md) |

Each module also carries a **Deferred (Phase 6)** section for items the plan pushes out (promotions, lay-bys, loyalty, requisitions, import shipments, serial/batch, supplier performance, price comparison, technical bulletins, communication log).

## How to use

- Checkbox legend: `[ ]` todo · `[~]` in progress · `[x]` done.
- A task is only `[x]` when **code is written, automated tests pass, AND the feature was functionally exercised** per the [testing strategy](../testing-strategy.md).
- Update the checkbox **in the same commit** as the completed work — the checklist and the code never drift apart.
- A phase is complete when its tasks files show all non-deferred items done.

```
implementation-plan.md   — the WHY and the ORDER
        ▼
tasks/NN-*.md            — the WHAT (these checklists)
        ▼
modules/**/*.md          — the HOW (specs: fields, rules, screens)
        ▼
testing-strategy.md      — the PROOF (tests green + functional pass)
```
