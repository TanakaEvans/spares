# 9. Roadmap — Phases 9 to 18

> Part of the [product plan](README.md). Status: **Phase 9 and decisions D1, D6, D9, D11, D12 approved 2026-12-22; Phases 10–18 proposed.** Rewritten 2026-12-22: SparesPro becomes hosted software for many businesses (SaaS). Continues [implementation-plan.md](../implementation-plan.md) after Phase 8.

## 9.1 Order and why

| Phase | Name | Spec | Tasks | Size | Why here |
|------:|------|------|-------|:----:|----------|
| **9** | **SaaS foundation** | [10](10-saas-architecture.md) | [12](../tasks/12-saas-foundation.md) | L | Everything after it is built once, for many businesses |
| 10 | Business profile and feature switches | [03](03-business-profile.md) | [13](../tasks/13-business-profile.md) | S | Plans are made of switches |
| **11** | **Platform console, plans, billing** | [11](11-platform-console.md) | [14](../tasks/14-platform-console.md) | L | How we sign up, charge and look after customers |
| **12** | **Owner's office and real multi-branch** | [12](12-owners-office.md) | [15](../tasks/15-owners-office.md) | L | Customers run themselves; fixes the main-branch-only till |
| 13 | Money centre | [04](04-money-centre.md) | [16](../tasks/16-money-centre.md) | L | The reason a small shop buys |
| **14** | **Launch readiness and selling offline** | [08 A](08-enterprise-scale.md), [10 §10.10](10-saas-architecture.md) | [17](../tasks/17-launch-readiness.md) | L | **First paying customers at the end of this phase** |
| 15 | Service kits and trade basics | [05](05-service-kits.md) | [18](../tasks/18-service-kits.md) | M | Bigger sales at the counter |
| 16 | Workshop Pro | [06](06-workshop-pro.md) | [19](../tasks/19-workshop-pro.md) | L | Opens the workshop market; uses kits |
| 17 | Selling add-ons | [07](07-add-ons-catalogue.md) | [20](../tasks/20-selling-add-ons.md) | M each | Paid extras, in the order customers ask |
| 18 | Enterprise scale | [08 B](08-enterprise-scale.md) | [21](../tasks/21-enterprise-scale.md) | XL | Against a signed order |

Bold = new or rewritten for SaaS. S = days, M = 1–2 weeks, L = 3–5 weeks, XL = months: working effort, not promises.

```
9 Foundation → 10 Switches → 11 Console + billing ┐
                    └──────→ 12 Owner's office ───┴→ 13 Money → 14 Launch ★ → 15 Kits → 16 Workshop → 17 / 18
```

**Why launch before kits and Workshop Pro?** The job cards we have already work. Real customers paying from Phase 14 tell us what to build next and help pay for it. If the first customers are workshops, swap: do Phase 16 before 14 (decision D4).

**Earning before launch.** The pilot shop and one or two friendly shops can be charged by hand (bank transfer, invoice) from the end of Phase 12. That tests the price early.

## 9.2 How each phase is run

As in [AGENTS.md](../../AGENTS.md): owner approves → mark `[~]` → spec → code → tests → full suite → browser pass on a throwaway database → guide and docs → `[x]`. From Phase 9 on, two more for every feature: it passes `TenancyIsolationTest`, and it works with tenancy on and off.

## 9.3 Exit checks

| Phase | Done when |
|------:|-----------|
| 9 | Two businesses run side by side and the isolation test finds nothing shared on any route; a new business is created in under two minutes without hands; one business is restored without touching another; the pilot's figures match to the cent after the move |
| 10 | *Spares shop* shows no Workshop and blocks its screens; switching back loses nothing |
| 11 | A stranger signs up, tries, pays and upgrades with no help from us; a late shop can still sell; a price change does not touch existing customers; support cannot enter without permission |
| 12 | From a phone an owner adds a branch, invites a cashier and sets a rule; the cashier's sale moves only that branch's stock; a branch manager cannot see another branch |
| 13 | The five money questions are answered on one page; creditors and till checks green |
| 14 | A full trading day with the cable pulled loses and doubles nothing; three to five businesses have paid for a month; outside security test passed |
| 15 | A Good/Better/Best kit sells at the till and on a job in one step; drum oil sells by the half-litre at the right cost; deposits, special orders and lost sales work |
| 16 | One car goes from booking to follow-up through all ten steps; with switches off the workshop behaves as today |
| 17 | Each add-on: bought in *My plan*, usable at once, invisible when off |
| 18 | Two companies with separate VAT in one business; group reports combine; load targets met; an outside system posts an order through the API |

## 9.4 Decisions the owner must make

**Needed before Phase 9**

| # | Decision | Recommended | Why it matters |
|--:|----------|-------------|----------------|
| **D1** | Today's rule: "no paid outside services, trading never needs the internet". New wording: **"SparesPro is hosted. The till keeps selling when the internet drops. Outside services are allowed; the ones a shop pays for are optional."** | Accept | SaaS cannot be built under the old rule |
| **D6** | One database per business | Accept | A shared database risks showing one shop another's debtors |
| **D9** | Code under git first | Accept | No undo today; a hosted product cannot be run without it |
| **D11** | Hosted is the main product; in-shop is an option for poor internet | Accept | Keeps one code base and one focus |
| **D12** | Build the foundation before new features | Accept | Moving finished features later costs more and risks mixing data |

**Can wait**

| # | Decision | Recommended | When |
|--:|----------|-------------|------|
| D2 | Kits as lists first; packed kits optional | Accept | Phase 15 |
| D3 | WhatsApp links free; SMS as a paid extra | Accept | Phase 13 |
| D4 | Order in §9.1, or Workshop Pro before launch | As in §9.1 | After Phase 12 |
| D5 | Mechanics use a shared tablet with a 4-digit PIN | Accept | Phase 16 |
| D7 | Plans and prices | Test with real shops | Before Phase 14 |
| D8 | Money features in every plan | Accept | Phase 11 |
| D10 | Who owns the code; pilot shop's agreement | Get legal advice **now** | Before the second customer |
| D13 | Payment provider | Quotes and one live test; transfer from day one | Phase 11 |
| D14 | Hosting company, in South Africa if possible | Compare two or three on price and support | Phase 9.9 |
| D15 | Trial: 14 days, no card needed | Accept | Phase 11 |

## 9.5 Risks to the plan

| Risk | Answer |
|------|--------|
| One business sees another's data | Separate databases and database users; isolation test on every route, every release |
| Internet or power fails at the counter | Offline till in Phase 14, before open sale; in-shop option |
| Offline selling is hard to get right | Design review first; cash and card only; one-day cable test |
| Many databases become slow to update | Waves; template copy; measured limit; more servers |
| Months of building before income | Charge friendly shops by hand after Phase 12; launch before kits and Workshop Pro |
| The pilot shop is disturbed | It stays on today's version until its owner signs off |
| Phases 9–14 are a lot for one person | Finish each phase fully; hire or partner for hosting and support before open sign-up |
| Building what nobody pays for | From Phase 15, customers choose the order |

## 9.6 Not in this plan

Payroll (connect to a payroll package) · a separate phone app (the screens fit a phone and can be installed) · our own card processing · other screen languages (decided: English) · receiving goods without an order (decided: no).
