# SparesPro as a product — plan (proposed 2026-12-22, SaaS version)

> **Status: Phases 9–17 are built (what is left of them is for the owner or needs a server). All of Phase 18 was approved by the owner on 2026-12-23 and is being built: 18.1 speed and 18.2 companies are done.**
> SparesPro becomes hosted software: many businesses, one application, each business completely separate, sold by monthly plan to small, medium and large customers.

## Read in this order

| # | File | What it answers |
|--:|------|-----------------|
| 1 | [09-roadmap.md](09-roadmap.md) | Phases 9–18, order, exit checks, **decisions needed** |
| 2 | [10-saas-architecture.md](10-saas-architecture.md) | How many businesses share one system safely; what happens when the internet fails |
| 3 | [11-platform-console.md](11-platform-console.md) | **Our side**: customers, plans, rules, billing, support |
| 4 | [12-owners-office.md](12-owners-office.md) | **The customer's side**: branches, people, rules, plan, dashboard |
| 5 | [02-commercial-model.md](02-commercial-model.md) | How it earns: plans, price guesses, channels |
| 6 | [03-business-profile.md](03-business-profile.md) | Spares only, workshop only, or both; feature switches |
| 7 | [04-money-centre.md](04-money-centre.md) | Who owes us, whom we owe, every expense |
| 8 | [05-service-kits.md](05-service-kits.md) | Kits, oil by the litre, deposits, special orders, lost sales |
| 9 | [06-workshop-pro.md](06-workshop-pro.md) | The full workshop, booking to follow-up |
| 10 | [07-add-ons-catalogue.md](07-add-ons-catalogue.md) | 50+ add-ons |
| 11 | [08-enterprise-scale.md](08-enterprise-scale.md) | Launch readiness; what large groups need |
| 12 | [01-market-and-benchmark.md](01-market-and-benchmark.md) | What the best systems do and our gaps |
| 13 | [14-zimbabwe-settings-and-tax.md](14-zimbabwe-settings-and-tax.md) | **Approved, Phases 19–24:** Zimbabwe, who owns each setting, VAT, two currencies |
| 14 | [15-fiscalisation.md](15-fiscalisation.md) | **Approved:** connecting a shop to ZIMRA |
| 15 | [16-settings-register.md](16-settings-register.md) | Every setting: owner, and whether it works |
| 16 | [17-inner-menus.md](17-inner-menus.md) | Menus in sections, and Workshop from arrival to handover |
| 17 | [18-purchase-requisitions.md](18-purchase-requisitions.md) | Asking for parts, approval, and ordering from it |

Tasks: [12 SaaS foundation](../tasks/12-saas-foundation.md) · [13 Business profile](../tasks/13-business-profile.md) · [14 Platform console](../tasks/14-platform-console.md) · [15 Owner's office](../tasks/15-owners-office.md) · [16 Money centre](../tasks/16-money-centre.md) · [17 Launch readiness](../tasks/17-launch-readiness.md) · [18 Service kits](../tasks/18-service-kits.md) · [19 Workshop Pro](../tasks/19-workshop-pro.md) · [20 Add-ons](../tasks/20-selling-add-ons.md) · [21 Enterprise](../tasks/21-enterprise-scale.md)

## The shape

```
PLATFORM (us)          console: businesses · plans · rules · billing · help · health
   │  one application, one central register
   ├── BUSINESS A      own web address · own database · own files · own signing key
   │     ├── Owner's office: branches · people · rules · my plan · overview
   │     ├── Branch 1   Sell · Buy · Stock · Workshop · Money · Reports
   │     └── Branch 2   …
   ├── BUSINESS B      cannot see A in any way
   └── …
```

## Four choices that shape everything

1. **One database per business.** Safest for money data, and almost none of today's business code has to change.
2. **Foundation first.** Kits, workshop and money features are then built once for everybody.
3. **The till keeps selling when the internet drops.** Without this, hosted software is a step backwards for a South African shop.
4. **A late payer is never locked out of selling or of their own records straight away.** Limits grow slowly and clearly.

## Found while planning

- **Branches do not fully work today:** the till always sells from the main branch and logins are not tied to a branch. Fixed at the start of Phase 12; until then do not sell to anyone with two branches.
- A few places would mix customers if we hosted today's code as it is. All fourteen are listed with their fix in [10 §10.6](10-saas-architecture.md).

## Rules that stay

Seven menus · plain English · goods received only against an order · all stock through `StockLedgerService` · all money through `GlPostingService` · posted documents never edited. The "no internet needed" rule changes: see decision D1.

## Honest limits

Prices, competitor details and time sizes are informed guesses, not surveys or promises. Payment-provider and hosting facts must be confirmed with written quotes. Legal points need a lawyer.
