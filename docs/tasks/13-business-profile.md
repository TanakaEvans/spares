# Tasks — Phase 10: Business profile and feature switches

> Legend: `[ ]` todo · `[~]` in progress · `[x]` done — a task is only `[x]` when code is written, automated tests pass, AND the feature was functionally exercised per [testing-strategy.md](../testing-strategy.md).
>
> **Status: PROPOSED — not approved to start.** Spec: [product/03-business-profile.md](../product/03-business-profile.md). Order below = execution order.

---

## 10.0 Before starting
- [x] Owner approves Phase 10 and decision D4 in [product/09-roadmap.md](../product/09-roadmap.md) — done 2026-12-22
- [x] Phase 9 finished (or run with tenancy off if the owner puts this first) — done 2026-12-22

## 10.1 Registry and service
### Backend
- [x] `config/features.php` — every switch in spec §3.2 with label, group, requires, defaults per business type, route patterns, per-branch flag — done 2026-12-22
- [x] Setting `business.type` (`spares|both|workshop`, global). A branch without a workshop is `feature.workshop` at that branch, so there is no separate `business.has_workshop`; in `config/settings_registry.php` — done 2026-12-22
- [x] `App\Services\FeatureService` — `enabled()`, `forRoute()`, `all()`; values stored through `SettingsService` as `feature.{key}` — done 2026-12-22
- [x] Share `features` to the front end in `HandleInertiaRequests` — done 2026-12-22
- [x] Audit every switch change through `AuditLogService` — done 2026-12-22
### Tests
- [x] `FeatureSwitchTest`: defaults per business type; branch override beats global; parent off turns children off; unknown key is off — done 2026-12-22

## 10.2 Enforcement
### Backend
- [x] `EnsureFeatureEnabled` middleware in the `web` group after `EnforceRoutePermission`; `*.show` and `*.print` exempt so old documents stay readable — done 2026-12-22
- [x] "This is switched off" Inertia page with *Back* and *Open settings* (only for users who may change it) — done 2026-12-22
- [x] Refuse switching off a feature with unfinished work (open job cards, unpaid lay-bys, transfers on the way); message lists them with links — done 2026-12-22
- [x] Services that cross features check the switch (VAT in `PricingService::vatRate()`; kits, deposits and estimates check theirs when those phases build them) — done 2026-12-22
### Frontend
- [x] `has(feature)` in `resources/js/lib/can.js` — done 2026-12-22
- [x] Menus need no `feature:` key: the server shares the switched-off route names and `can()` leaves them out;; top-bar module hidden when all its items are off — done 2026-12-22
- [x] Home task buttons, *Waiting for you*, command palette and `EntityLink` respect switches — done 2026-12-22
### Tests
- [x] Switched-off route returns the page (not 403); show and print still open; refuse switch-off with open job cards — done 2026-12-22
- [x] `NavigationCoverageTest`: every pattern in `config/features.php` matches a route; no route owned by two switches; menus and palette exclude switched-off screens — done 2026-12-22

## 10.3 Screen
- [x] Settings › **What we do** (moves to My business in Phase 12): three choice cards, then the switch list grouped by menu; one primary *Save*; `UnsavedChanges` — done 2026-12-22
- [x] Workshop-only shape of the Sell menu (Quotes, Invoices, Money received, Customers) — done 2026-12-22
- [x] `money.vat` off: no VAT lines, "Invoice" not "Tax Invoice" on prints, VAT return hidden — done 2026-12-22
- [x] Page guide `admin.business-profile.md`; menu, `config/navigation.php` and `config/search_pages.php` entries; SystemRoute seed + role grants (Admin, Manager) — done 2026-12-22

## 10.4 Docs
- [x] `docs/configuration-centre.md`: feature switches section — done 2026-12-22
- [x] `docs/design/navigation-and-layout.md`: the `feature` key on menu items — done 2026-12-22
- [x] Glossary: *feature switch*, *business type* — done 2026-12-22
- [x] AGENTS.md current-state entry — done 2026-12-22

## 10.5 Functional pass
- [ ] Fresh throwaway install as *Spares shop*: no Workshop on the bar, `/workshop/jobs` shows the switched-off page (covered by `FeatureSwitchTest`; still to be looked at on screen)
- [ ] Switch to *Spares shop and workshop*: menu returns, earlier job cards still there (covered by `FeatureSwitchTest`; still to be looked at on screen)
- [~] One branch with workshop, one without: the menu follows the branch (tests: `BranchLifecycleTest`, `FeatureSwitchTest`); not walked on screen
- [x] System check green; full suite green — done 2026-12-22
