# Stock

> Part of the [module map](README.md). Written 2026-12-23 from the menus and routes in the program.

## 1. What it does

The parts and where they are: the catalogue, quantities per branch and shelf, movements, counts, labels, kits, and the list of cars that tells which part fits.

- The parts catalogue with prices, brands, types and matching numbers
- Find parts for a car by make, model and year
- Quantities per branch and shelf, with every movement and its document
- Counts (also by phone), corrections and write-offs
- Transfers between branches; top up branches from the store
- Print labels, pack kits, follow serial numbers
- Load parts, stock, customers and suppliers from Excel
- Hand parts to workshop jobs and take them back

## 2. At a glance

| | |
|---|---|
| Menu entries | 29, in 6 sections |
| Screens that open from them | 18 |
| Entries on port 8002 today | 23 (11 daily, 12 under More) |
| Button at the top | New part (`inventory.parts.create`) |
| Opens on | Parts |
| Routes in total | 120 |

## 3. The menu

Write in the last column what you want: keep, move, rename, hide or join.

### Stock Today

| # | Entry | What it is for | Address | Route | On 8002 today | Your wish |
|---|---|---|---|---|---|---|
| 1 | **Stock Dashboard** | What you have, what runs low and what waits for the storeroom. | `/inventory/overview` | `inventory.overview` | new | |
| 2 | **Stock on Hand** | How many you have, and on which shelf. | `/inventory/stock` | `inventory.stock.index` | Stock on hand | |
| 3 | **What to Order** | Parts at or below their lowest number. Tick what must be ordered. Also in Buy. | `/inventory/reorder` | `inventory.reorder.index` | Buy: What to order | |
| 4 | **Stock Health** | What sells, what stands still, and what to clear out. | `/inventory/health` | `inventory.health.index` | Stock health | |

### Parts Catalogue

| # | Entry | What it is for | Address | Route | On 8002 today | Your wish |
|---|---|---|---|---|---|---|
| 5 | **Parts** | Find a part, its price and where it is kept. | `/inventory/parts` | `inventory.parts.index` | Parts | |
| 6 | **Find Parts for a Vehicle** | Pick the make, model and year to see what fits. Also in Sell. | `/vehicle-ref/fitment` | `vehicle-ref.fitment` | Find parts for a car | |
| 7 | **Matching Parts** | Other numbers for the same part. | `/vehicle-ref/cross-ref` | `vehicle-ref.cross-ref` | Matching part numbers (More) | |
| 8 | **Replaced Part Numbers** | Old numbers and the number that took their place. | `/vehicle-ref/supersessions` | `vehicle-ref.supersessions.index` | Replaced part numbers (More) | |
| 9 | **Brands** | The makers of the parts. | `/inventory/brands` | `inventory.brands.index` | Brands (More) | |
| 10 | **Part Types & Categories** | The tree of part types: brakes, filters and so on. | `/inventory/categories` | `inventory.categories.index` | Part types (More) | |

### Stock Work

| # | Entry | What it is for | Address | Route | On 8002 today | Your wish |
|---|---|---|---|---|---|---|
| 11 | **Stock Movements** | Everything that went in or out, and the document behind it. | `/inventory/movements` | `inventory.movements.index` | new | |
| 12 | **Count Stock** | Count the shelves and see what is missing. | `/inventory/stock-takes` | `inventory.stock-takes.index` | Count stock | |
| 13 | **Count with a Phone** | Count the shelves or receive goods with the camera of a phone. | `/inventory/phone` | `inventory.phone.index` | With a phone | |
| 14 | **Adjustments & Corrections** | Correct a quantity, or write off broken or lost parts, always with a reason. | `/inventory/adjustments` | `inventory.adjustments.index` | Correct a quantity | |
| 15 | **Stock Transfers** | Send stock to another branch. | `/inventory/transfers` | `inventory.transfers.index` | Move between branches | |
| 16 | **Top Up Branches** | What each branch needs from the store, and one delivery to all. | `/inventory/top-up` | `inventory.top-up.index` | Top up branches | |

### For the Workshop

