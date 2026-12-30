# Navigation & Layout Model

> Two levels only: **the module bar across the top**, and **the current module's menu on the left**. There are no module pages, no sub-module cards and no sub-module sidebars (all removed 2026-12-22 after staff reported the system was hard to use).

---

## §1 The module bar and Home

Each module is an icon tile and a name, with a thin line between neighbours and a thicker bar between groups: Home, daily work (Sell, Buy, Stock, Workshop), Money and Reports, My business. The open module is a dark folder tab joined to the menu below. Under 1360px the name sits below the icon.

`resources/js/Components/ModuleBar.jsx`, on every signed-in screen: Home, then the modules the user has work in, then search, guide, notifications and log out.

| Module | Key | Holds (joined from) | Opens on |
|--------|-----|---------------------|----------|
| Sell | `sales` | Sales & POS + Customers | Counter sale |
| Buy | `purchasing` | Purchasing + Suppliers | What to order |
| Stock | `inventory` | Inventory + Vehicle Reference | Parts |
| Workshop | `workshop` | Workshop | Workshop Dashboard |
| Money | `finance` | Finance & Accounts | Money received |
| Reports | `reports` | Reports & Analytics | Business today |
| My business | `system-admin` | System Administration (called Settings until Phase 12) | Overview |

- A module opens on the first screen the user may see (`homeRoute` in `resources/js/nav/index.js`; `config/navigation.php` on the server). `/modules/{key}` only redirects there; the old keys `customers`, `suppliers` and `vehicle-reference` still work.
- A module is hidden when the user has none of its screens, or only screens already in another visible menu.
- **Landing after sign-in** is per role (`config/navigation.php` › `landing`), switched by the setting `general.start_on_own_work`. Roles without a landing get Home.
- **Home** (`Pages/Dashboard.jsx`, `HomeService`) shows the role's everyday tasks as large buttons and *Waiting for you*: counts of work the user can act on. Everything is permission-filtered. Home has its own small menu (`nav/home.js`), which is not one of the seven.

## §2 The module menu

`ModuleLayout` renders the module's config from `resources/js/nav/{module}.js`:

```js
export default {
  moduleKey, moduleLabel, moduleIcon,
  action?,   // { label, route }: the button at the top for the most common task
  home?,     // the screen the module opens on (default: the first item)
  sections: [{ title, setup?, items: [{ label, route, icon, hint, match?, bare? }] }],
};
```

Rules:
- **Items stand in sections, named after the work** ([product/17](../product/17-inner-menus.md)): daily work first, set-up (`setup: true`) last and folded. A section can be folded; what the user chose is remembered, and the section of the open screen is always open. There is no *More*.
- **Queue entries show how many wait**: `MenuCounts` (shared as `navCounts`) counts what waits for a person — approvals, alerts, online orders, the workshop queues — and the sidebar shows the number on the entry, only to somebody who may open the screen. The grouping, order and names of 2026-12-23 were decided in [module-map/PLAN.md](module-map/PLAN.md).
- **The menu is identical on every screen of a module**, and holds nothing from outside it. Only a few screens sit in two menus, because two kinds of staff need them: `finance.receipts.index`, `finance.reports.income-statement`, `finance.shifts.index`, `imports.index`, `inventory.reorder.index`, `vehicle-ref.fitment`, `workshop.parts.index`. They keep the menu the user came from.
- **Plain names.** The menu name is the page heading, the breadcrumb and the browser title; `ModuleLayout` writes all of them, so a list page must not add its own `<h1>`. `hint` is the one sentence under the heading. `bare: true` is for screens that draw their own header (the till).
- Create screens are not menu items; they are the button on their list page.
- Active item = the longest matching route-name prefix.
- `NavigationCoverageTest` enforces: menu routes exist, no orphan screens, `config/navigation.php` and `config/search_pages.php` match the menus, and only the agreed screens are in two menus. `RoleHomeTest` opens every menu screen.

---

## Level 3 — Page patterns

Four page archetypes; every screen is one of them (specifics in [screen-designs.md](screen-designs.md)):

| Archetype | Layout | Examples |
|-----------|--------|----------|
| **List** | Header (title + primary action) → filter row → `DataTable` → pagination | Parts, Invoices, Job cards |
| **Form** | Header → card(s) of `FormField`s, 2-col grid → sticky footer (Cancel / Save) | Create part, New customer |
| **Detail** | Header (identity + status badge + actions) → summary strip → tabs | Part detail, Customer profile, Job card |
| **Operational** | Full-width split-pane, keyboard-first, minimal chrome | POS, GRN receiving, Stock take count |

Shared conventions:
- Primary action is one accent button, top-right of the header ("New Part", "Receive Goods").
- Detail tabs load via Inertia partial reloads (`only: [...]`) — switching tabs never refetches the whole page.
- Breadcrumbs always mirror route nesting; the record segment shows the human number (INV-20260922-0042), not the ID.
- Unsaved-changes guard on all Form pages (Inertia `useForm.isDirty` + confirm on navigate).

---

## URL structure

```
/dashboard                          Home
/modules/{key}                      redirect to the module's first screen
/inventory/parts                    list
/inventory/parts/create             form
/inventory/parts/{part}             detail
/inventory/parts/{part}/edit        form
/sales/pos                          operational
/workshop/jobs/{job}                detail (tabs: overview, labour, parts, costing, history)
```

Route names follow `module.resource.action` throughout (Ziggy exposes them to React) — this exact name is also the permission key in `system_routes`.

## Switched-off screens

Menus hold every screen. `can(route)` (`resources/js/lib/can.js`) leaves out what the user may not open **and** what the business has switched off, so nav files need nothing extra. A module with no screens left disappears from the top bar. Gate buttons to other modules with `can()` too.
