# 12. Owner's office — the customer's side: run everything you own (Phase 12)

> Part of the [product plan](README.md). Status: approved and built 2026-12-22; what is still open is unticked in the tasks file. Tasks: [tasks/15-owners-office.md](../tasks/15-owners-office.md).

## 12.1 Purpose

The owner or manager opens one place and runs the whole business: every branch, every person, every rule, the plan they pay for, and what needs their attention. **They never have to call us for ordinary changes.**

## 12.2 What had to be fixed first: branches (fixed 2026-12-22)

Before Phase 12:

- The till always sells from the **main branch** (`PointOfSaleController::activeBranch`). A cashier in branch two would sell branch one's stock.
- Logins have **no branch**. Only the employee record does.
- There is **no automatic branch filter**, although the project rules say there should be.

So the first task here is real multi-branch working:

| Part | Design |
|------|--------|
| `branch_user` | Which branches a person works at, one marked as home |
| **Branch switcher** | In the top bar, only when a person has more than one. The choice is kept for the session |
| `BranchContext` | The one place that answers "which branch now?". Replaces every "main branch" shortcut (nine places) |
| Branch filter | Lists show the current branch by default. "All branches" is a clear choice that needs permission |
| Safety | Opening another branch's document by typing its address is refused without access |
| Managers | A branch manager sees only their branches, in reports too |

Until this is done SparesPro must not be sold to anyone with two branches.

## 12.3 Where it is

**Settings becomes "My business"** for owners and managers. The seven menus stay. Cashiers and mechanics never see it.

1 **Overview** · 2 **Branches** · 3 **People** · 4 **What each role can do** · 5 **Rules** · 6 **What we do** (feature switches) · 7 **My plan** · 8 **Load from Excel** · 9 **System check** · More: Company details · Slip and invoice layout · Alerts · Who changed what · Document numbers · Currencies · My data

Server screens leave this menu, because the platform now does them: technical log, backup tools, mail server settings. The owner sees "Last backup: tonight 01:10 ✓" instead.

## 12.4 Overview — the owner's dashboard

```
┌ All branches ▾   Today ▾ ─────────────────────────────────────────────────┐
│ Sales R 48 200 ▲12%   Profit R 14 900   Cash R 71 300   Owed to us R 86 400│
├ Branches ──────────────────────────────────────────────────────────────────┤
│ Branch     Sales    Profit   Till      Late debtors  Low stock   Staff in  │
│ Bochum     28 100   8 700    ✓ OK      R 12 000      14          5/5       │
│ Senwabarwana 15 300 4 600    R40 short R 19 200 ▲    31 ▲        3/4       │
│ Dendron     4 800   1 600    not closed ▲  —          6          2/2       │
├ Needs you ─────────────────────────────┬ This month ───────────────────────┤
│ • 2 discounts to approve               │ sales against last month, by branch│
│ • Dendron did not cash up yesterday    │                                    │
│ • 5 customers over their limit         │                                    │
└────────────────────────────────────────┴────────────────────────────────────┘
```

Every figure opens its list. It fits a phone, since most owners will look at it there. Pressing a branch shows the same page for that branch. Money figures come from the Money centre ([04](04-money-centre.md)) when Phase 13 is done; until then from the ledger directly.

## 12.5 Branches

- **Add a branch** in one page: name, address, phone, what it does (spares, workshop, both), copy settings from another branch, opening stock now or later, who works there. Creates document numbers, shelves, till and bank account. If the plan is full it shows the price of one more branch before anything is saved.
- **Branch page**: details, people, rules that differ from the business, tills and printers, stock value, sales, things not finished.
- **Close a branch**: refused while it has stock, open jobs, goods on the way, unpaid lay-bys or money in the till. The page lists them with a link to fix each. Closed branches keep their history.
- **Own look**: address, phone and banking per branch already print on documents.

## 12.6 People

- Invite by email, WhatsApp link, or a printed first password for staff without email.
- One page per person: role, branches, last sign-in, what they did, sign out everywhere, switch off.
- **Ready-made roles** (Owner, Manager, Branch manager, Cashier, Buyer, Storeroom, Workshop, Mechanic, Accountant). The owner can copy and change them. A clear yes/no list in plain words replaces hundreds of technical route names: "Can give discounts", "Can see cost prices", "Can correct stock".
- Nobody can give a permission they do not have. The last owner cannot be removed.
- **Who may see cost and profit** is a separate choice, because owners ask for it first.

## 12.7 Rules

One page of plain sentences the owner fills in, built on the existing Business rules:

> A cashier may give up to **[10] %** discount. More needs **[Manager]**.
> Tell me when a till is short by more than **R [50]**.
> Customers who are more than **[60]** days late **[cannot buy on account]**.
> Supplier orders above **R [20 000]** need **[Owner]**.
> Stock corrections above **R [500]** need **[Manager]**.
> Spending above **R [1 000]** needs **[Manager]**.

- Each rule: value, who approves, whole business or one branch, on or off.
- Every change is recorded with before and after.
- Approvals wait on *Needs you*, on the phone too. The person at the till can still have a supervisor sign in on the spot, as now.
- Built as a small registry (`config/business_rules.php`) over `SettingsService`, so a new rule is one entry. Phase 18 adds approvals with several steps on the same base.

## 12.8 My plan

Current plan and price, next payment, branches and users used, invoices to download, how to pay, add-ons with *Try it* and *Add*, change plan with the exact cost shown first, and cancel in the same place with *Download my data*. Cancelling is as easy as joining. Only the owner sees this page.

## 12.9 Set-up steps for a new business

Six steps, any can be skipped and continued later: **your business → what you do → branches → people → your parts, customers and suppliers (Load from Excel) → printers**. Then *Ready to trade*. A progress card stays on Overview until done. The clean starting data must stop containing the pilot shop's name and logo; those stay only in the pilot's own database.

## 12.10 My data

Download everything (Excel files plus full copy), ask for deletion of one person's details (POPIA), see who from SparesPro was let in and when, and *Let SparesPro help*.

## 12.11 One owner, several businesses

An owner or accountant with more than one business gets one sign-in and a *Switch business* list. Data stays in separate databases. Built after launch, unless a pilot customer needs it. Combined figures over several companies are Phase 18.

## 12.12 Tests

`BranchContextTest` (sale, order, job and report use the chosen branch; another branch refused) · `BranchLifecycleTest` (add, limit reached, refuse closing with stock) · `PeopleTest` (cannot give more than you have, last owner protected, branch manager sees own branch) · `BusinessRulesTest` (each rule changes behaviour; audited) · `OwnerOverviewTest` (totals equal the sum of branches and the ledger) · `MyPlanTest` (owner only) · browser pass on phone width.
