# Tasks — Phase 12: Owner's office and real multi-branch

> Legend: `[ ]` todo · `[~]` in progress · `[x]` done — a task is only `[x]` when code is written, automated tests pass, AND the feature was functionally exercised per [testing-strategy.md](../testing-strategy.md).
>
> **Status: approved and built 2026-12-22.** Open lines below are not built. Spec: [product/12-owners-office.md](../product/12-owners-office.md).

---

## 12.1 Real multi-branch
- [x] `branch_user` (home branch flag); existing logins get the main branch, or their employee record's branch — done 2026-12-22
- [x] `BranchContext` and the branch switcher in the top bar — done 2026-12-22
- [x] Replace every "main branch" shortcut (nine places) beginning with the till — done 2026-12-22
- [x] Current-branch filter on every transaction list; "all branches" by permission — done 2026-12-22
- [x] Refuse another branch's document by address; branch managers limited in reports too — done 2026-12-22
- [~] Held sales, drafts and label batches follow the branch (the till's basket and held sales do; other drafts not checked)
- [x] Tests: `BranchContextTest` over sale, order, receipt, job, count, reports — done 2026-12-22

## 12.2 "My business" menu
- [x] Reorganise Settings per spec §12.3; remove server screens; "Last backup" line instead — done 2026-12-22
- [x] Navigation, search pages, permissions, guides — done 2026-12-22

## 12.3 Overview
- [x] `OwnerOverviewService`: sales, profit, money in, debtors, low stock, people signed in, per branch and total — done 2026-12-22
- [ ] Till state on Overview (needs till sessions, Phase 13)
- [x] *Needs you* list with approve and decline — done 2026-12-22
- [x] Phone layout first — done 2026-12-22
- [x] Tests: `OwnerOverviewTest` — totals equal branches and ledger — done 2026-12-22

## 12.4 Branches
- [x] Add a branch in one page; copy settings; a full plan is said before anything is typed, with a link to the prices — done 2026-12-22
- [x] Branch page; close a branch with the list of blockers — done 2026-12-22
- [x] Tests: `BranchLifecycleTest` — done 2026-12-22

## 12.5 People and roles
- [x] Invite by email, link or printed first password; person page; sign out everywhere — done 2026-12-22
- [x] Permission groups in plain words over the route list; copy and edit roles; new Owner, Branch manager and Mechanic roles — done 2026-12-22
- [x] "Can see cost and profit" enforced in screens, exports and prints — done 2026-12-22
- [x] Cannot give more than you have; last owner protected — done 2026-12-22
- [x] Two-step login: anybody may switch it on under *My sign-in*; recovery codes; *Phone lost* on the person's page; a one-time link still asks for the code; `TwoStepLoginTest` — done 2026-12-22
- [x] Tests: `PeopleTest` — done 2026-12-22

## 12.6 Rules
- [x] `config/business_rules.php` over `SettingsService`; one page of sentences; per branch — done 2026-12-22
- [x] First set: discount, low price, refund, late customers, supplier order, over-receipt, stock correction, mark-up, quote days — done 2026-12-22
- [ ] Till short, spending (Phase 13) and price change
- [x] Approval requests on *Needs you*; on-the-spot supervisor sign-in kept — done 2026-12-22
- [x] Tests: `BusinessRulesTest` — done 2026-12-22

## 12.7 My plan
- [x] Plan, usage, invoices, how to pay, add-ons, change plan with exact cost, cancel, owner only — done 2026-12-22
- [x] Tests: `BillingTest` (no separate `MyPlanTest`) — done 2026-12-22

## 12.8 Set-up steps and My data
- [x] Six steps, resumable; progress card; *Ready to trade* — done 2026-12-22
- [x] Download everything; remove one person's details; support access history — done 2026-12-22
- [x] Tests: `MyDataTest` (the download opens and is complete) — done 2026-12-22
- [x] Test: blank business to first sale through the six steps: `FirstSaleTest`. It found that *Load from Excel* took the cost as the selling price when a sheet had no "excl VAT" selling column; each column now serves one field only — done 2026-12-22

## 12.9 Functional pass
- [~] Owner adds a branch, invites a cashier; a cashier sells below the lowest price with a supervisor's yes; the owner approves a large order on a phone-size screen (all in a browser on MariaDB 2026-12-22). Not walked: selling in the second branch (covered by `BranchContextTest`), a real phone
- [x] Branch manager cannot see the other branch anywhere: `BranchContextTest` opens every screen — done 2026-12-22
- [ ] Discount above the rule approved from the phone (today: the supervisor signs in at the till)
- [x] Full suite green, both ways — done 2026-12-22
