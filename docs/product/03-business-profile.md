# 3. Business profile and feature switches (Phase 10)

> Part of the [product plan](README.md). Status: built 2026-12-22. Tasks: [tasks/13-business-profile.md](../tasks/13-business-profile.md).

## Purpose

One question — **"What does this business do?"** — decides which screens exist for a customer. A spares-only shop never sees a Workshop menu. A workshop-only business does not see a counter-sale flow built for a parts shop. The same switches carry plans and paid add-ons (Phase 11).

## 3.1 The question

Settings › Company › **What this business does** (also the first step of the set-up steps in Phase 12):

| Choice | Meaning | Default switches |
|--------|---------|------------------|
| **Spares shop** | Sells parts over the counter | Workshop off |
| **Spares shop and workshop** | Sells parts and repairs cars | Everything in the plan on |
| **Workshop** | Repairs cars; keeps parts mainly for its own jobs | Counter extras off (lay-bys, loyalty, specials); Sell menu shortened to Quotes, Invoices, Money received |

Each **branch** can differ: one branch has a workshop, another does not (`business.has_workshop` is per-branch with global fallback, like every other setting).

Changing the answer later never deletes anything. Hidden screens come back with their data.

## 3.2 Feature switches

Below the main question, a list of switches in plain words, grouped by menu. Examples:

| Switch (key) | Plain label | Default |
|--------------|-------------|---------|
| `workshop` | We repair cars (job cards) | by business type |
| `workshop.bookings` | We take bookings | on with workshop |
| `workshop.estimates` | Customers approve an estimate first | on with workshop |
| `workshop.storeroom_issues` | A storeman hands the parts to the mechanics | off |
| `workshop.clocking` | Mechanics clock on and off jobs | off |
| `sales.laybys` | We sell on lay-by | on |
| `sales.loyalty` | We give loyalty points | off |
| `sales.deliveries` | We deliver goods | off |
| `sales.kits` | We sell service kits | on |
| `sales.cores` | We charge exchange deposits (batteries, starters) | off |
| `stock.shelves` | We keep parts on our own shelves (stock list, counting, labels, shelves, running low) | on, off for a workshop only |
| `stock.multi_branch` | We move stock between branches | on when more than one branch |
| `stock.serials` | We track serial numbers | off |
| `buy.imports` | We import from other countries | off |
| `money.vat` | We are registered for VAT | on |
| `money.petty_cash` | We keep petty cash | on |
| `money.full_books` | Show accountant screens (journals, trial balance, chart of accounts) | on |

`money.vat` off matters for very small shops: no VAT lines on documents, "Invoice" instead of "Tax Invoice", VAT return hidden. The VAT rate setting already exists; this switch gates its use.

> **As built:** `config/features.php` holds the switches for screens that exist today. Each later phase adds its own (bookings, estimates, clocking, kits, exchange deposits, petty cash). `sales.counter`, `sales.orders`, `sales.specials` and `workshop.warranty` were added so the workshop-only menu can be short. A business that already used deliveries, loyalty, imports, serial numbers or stock moves keeps them on. A switched-off screen answers with status 403 and its own page.

## 3.3 Design

Which plan includes which feature lives in the **central database**, not in this file, so it can change without a release. The business type and switches live in each **business database**.

**Registry** — `config/features.php`. One entry per switch:

```php
'workshop.bookings' => [
    'label'    => 'We take bookings',
    'group'    => 'Workshop',
    'requires' => ['workshop'],            // parent switches
    'default'  => ['spares' => false, 'both' => true, 'workshop' => true],
    'routes'   => ['workshop.bookings.*'], // route-name patterns it owns
    'per_branch' => true,
],
```

**Service** — `App\Services\FeatureService`
- `enabled(string $key, ?Branch $branch = null): bool` — the plan allows it (`EntitlementService`, Phase 11; allow-all until then) → parent switches on → stored value (branch, then global) → default for the business type.
- `forRoute(string $routeName): ?string` — which switch owns a route (longest pattern wins).
- `all(?Branch $branch): array` — shared to the front end as `features`.
- Values stored through `SettingsService` under `feature.{key}`; no new table.

**Enforcement, three layers**
1. `EnsureFeatureEnabled` middleware in the `web` group, after `EnforceRoutePermission`: a route whose switch is off returns the **"This is switched off"** page with a link to Settings for those who may change it. Existing documents stay readable (`*.show`, `*.print` are exempt) so old job cards still open after a workshop is switched off.
2. Front end: `resources/js/lib/can.js` gains `has(feature)`; `ModuleLayout`, the top bar, Home task buttons, the command palette and `EntityLink` hide what is off. A whole top-bar module disappears when all its items are off.
3. Services that cross features check the switch (for example the till does not offer kits when `sales.kits` is off).

**Roles** — `RolePermissionSeeder` is unchanged. A permission to a switched-off screen simply has no effect.

**Navigation** — each item in `resources/js/nav/*.js` and `config/navigation.php` may carry `feature: 'key'`. `NavigationCoverageTest` gains: every route pattern in `config/features.php` matches at least one route, and no route is owned by two switches.

**Audit** — every switch change is written through `AuditLogService` (who, when, before, after).

## 3.4 Screens

- **Settings › Company › What this business does** — the three big choices as cards, then the switch list. One primary button: *Save*. A side note explains that nothing is deleted.
- **"This is switched off" page** — plain sentence, a *Back* button, and *Open settings* for permitted users.

## 3.5 Rules

1. Switching a feature off is refused while it has unfinished work that would be stranded: open job cards (workshop), lay-bys not paid up, transfers on the way. The message lists them with links.
2. Money already recorded is never hidden: reports and the books always include it.
3. The health check "features and plan agree" (Phase 11) fails if a switch is on that the plan does not allow.

## 3.6 Edge cases

- Workshop off at one branch, on at another: a user who changes active branch sees the menu change. Home explains nothing; the menu is simply right for the branch.
- A job card exists at a branch where the workshop was later switched off: it opens read-only with a note.
- `money.vat` switched on mid-year: applies from that date; earlier documents keep what they showed.

## 3.7 Tests

`FeatureSwitchTest`: defaults per business type; per-branch override; parent off turns children off; switched-off route shows the page (not a 403); show/print still open; refuse switch-off with open job cards; nav and palette lists exclude switched-off screens; audit entry written.
