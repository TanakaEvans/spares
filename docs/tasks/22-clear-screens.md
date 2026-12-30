# Tasks 22: Clear screens (type, forms and tables)

> Asked for by the owner on 2026-12-22: "the font and forms are not so visible, plus the tables … the navigations are ok but the body is a struggle". This is the plan and the checklist. Rules it sets live in [design-system.md](../design/design-system.md) and [component-standards.md](../design/component-standards.md).

## What was wrong

| On the screen | Cause |
|---|---|
| Example text in empty boxes hardly visible | Placeholder drawn at 50% strength |
| Boxes hard to see | Pale border (`slate-300`, about 1.5:1 against white), 36 to 38px high |
| Faint labels and details | `slate-500` / `slate-600` / `gray-500` text used about 1,200 times |
| Tables melt into the page | Almost white lines, header with no background, small spaced capitals |
| Cards melt into the page | `border-slate-100` on a `slate-50` page |
| Pages look different from each other | 100+ versions of the input style; blue, cyan, purple and indigo leftovers |
| Font missing without internet | Font came from an outside web service |

## How it is fixed

Fix the source, not 200 pages. Colour names the pages already use get stronger values, and one stylesheet (`resources/css/controls.css`) owns every box, table and heading. New pages get the look without doing anything. The menus (top bar and dark sidebar) keep their colours.

| Element | Rule |
|---|---|
| Box height | 42px; 40px inside a table row |
| Corners | 8px boxes and buttons, 12px cards |
| Label | Inter Medium 500, near-black |
| Typed text / example text | Inter Regular 400; example text is lighter than typed text but at least 4.5:1 |
| Page and section headings | Geist Semibold 600 |
| Headings inside forms and dialogs | Inter Semibold 600 |
| Buttons | Inter Medium 500 |
| Box border | 1px, at least 3:1 against white |
| Focus | Orange border and a soft 3px ring |
| Table header | Tinted band, dark semibold words, no capitals |
| Table rows | Visible lines, light banding, orange tint under the mouse |
| Any text | At least 4.5:1 against what is behind it |

## Checklist

- [x] 22.1 Fonts bundled with the app (Inter, Geist), nothing fetched from outside — done 2026-12-22
- [x] 22.2 Colour strengths and shape tokens in `resources/css/app.css` — done 2026-12-22
- [x] 22.3 `resources/css/controls.css`: boxes, tick boxes, tables, headings — done 2026-12-22
- [x] 22.4 Shared components: DataTable, FormField, ListToolbar, SearchInput, SearchableSelect, StatChips, StatusBadge, Pagination, EmptyState, dialogs, `ui/*` — done 2026-12-22
- [x] 22.5 Pages: button weight and height, off-palette colours, faded text — done 2026-12-22
- [x] 22.6 Every menu screen opened and measured for faint text and wrong box heights; main screens looked at by eye, desktop and phone — done 2026-12-22
- [x] 22.7 Design docs updated, build passes, tests pass (`RoleHomeTest`, the last one failing, passes since the Phase 13 files were completed) — done 2026-12-22
- [x] 22.8 Side menu: each item shows its icon instead of a number (asked for by the owner) — done 2026-12-22

## Not in this work

Printed documents (their layout is set for paper) and the menu colours.
- [x] 22.9 Top bar: icon tile per module, dividers, groups, folder tab for the open module (asked for by the owner) — done 2026-12-22

## Result (176 screens measured in the running app, before and after)

| Measured | Before | After |
|---|---|---|
| Pieces of faint text (under 4.5:1) | 375 | 0 |
| Boxes with a border too weak to see (under 3:1), locked boxes not counted after | 564 of 602 | 0 of 620 |
| Example texts too faint, locked boxes not counted after | 117 | 0 |

Also fixed: the payment window's "Total due" could not be read, the amount box in a split payment was squashed to nothing, and nine pages slid sideways on a phone. `finance/vat` still slides 5px at phone width.

## 22.10 Counter sale: room for the items

- [x] The sale list gets the height: one short row per item, details and discount only on the chosen row, totals on one line, payment buttons in one row, hold/held/clear in the list heading. At 1366 × 650 the list went from 0 to 256 px, at 1920 × 950 from 2 full items to 7 — done 2026-12-22
- [x] Search while you type in all long lists (asked for by the owner 2026-12-23): shared `Select`, `FindRows`, `DataTable`, customer search on delivery notes and customer notes; `LiveSearchTest` — done 2026-12-23
- [x] Pages on every long list (asked for by the owner 2026-12-23): `FindRows` shows 25 rows with `PageButtons`; *Find parts for a car* comes from the server page by page, because one make can have more than 40 000 parts (`PartsForCar`, `PartsForCarTest`) — done 2026-12-23