| # | Entry | What it is for | Address | Route | On 8002 today | Your wish |
|---|---|---|---|---|---|---|
| 17 | **Workshop Parts Requests** | What jobs ask for: keep it aside, hand it over, or order it. Also in Workshop. | `/workshop/parts` | `workshop.parts.index` | Parts for jobs | |
| 18 | **Parts Issued & Returned** | What left the shelf for a job, and what came back. | `/workshop/parts/issued` | `workshop.parts.issued` | new | |

### Tools

| # | Entry | What it is for | Address | Route | On 8002 today | Your wish |
|---|---|---|---|---|---|---|
| 19 | **Print Labels** | Label new stock so the till can scan it. | `/inventory/labels` | `inventory.labels.index` | Print labels | |
| 20 | **Shelf Locations** | Shelves in each branch. | `/inventory/bins` | `inventory.bins.index` | Shelf locations (More) | |
| 21 | **Serial Numbers** | Parts followed one by one by serial number. | `/inventory/serials` | `inventory.serials.index` | Serial numbers (More) | |
| 22 | **Stock Kits** | Parts sold together as one. Those with labour are also in Workshop, under Service Packages. | `/sales/kits` | `sales.kits.index` | Service kits (More) | |
| 23 | **Pack Kits** | Pack kits in boxes before they are sold. | `/inventory/kit-packing` | `inventory.kit-packing.index` | Pack kits (More) | |
| 24 | **Import from Excel** | Bring in parts, stock, customers and suppliers. Also in My business. | `/imports` | `imports.index` | My business: Load from Excel | |

### Vehicle Data & Settings (folded at first)

| # | Entry | What it is for | Address | Route | On 8002 today | Your wish |
|---|---|---|---|---|---|---|
| 25 | **Vehicle Makes** | Toyota, Ford and the others. | `/vehicle-ref/makes` | `vehicle-ref.makes.index` | Car makes (More) | |
| 26 | **Vehicle Models** | Models and their versions. | `/vehicle-ref/models` | `vehicle-ref.models.index` | Car models (More) | |
| 27 | **Engine Codes** | Engine codes used to find parts. | `/vehicle-ref/engines` | `vehicle-ref.engines.index` | Engine codes (More) | |
| 28 | **Fitting Warnings** | Warnings about fitting a part to a car. | `/vehicle-ref/bulletins` | `vehicle-ref.bulletins.index` | Fitting warnings (More) | |
| 29 | **Stock Settings** | The settings of Stock only. | `/admin/settings/stock` | `admin.settings.stock` | new | |

## 4. Screens that open from these

They are not in the menu. You reach them with a button or by opening a line.

| From | Screen | Address | Route |
|---|---|---|---|
| Import from Excel | What was loaded and what was skipped | `/imports/result/{import}` | `imports.result` |
| Import from Excel | Load a file, step by step | `/imports/{entity}` | `imports.show` |
| Adjustments & Corrections | One correction | `/inventory/adjustments/{adjustment}` | `inventory.adjustments.show` |
| Shelf Locations | One shelf and what is on it | `/inventory/bins/{bin}` | `inventory.bins.show` |
| Brands | One brand and its parts | `/inventory/brands/{brand}` | `inventory.brands.show` |
| Parts | New part | `/inventory/parts/create` | `inventory.parts.create` |
| Parts | One part. Tabs: Stock, Prices, Movements, Cars it fits, Matching numbers, Replacement | `/inventory/parts/{part}` | `inventory.parts.show` |
| Parts | Change a part | `/inventory/parts/{part}/edit` | `inventory.parts.edit` |
| Count with a Phone | Count one stock take on a phone | `/inventory/phone/count/{stockTake}` | `inventory.phone.count` |
| Count Stock | Start a stock count | `/inventory/stock-takes/create` | `inventory.stock-takes.create` |
| Count Stock | One stock count: count, check, post | `/inventory/stock-takes/{stockTake}` | `inventory.stock-takes.show` |
| Top Up Branches | One delivery to the branches | `/inventory/top-up/{run}` | `inventory.top-up.show` |
| Stock Transfers | One stock transfer: send, receive | `/inventory/transfers/{transfer}` | `inventory.transfers.show` |
| Stock Kits | New kit | `/sales/kits/create` | `sales.kits.create` |
| Stock Kits | Change a kit | `/sales/kits/{kit}/edit` | `sales.kits.edit` |
| Engine Codes | One engine code | `/vehicle-ref/engines/{engine}` | `vehicle-ref.engines.show` |
| Vehicle Makes | One make and its models | `/vehicle-ref/makes/{make}` | `vehicle-ref.makes.show` |
| Vehicle Models | One model and its versions | `/vehicle-ref/models/{model}` | `vehicle-ref.models.show` |

