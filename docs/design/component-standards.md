# Component Standards (buttons, modals, theme — the systematic rules)

> Exact, non-negotiable specs for every recurring UI element. [design-system.md](design-system.md) defines the tokens; this file defines **how each component uses them**. If two screens render the same element differently, one of them is a bug.

---

## 1. Theme — one source of truth

- All colours come from the token set in [design-system.md](design-system.md), exposed as Tailwind theme extensions (`@theme` in `resources/css/app.css`). **Raw hex values in JSX/Blade are forbidden** — reviewers grep for `#[0-9A-Fa-f]{6}` in components.
- Semantic status colours map through `<StatusBadge>`'s single map — no ad-hoc `bg-green-…` for statuses outside it.
- Dark sidebar + light content is the app's identity; no per-module colour schemes, no per-screen accent changes. One exception, asked for by the owner: each module's icon tile on the top bar has its own colour (`ICON_COLOUR` in `ModuleBar.jsx`).

### 1a. Sidebar theme — follows the main layout, everywhere

**Rule: there is exactly ONE sidebar theme — the main layout's (`bg-slate-900` dark navy, as in the existing `AdminLayout`).** Every module sidebar inherits it automatically because:

- Sidebar chrome (colours, spacing, active/hover states, section labels, collapse behaviour, the More group) is implemented **once** in the shared `ModuleLayout` sidebar component.
- Module `nav.js` configs supply **content only** (labels, routes, icons, hints) — they cannot pass classes, colours, or style props. The config schema has no styling fields, by design.
- Exact sidebar spec: `w-64 bg-slate-900`, below the `h-14 bg-orange-700` module bar; items `text-base min-h-10 rounded-lg`, white on dark; active item `bg-white text-slate-900` with an orange icon; every item shows its own icon, never a number.
- The existing `FinanceSidebar.jsx` is **deprecated**: its content migrates to a `nav.js` config rendered by the shared component ([tasks/00-foundations.md](../tasks/00-foundations.md) 0.6 covers the shared sidebar; the migration is a Phase 4 finance task).

## 2. Buttons

| Variant | Use | Style | Per page |
|---------|-----|-------|----------|
| `primary` | THE main action (Save, Post, Pay) | Accent bg, white text | **Max one visible per view/dialog** |
| `secondary` | Alternative actions (Save & New, Print) | White bg, border, text colour |  |
| `ghost` | Low-emphasis (Cancel, row actions) | No bg/border until hover |  |
| `destructive` | True destruction (Void, Delete draft) | Red bg — never for Post/Save | Only inside a ConfirmDialog flow |
| `link` | Inline navigation styled as text | Accent text underline-on-hover |  |

Rules:
1. Sizes: `sm` (tables/toolbars), `md` (default), `lg` (POS/touch, min 40px). Never mix sizes in one button row.
2. Labels are verbs naming the outcome ("Post & Print Receipt") — see [ui-rules.md](ui-rules.md) §11. Icon-only buttons require a tooltip + `aria-label`.
3. Placement: primary right-most in footers and top-right in page headers; Cancel/ghost to its left. Same order everywhere.
4. Busy state: on submit, the clicked button disables, shows spinner + progressive label ("Posting…"); sibling buttons disable too. Built into the shared `<Button>` via `processing` prop — never hand-rolled.
5. Buttons are Inter Medium 500, `py-2.5`, about 42px so they line up with boxes. A disabled button turns grey but stays readable.
6. Disabled buttons always carry a `title` explaining why (UI-4).

## 3. Modals & dialogs (Radix `Dialog` only)

| Type | Size | Use | Dismissable by overlay-click/Esc? |
|------|------|-----|-----------------------------------|
| `confirm` | sm (28rem) | Irreversible actions — via shared `<ConfirmDialog>` | Esc = Cancel; overlay-click = Cancel |
| `form` | md (36rem) / lg (48rem) | Quick create/edit without leaving context (add contact, add line) | Esc asks if dirty; overlay-click disabled when dirty |
| `picker` | md | Entity selection with search (advanced part picker, allocation) | Yes |
| `tender` | lg | POS payment | Esc = back to cart; never loses cart |

Rules:
1. **Max one modal open** — no stacking, ever. A flow needing a second layer is redesigned (inline drawer/step).
2. Title = the action ("Void invoice INV-…?"), body = consequence, footer = ghost Cancel (focused for destructive) + one primary.
3. Anything longer than a form modal (multi-section, tabs) is a **page**, not a modal.
4. Focus is trapped (Radix default); on close, focus returns to the trigger; first field auto-focused in form modals.
5. Full-page complex creation never happens in a modal — Form archetype pages exist for that.

## 4. Toasts & banners