## 5. Connections with other modules

**It gives to**

| Module | What |
|---|---|
| Sell | Prices need the cost; the till needs quantity, shelf and fit |
| Workshop | Parts for jobs, and which part fits the car on the job |
| Buy | Low stock appears on *What to Order* |
| Money | Corrections, counts and opening stock go into the books; stock value must agree with them |
| Reports | Stock value, movements, use of parts |

**It gets from**

| Module | What |
|---|---|
| Buy | Goods received and goods sent back |
| Sell | Sales, returns, orders and lay-bys |
| Workshop | Requests for parts, parts handed out and returned |
| My business | Branches, stock rules, label sizes |

## 6. Who sees what at first

An owner can change this under My business, *Roles & Permissions*. *Superuser* sees everything.

| Role | Entries |
|---|---|
| Admin | all except Stock Dashboard, Find Parts for a Vehicle, Matching Parts, Parts Issued & Returned |
| Manager | all 29 |
| Cashier | Stock on Hand, Parts, Find Parts for a Vehicle, Matching Parts, Replaced Part Numbers, Vehicle Makes, Vehicle Models, Engine Codes, Fitting Warnings |
| Buyer | 18 of 29; not: Count Stock, Count with a Phone, Adjustments & Corrections, Stock Transfers, Top Up Branches, Workshop Parts Requests, Parts Issued & Returned, Shelf Locations, Stock Kits, Pack Kits, Stock Settings |
| Accountant | Stock on Hand, Parts, Find Parts for a Vehicle, Matching Parts, Replaced Part Numbers, Vehicle Makes, Vehicle Models, Engine Codes, Fitting Warnings |
| Workshop | Stock on Hand, Parts, Find Parts for a Vehicle, Matching Parts, Replaced Part Numbers, Workshop Parts Requests, Parts Issued & Returned, Stock Kits, Vehicle Makes, Vehicle Models, Engine Codes, Fitting Warnings |
| Inventory Clerk | all except Stock Settings |
| Branch manager | all except Import from Excel, Stock Settings |
| Mechanic | Stock on Hand, Parts, Find Parts for a Vehicle, Matching Parts, Replaced Part Numbers, Vehicle Makes, Vehicle Models, Engine Codes, Fitting Warnings |
| Outside accountant | Stock on Hand, Parts, Find Parts for a Vehicle, Matching Parts, Replaced Part Numbers, Vehicle Makes, Vehicle Models, Engine Codes, Fitting Warnings |
| Workshop tablet | Stock on Hand, Parts, Find Parts for a Vehicle, Matching Parts, Replaced Part Numbers, Vehicle Makes, Vehicle Models, Engine Codes, Fitting Warnings |

**Switches.** These entries only show when the business says yes under My business, *Business Capabilities*:

| Switch | At first | Entries |
|---|---|---|
| We keep parts on our own shelves | depends on the kind of business | Stock Dashboard, Stock on Hand, What to Order, Count Stock, Adjustments & Corrections, Print Labels, Shelf Locations |
| We want to see which stock earns and which stands still | off | Stock Health |
| We count and receive with a phone | off | Count with a Phone |
| We move stock between branches | on with more than one branch | Stock Transfers |
| One branch or store supplies the others | off | Top Up Branches |
| We repair cars (job cards) | depends on the kind of business | Workshop Parts Requests, Parts Issued & Returned |
| We track serial numbers | off | Serial Numbers |
| We sell service kits (parts sold together as a set) | on | Stock Kits |
| We pack kits in boxes before we sell them | off | Pack Kits |

## 7. Worth knowing when you rearrange

- *What to Order* carries the same name here and in Buy since 2026-12-23 (it was *Low Stock & Reorder Alerts*).
- *Workshop Parts Requests* is the same screen as *Parts & Materials* in Workshop.
- *Import from Excel* is also in My business.

## 8. All other routes

Buttons, files and lookups behind the screens. They never need a menu entry.

| Belongs to | Kind | Address | Route |
|---|---|---|---|
| Import from Excel | save or do | `/imports/{entity}` | `imports.store` |
| Import from Excel | save or do | `/imports/{entity}/preview` | `imports.preview` |
| Import from Excel | file or print | `/imports/{entity}/template` | `imports.template` |
| Adjustments & Corrections | save or do | `/inventory/adjustments` | `inventory.adjustments.store` |
| Adjustments & Corrections | file or print | `/inventory/adjustments/export` | `inventory.adjustments.export` |
| Shelf Locations | save or do | `/inventory/bins` | `inventory.bins.store` |
| Shelf Locations | change | `/inventory/bins/{bin}` | `inventory.bins.update` |
| Shelf Locations | remove | `/inventory/bins/{bin}` | `inventory.bins.destroy` |
| Brands | save or do | `/inventory/brands` | `inventory.brands.store` |
| Brands | change | `/inventory/brands/{brand}` | `inventory.brands.update` |
| Brands | remove | `/inventory/brands/{brand}` | `inventory.brands.destroy` |
| Part Types & Categories | save or do | `/inventory/categories` | `inventory.categories.store` |
| Part Types & Categories | change | `/inventory/categories/{category}` | `inventory.categories.update` |
| Part Types & Categories | remove | `/inventory/categories/{category}` | `inventory.categories.destroy` |
| Stock Health | file or print | `/inventory/health/export` | `inventory.health.export` |
| Stock Health | save or do | `/inventory/health/refresh` | `inventory.health.refresh` |
| Pack Kits | save or do | `/inventory/kit-packing/{kit}` | `inventory.kit-packing.store` |
| Print Labels | lookup | `/inventory/labels/lookup` | `inventory.labels.lookup` |
| Print Labels | file or print | `/inventory/labels/print` | `inventory.labels.print` |
| Parts | save or do | `/inventory/parts` | `inventory.parts.store` |
| Parts | file or print | `/inventory/parts/export` | `inventory.parts.export` |
| Parts | change | `/inventory/parts/{part}` | `inventory.parts.update` |
| Parts | remove | `/inventory/parts/{part}` | `inventory.parts.destroy` |
| Parts | save or do | `/inventory/parts/{part}/cross-references` | `inventory.parts.crossrefs.store` |
| Parts | remove | `/inventory/parts/{part}/cross-references/{crossReference}` | `inventory.parts.crossrefs.destroy` |
| Parts | save or do | `/inventory/parts/{part}/fitments` | `inventory.parts.fitments.store` |
| Parts | remove | `/inventory/parts/{part}/fitments/{fitment}` | `inventory.parts.fitments.destroy` |
| Parts | save or do | `/inventory/parts/{part}/supersession` | `inventory.parts.supersession.store` |
| Count with a Phone | save or do | `/inventory/phone/count/{stockTake}` | `inventory.phone.save` |
| Count with a Phone | remove | `/inventory/phone/count/{stockTake}/counts/{count}` | `inventory.phone.take-back` |
| Count with a Phone | lookup | `/inventory/phone/count/{stockTake}/find` | `inventory.phone.find` |
| Count with a Phone | lookup | `/inventory/phone/count/{stockTake}/left` | `inventory.phone.left` |
| Count with a Phone | save or do | `/inventory/phone/remember` | `inventory.phone.remember` |
| What to Order | save or do | `/inventory/reorder/create-pos` | `inventory.reorder.create-pos` |
| What to Order | save or do | `/inventory/reorder/preferred-supplier` | `inventory.reorder.preferred-supplier` |
| Serial Numbers | save or do | `/inventory/serials` | `inventory.serials.store` |
| Serial Numbers | lookup | `/inventory/serials/part-lookup` | `inventory.serials.part-lookup` |
| Count Stock | save or do | `/inventory/stock-takes` | `inventory.stock-takes.store` |
| Count Stock | file or print | `/inventory/stock-takes/export` | `inventory.stock-takes.export` |
| Count Stock | change | `/inventory/stock-takes/{stockTake}/lines/{line}` | `inventory.stock-takes.count` |
| Count Stock | save or do | `/inventory/stock-takes/{stockTake}/post` | `inventory.stock-takes.post` |
| Count Stock | save or do | `/inventory/stock-takes/{stockTake}/review` | `inventory.stock-takes.review` |
| Stock on Hand | file or print | `/inventory/stock/export` | `inventory.stock.export` |
| Stock on Hand | change | `/inventory/stock/{level}/reorder-levels` | `inventory.stock.reorder-levels` |
| Top Up Branches | save or do | `/inventory/top-up` | `inventory.top-up.store` |
| Top Up Branches | save or do | `/inventory/top-up/{run}/cancel` | `inventory.top-up.cancel` |
| Top Up Branches | save or do | `/inventory/top-up/{run}/leave` | `inventory.top-up.leave` |
| Top Up Branches | change | `/inventory/top-up/{run}/lines/{line}` | `inventory.top-up.change` |
| Top Up Branches | file or print | `/inventory/top-up/{run}/print` | `inventory.top-up.print` |
| Stock Transfers | save or do | `/inventory/transfers` | `inventory.transfers.store` |
| Stock Transfers | file or print | `/inventory/transfers/export` | `inventory.transfers.export` |
| Stock Transfers | save or do | `/inventory/transfers/{transfer}/dispatch` | `inventory.transfers.dispatch` |
| Stock Transfers | save or do | `/inventory/transfers/{transfer}/receive` | `inventory.transfers.receive` |
| Stock Kits | save or do | `/sales/kits` | `sales.kits.store` |
| Stock Kits | lookup | `/sales/kits/lookup` | `sales.kits.lookup` |
| Stock Kits | save or do | `/sales/kits/suggest` | `sales.kits.suggest` |
| Stock Kits | change | `/sales/kits/{kit}` | `sales.kits.update` |
| Stock Kits | save or do | `/sales/kits/{kit}/copy` | `sales.kits.copy` |
| Stock Kits | save or do | `/sales/kits/{kit}/toggle` | `sales.kits.toggle` |
| Stock Kits | save or do | `/sales/kits/{kit}/work-out` | `sales.kits.work-out` |
| Fitting Warnings | save or do | `/vehicle-ref/bulletins` | `vehicle-ref.bulletins.store` |
| Engine Codes | save or do | `/vehicle-ref/engines` | `vehicle-ref.engines.store` |
| Engine Codes | change | `/vehicle-ref/engines/{engine}` | `vehicle-ref.engines.update` |
| Engine Codes | remove | `/vehicle-ref/engines/{engine}` | `vehicle-ref.engines.destroy` |
| Find Parts for a Vehicle | lookup | `/vehicle-ref/fitment/vehicles` | `vehicle-ref.fitment.vehicles` |
| Vehicle Makes | save or do | `/vehicle-ref/makes` | `vehicle-ref.makes.store` |
| Vehicle Makes | change | `/vehicle-ref/makes/{make}` | `vehicle-ref.makes.update` |
| Vehicle Makes | remove | `/vehicle-ref/makes/{make}` | `vehicle-ref.makes.destroy` |
| Vehicle Models | save or do | `/vehicle-ref/models` | `vehicle-ref.models.store` |
| Vehicle Models | change | `/vehicle-ref/models/{model}` | `vehicle-ref.models.update` |
| Vehicle Models | remove | `/vehicle-ref/models/{model}` | `vehicle-ref.models.destroy` |
| Vehicle Models | save or do | `/vehicle-ref/models/{model}/variants` | `vehicle-ref.models.variants.store` |
| Vehicle Models | change | `/vehicle-ref/models/{model}/variants/{variant}` | `vehicle-ref.models.variants.update` |
| Vehicle Models | remove | `/vehicle-ref/models/{model}/variants/{variant}` | `vehicle-ref.models.variants.destroy` |