- Toasts (flash results): top-right, max 3 stacked, success auto-dismiss 5s, errors persist with ✕; always `role="alert"`; text pattern "Posted INV-… — $94.88", optional single action link ("View").
- Banners (persistent state): full-width strip under the page header for ongoing conditions (offline queue, missing exchange rate, stock-take freeze, scope-authorisation needed). Colour by semantic token; never auto-dismiss; always say the resolving action.
- Never use a toast for something requiring action (that's a banner or dialog); never a banner for a one-off result.

## 5. Tables (`<DataTable>` contract)

- **The look of every table comes from `resources/css/controls.css`**, for `<DataTable>` and plain `<table>` alike: tinted header band, 44px rows, light banding, orange tint under the mouse, numbers and codes never broken over two lines. Header words are in normal case, never capitals.
- Column order convention: identity (number/name, linked per UI-13) → descriptive → status (`StatusBadge`) → numerics right-aligned `tabular-nums` → dates → row-actions `⋯` menu (ghost, right-most).
- Row click opens the record (whole row is a link target); row-actions menu holds everything else — max 6 items, destructive last and separated.
- Header sort indicators, sticky header on long tables, 25/page footer pagination showing "1–25 of 312".
- Empty/filtered-empty states per [ui-rules.md](ui-rules.md) §6; loading = skeleton rows matching column layout.

### 5a. The list-toolbar contract (every list screen)

One shared contract, not per-page inventions:

- **Backend:** `app/Http/Controllers/Concerns/ListQuery.php`. Each index builds its query through `listApply($query, $request, [...])` declaring `searchable` (columns or `relation.column`), `sortable` (request-key → column whitelist — unknown keys fall back to `defaultSort`, never reach SQL), optional `dateColumn` (honours `date_from`/`date_to`), and `defaultSort`. The same query method feeds `->paginate()->withQueryString()` for the grid AND the `*.export` route, so the export is always the filtered list — capped at 5 000 rows. Filters echo to the page via `listFilters($request, [screen keys])` (`search`, `sort`, `dir`, `date_from`, `date_to` + the page's own params).
- **Export:** `ListExport::respond($request, filename, title, headers, rows)` — `?format=pdf` renders the branded `print.list` PDF via `DocumentPdfService`; anything else streams `CsvExport` (UTF-8 BOM, Excel-safe). Every export route is `{prefix}/export` registered before the `{model}` wildcard.
- **Frontend:** `useListFilter(routeName, filters)` from `lib/listFilters.js` merges params and re-requests preserving state (empty values drop off the URL); `nextSort` cycles a column asc → desc → default. `<ListToolbar filters onFilter searchPlaceholder dateRange exportRoute>` renders search + date range + CSV/PDF anchors; the page's own pills/selects go in the children slot. Sortable headers: add `sortable: 'key'` (the server's whitelist key) to the `DataTable` column and pass `sorting={{ filters, onFilter: filter }}`.
- Adding a new list screen = the trait config + `export()` rows + `<ListToolbar>` — no new filter code.

## 6. Forms

- **The look of every box comes from `resources/css/controls.css`**: 42px high (40px in a table row), 8px corners, 3:1 border, orange border and soft ring on focus, red border when `<FormField error>` is set, one drop-down arrow. Write a plain `<input>`, `<select>` or `<textarea>` with `w-full rounded-lg border border-slate-300 px-3 text-sm`; add no height, focus or placeholder classes. A box drawn inside another box takes `border-0`, and the outer one takes `data-box` to show the focus.
- Every control wrapped in `<FormField>` (label, required `*`, error slot) — bare inputs fail review.
- Grid: `grid-cols-2 gap-4` desktop, single column < md; full-width for textareas/tables; related fields grouped in cards with `text-lg` section headings.
- Drop-downs: always `<Select>` from `Components/Select.jsx`, written like a plain `<select>` with `<option>`s. It always opens with a box to search in (asked for by the owner); `LiveSearchTest` refuses a plain `<select>`. It only knows the choices the page was given, so customers and parts, which can be thousands, are looked up on the server (`CustomerSearch`, `PartLinePicker`), never cut off with a `limit()`.
- Lists that are on the page as a whole: `DataTable` without pages adds its own search from 11 rows on; each shows 25 rows with page buttons (the search looks at all of them); put `<FindRows>` around any other `<table>` or `<ul>`. Rows that do not fit are hidden, not removed: what was typed or ticked in them is still sent.
- Dates via one shared date input honouring the configured format; money via `MoneyInput` (right-aligned, 2dp on blur); percentages suffixed `%`.
- Footer: sticky on long forms — ghost Cancel + primary Save (+ optional secondary Save & New). Dirty-guard per UI-4.

## 7. Icons, badges, empty states

- Icons: Lucide only, `size-4` inline / `size-5` nav / `size-8` empty-state; always accompanied by text except in the row-actions trigger and top-bar (tooltipped).
- `StatusBadge`: rounded-full, `text-xs font-medium px-2 py-0.5` — the only way a status renders.
- Count badges (sidebar, tabs): `ml-auto`, muted bg, switch to accent when > 0 requires attention.

### 7a. Guidance components (staff new to computers)

- `<NextStep main others done>`: first thing on every document page. One sentence and one primary button for what happens next; the page has no other primary button.
- `<MoreFields label fields errors>`: folds away fields most people skip. Opens by itself when one of its fields has an error.
- `<UnsavedChanges when>`: on every full-page form; asks before leaving with unsaved typing.
- `<QuickCustomer>`, `<CustomerSearch>`, `<CarPicker>`: add a customer or car without leaving the screen.
- `StatusBadge` shows plain words from `STATUS_WORDS` (`posted` → *done*, `disputed` → *does not match*). Use `statusWord()` wherever a status is written as text. Never print the raw status.
- Text: nothing smaller than `text-xs` (13px); `slate-500` is the lightest text colour on white. Do not fade words with `opacity-*`, and do not write labels in capitals.

## 8. Component change protocol

Shared components live in `resources/js/Components/ui/` + the kit list in [design-system.md](design-system.md). Changing one = changing every screen: PR must state the visual impact, and additions to this file land **in the same PR** as the component. No screen-local forks of shared components — extend via props/variants (CVA) or don't.
