# Workshop

> Part of the [module map](README.md). Written 2026-12-23 from the menus and routes in the program.

## 1. What it does

The life of a car in the workshop, from booking to handing back the keys. Nearly everything happens on the **job card**; most menu entries are lists that show which job cards need something.

- Bookings, reception and job cards
- Inspection, diagnosis and quotation; the customer’s yes or no
- Technicians, bays, tasks, labour hours, start and stop
- Parts for jobs, and work done by other businesses
- Quality check, invoice, payment, handover
- Vehicle history, reminders, warranty claims, comebacks
- Own services, packages, inspection lists and labour rates

## 2. At a glance

| | |
|---|---|
| Menu entries | 30, in 7 sections |
| Screens that open from them | 7 |
| Entries on port 8002 today | 10 (8 daily, 2 under More) |
| Button at the top | Book in a car (`workshop.jobs.create`) |
| Opens on | Workshop Dashboard |
| Routes in total | 123 |

## 3. The menu

Write in the last column what you want: keep, move, rename, hide or join.

### Workshop Overview

| # | Entry | What it is for | Address | Route | On 8002 today | Your wish |
|---|---|---|---|---|---|---|
| 1 | **Workshop Dashboard** | All cars and jobs in one view, and what needs somebody now. | `/workshop` | `workshop.dashboard` | new | |
| 2 | **Appointments & Calendar** | See which cars come on which day, and how full each day is. | `/workshop/bookings` | `workshop.bookings.index` | Bookings | |
| 3 | **Workshop Activity** | What happened to which job, the newest first. | `/workshop/activity` | `workshop.activity` | new | |

### Cars Coming In

| # | Entry | What it is for | Address | Route | On 8002 today | Your wish |
|---|---|---|---|---|---|---|
| 4 | **Vehicle Reception** | Cars expected today, and cars that just came. Register the customer and the car here. | `/workshop/reception` | `workshop.reception` | new | |
| 5 | **Job Cards** | Every job. Open one to do everything for that car. | `/workshop/jobs` | `workshop.jobs.index` | Job cards | |
| 6 | **Work Board** | See who is busy with what, and what is stuck. | `/workshop/board` | `workshop.board` | Today’s board | |

### Inspection & Quotations

| # | Entry | What it is for | Address | Route | On 8002 today | Your wish |
|---|---|---|---|---|---|---|
| 7 | **Inspections & Diagnosis** | Inspections to finish, and findings that are not on a quotation yet. | `/workshop/inspections` | `workshop.inspections.index` | new | |
| 8 | **Quotations & Estimates** | What the repair will cost: labour, parts and outside work. | `/workshop/estimates` | `workshop.estimates.index` | new | |
| 9 | **Pending Customer Approvals** | Quotations that were sent and wait for a yes or a no. | `/workshop/estimates/waiting` | `workshop.estimates.waiting` | new | |

### Doing the Work

| # | Entry | What it is for | Address | Route | On 8002 today | Your wish |
|---|---|---|---|---|---|---|
| 10 | **Parts & Materials** | Hand parts to the technicians, and order what is missing. Also in Stock. | `/workshop/parts` | `workshop.parts.index` | Parts for jobs | |
| 11 | **Technician Schedule** | Who works on what this week, and who has room. | `/workshop/schedule` | `workshop.schedule` | new | |
| 12 | **Workshop Assignments** | Choose the technician and the bay for each job and each task. | `/workshop/assignments` | `workshop.assignments.index` | new | |
| 13 | **My Jobs** | The technicians’ own screen: start, stop, ask for a part. | `/workshop/my-jobs` | `workshop.my-jobs.index` | My jobs | |
| 14 | **External Services** | Work that another business does for our jobs, and bills still to come. | `/workshop/outside` | `workshop.outside.index` | new | |

### Done & Collection

| # | Entry | What it is for | Address | Route | On 8002 today | Your wish |
|---|---|---|---|---|---|---|
| 15 | **Quality Control** | The work is done. Check the car before the customer sees it. | `/workshop/quality` | `workshop.quality` | new | |
| 16 | **Ready for Collection** | Finished cars: make the invoice, take the money, give the car back. | `/workshop/ready` | `workshop.ready` | new | |
| 17 | **Vehicle Handover** | Who took which car, and when. | `/workshop/handover` | `workshop.handover.index` | new | |

### Vehicle Records

| # | Entry | What it is for | Address | Route | On 8002 today | Your wish |
|---|---|---|---|---|---|---|
| 18 | **Vehicles** | Find the car by its registration, or add it. | `/workshop/vehicles` | `workshop.vehicles.index` | Cars | |
| 19 | **Service History** | Earlier visits of every car. | `/workshop/history` | `workshop.history` | new | |
| 20 | **Maintenance Reminders** | See whose car is due by date or kilometres, and ask how it was. | `/workshop/follow-ups` | `workshop.follow-ups.index` | Follow-ups | |
| 21 | **Warranty Claims** | Claim back a failed part from the supplier. | `/workshop/warranty` | `workshop.warranty.index` | Warranty claims | |
| 22 | **Comebacks** | Cars that came back for the same problem, with the job it was about. | `/workshop/comebacks` | `workshop.comebacks` | new | |

### Workshop Set-up (folded at first)

| # | Entry | What it is for | Address | Route | On 8002 today | Your wish |
|---|---|---|---|---|---|---|
| 23 | **Service Catalogue** | Your own kinds of service and what each one puts on a job. | `/workshop/services` | `workshop.services.index` | new | |
| 24 | **Service Packages** | Labour and parts for one fixed service. | `/workshop/packages` | `workshop.packages.index` | new | |
| 25 | **Inspection Templates** | Your own lists of what to look at. | `/workshop/inspection-templates` | `workshop.templates.index` | new | |
| 26 | **Labour Rates & Pricing** | Kinds of labour, hours and rates. | `/workshop/labour` | `workshop.labour.index` | Labour prices (More) | |
| 27 | **Technicians & Skills** | Your technicians and what they can do. | `/workshop/technicians` | `workshop.technicians.index` | Mechanics (More) | |
| 28 | **Workshop Bays** | Lifts and places to work, and which car stands there. | `/workshop/bays` | `workshop.bays.index` | new | |
| 29 | **External Service Providers** | Suppliers that do work for you: machining, alignment, towing. | `/workshop/providers` | `workshop.providers.index` | new | |
| 30 | **Workshop Settings** | The settings of Workshop only. | `/admin/settings/workshop` | `admin.settings.workshop` | new | |

## 4. Screens that open from these

They are not in the menu. You reach them with a button or by opening a line.

| From | Screen | Address | Route |
|---|---|---|---|
| Appointments & Calendar | New booking for a day | `/workshop/bookings/create` | `workshop.bookings.create` |
| Job Cards | Book in a car (opens a job card) | `/workshop/jobs/create` | `workshop.jobs.create` |
| Job Cards | One job card. Tabs: Overview, Inspection, Diagnosis, Quotations & Approvals, Tasks & Labour, Parts & Materials, Technicians, External Services, Quality Control, Financials, Documents, Activity History | `/workshop/jobs/{job}` | `workshop.jobs.show` |
| Technicians & Skills | One technician | `/workshop/technicians/{technician}` | `workshop.technicians.show` |
| Vehicles | New vehicle | `/workshop/vehicles/create` | `workshop.vehicles.create` |
| Vehicles | One vehicle and its history | `/workshop/vehicles/{vehicle}` | `workshop.vehicles.show` |
| Warranty Claims | One warranty claim | `/workshop/warranty/{claim}` | `workshop.warranty.show` |

## 5. Connections with other modules

**It gives to**

| Module | What |
|---|---|
| Stock | Parts handed out leave the shelf; returned parts come back |
| Buy | A missing part becomes a *Purchase Requisition* |
| Sell | A finished job becomes an invoice for the same customer |
| Money | Labour and parts income, deposits, payment, bills of outside work |
| Reports | Workshop reports |

**It gets from**

| Module | What |
|---|---|
| Sell | Customers (one shared record) and kits |
| Stock | Parts, quantities, and which part fits the car |
| Buy | Suppliers, also as outside service providers; news that parts arrived |
| My business | Workshop rules, users and branches |

## 6. Who sees what at first

An owner can change this under My business, *Roles & Permissions*. *Superuser* sees everything.

| Role | Entries |
|---|---|
| Admin | 20 of 30; not: Workshop Dashboard, Workshop Activity, Vehicle Reception, Work Board, Pending Customer Approvals, Technician Schedule, Quality Control, Ready for Collection, Service History, Comebacks |
| Manager | all 30 |
| Cashier | none |
| Buyer | none |
| Accountant | none |
| Workshop | all 30 |
| Inventory Clerk | Parts & Materials |
| Branch manager | all except Workshop Settings |
| Mechanic | Workshop Dashboard, Appointments & Calendar, Job Cards, Work Board, Inspections & Diagnosis, Technician Schedule, My Jobs, Quality Control, Vehicles, Service History |
| Outside accountant | none |
| Workshop tablet | My Jobs |

**Switches.** These entries only show when the business says yes under My business, *Business Capabilities*:

| Switch | At first | Entries |
|---|---|---|
| We repair cars (job cards) | depends on the kind of business | Workshop Dashboard, Workshop Activity, Vehicle Reception, Job Cards, Work Board, Inspections & Diagnosis, Parts & Materials, Technician Schedule, Workshop Assignments, External Services, Quality Control, Ready for Collection, Vehicle Handover, Vehicles, Service History, Comebacks, Service Catalogue, Service Packages, Inspection Templates, Labour Rates & Pricing, Technicians & Skills, Workshop Bays, External Service Providers, Workshop Settings |
| Customers book a day for their car | on | Appointments & Calendar |
| The customer agrees to the price before we start | on | Quotations & Estimates, Pending Customer Approvals |
| Mechanics press start and stop on their own screen | off | My Jobs |
| We remind customers when their car is due | on | Maintenance Reminders |
| We claim failed parts back from suppliers | on | Warranty Claims |

## 7. Worth knowing when you rearrange

- The menu follows the car: coming in, inspection and quotation, the work, done and collection, records.
- *Pending Customer Approvals*, *Parts & Materials*, *Quality Control* and *Ready for Collection* show how many wait.
- *Parts & Materials* is also in Stock, as *Workshop Parts Requests*.

## 8. All other routes

Buttons, files and lookups behind the screens. They never need a menu entry.

| Belongs to | Kind | Address | Route |
|---|---|---|---|
| Other | remove | `/workshop/advised/{work}` | `workshop.advised.drop` |
| Other | save or do | `/workshop/deposits/{deposit}/give-back` | `workshop.deposits.give-back` |
| Other | save or do | `/workshop/findings/{finding}` | `workshop.findings.decide` |
| Other | save or do | `/workshop/jobs/{job}/advised` | `workshop.advised.store` |
| Other | save or do | `/workshop/jobs/{job}/advised/{work}` | `workshop.advised.take-up` |
| Other | save or do | `/workshop/jobs/{job}/check-in` | `workshop.checks.in` |
| Other | save or do | `/workshop/jobs/{job}/collected` | `workshop.checks.collected` |
| Other | save or do | `/workshop/jobs/{job}/deposits` | `workshop.deposits.store` |
| Other | save or do | `/workshop/jobs/{job}/final-check` | `workshop.checks.final` |
| Other | save or do | `/workshop/jobs/{job}/findings` | `workshop.findings.store` |
| Other | save or do | `/workshop/jobs/{job}/notes` | `workshop.notes.store` |
| Other | save or do | `/workshop/notes/{note}/handled` | `workshop.notes.handled` |
| Other | other | `/workshop/notes/{note}/photo` | `workshop.notes.photo` |
| Workshop Assignments | change | `/workshop/assignments/task/{labour}` | `workshop.assignments.task` |
| Workshop Assignments | change | `/workshop/assignments/{job}` | `workshop.assignments.job` |
| Workshop Bays | save or do | `/workshop/bays/{bay?}` | `workshop.bays.save` |
| Appointments & Calendar | save or do | `/workshop/bookings` | `workshop.bookings.store` |
| Appointments & Calendar | change | `/workshop/bookings/{job}` | `workshop.bookings.update` |
| Appointments & Calendar | save or do | `/workshop/bookings/{job}/here` | `workshop.bookings.here` |
| Appointments & Calendar | save or do | `/workshop/bookings/{job}/no-show` | `workshop.bookings.no-show` |
| Appointments & Calendar | save or do | `/workshop/bookings/{job}/reminded` | `workshop.bookings.reminded` |
| Quotations & Estimates | save or do | `/workshop/estimates/{estimate}/answer` | `workshop.estimates.answer` |
| Quotations & Estimates | file or print | `/workshop/estimates/{estimate}/print` | `workshop.estimates.print` |
| Quotations & Estimates | save or do | `/workshop/estimates/{estimate}/send` | `workshop.estimates.send` |
| Quotations & Estimates | remove | `/workshop/estimates/{estimate}/{kind}/{line}` | `workshop.estimates.line` |
| Quotations & Estimates | save or do | `/workshop/jobs/{job}/agreed` | `workshop.estimates.agreed` |
| Quotations & Estimates | save or do | `/workshop/jobs/{job}/estimate-part` | `workshop.estimates.part` |
| Maintenance Reminders | save or do | `/workshop/follow-ups/cars/{vehicle}` | `workshop.follow-ups.contact` |
| Maintenance Reminders | save or do | `/workshop/follow-ups/customers/{customer}/never` | `workshop.follow-ups.never` |
| Vehicle Handover | save or do | `/workshop/handover/{job}` | `workshop.handover.store` |
| Inspection Templates | save or do | `/workshop/inspection-templates/{template?}` | `workshop.templates.save` |
| Inspections & Diagnosis | change | `/workshop/inspections/{inspection}` | `workshop.inspections.update` |
| Inspections & Diagnosis | save or do | `/workshop/jobs/{job}/inspections` | `workshop.inspections.store` |
| Job Cards | save or do | `/workshop/jobs` | `workshop.jobs.store` |
| Job Cards | lookup | `/workshop/jobs/part-lookup` | `workshop.jobs.part-lookup` |
| Job Cards | lookup | `/workshop/jobs/vehicle-lookup` | `workshop.jobs.vehicle-lookup` |
| Job Cards | change | `/workshop/jobs/{job}` | `workshop.jobs.update` |
| Job Cards | save or do | `/workshop/jobs/{job}/brought` | `workshop.jobs.parts.brought` |
| Job Cards | save or do | `/workshop/jobs/{job}/comeback` | `workshop.jobs.comeback` |
| Job Cards | save or do | `/workshop/jobs/{job}/invoice` | `workshop.jobs.invoice` |
| Job Cards | save or do | `/workshop/jobs/{job}/kits` | `workshop.jobs.kits.store` |
| Job Cards | save or do | `/workshop/jobs/{job}/labour` | `workshop.jobs.labour.store` |
| Job Cards | remove | `/workshop/jobs/{job}/labour/{labour}` | `workshop.jobs.labour.destroy` |
| Job Cards | save or do | `/workshop/jobs/{job}/no-charge` | `workshop.jobs.no-charge` |
| Job Cards | save or do | `/workshop/jobs/{job}/parts` | `workshop.jobs.parts.store` |
| Job Cards | save or do | `/workshop/jobs/{job}/parts/{part}/issue` | `workshop.jobs.parts.issue` |
| Job Cards | save or do | `/workshop/jobs/{job}/parts/{part}/return` | `workshop.jobs.parts.return` |
| Job Cards | save or do | `/workshop/jobs/{job}/payer` | `workshop.jobs.payer` |
| Job Cards | file or print | `/workshop/jobs/{job}/print/{what}` | `workshop.jobs.print` |
| Job Cards | save or do | `/workshop/jobs/{job}/services` | `workshop.jobs.services.store` |
| Job Cards | save or do | `/workshop/jobs/{job}/transition` | `workshop.jobs.transition` |
| Job Cards | save or do | `/workshop/parts/{part}/ask-branch` | `workshop.jobs.parts.ask-branch` |
| Job Cards | save or do | `/workshop/parts/{part}/not-needed` | `workshop.jobs.parts.not-needed` |
| Job Cards | save or do | `/workshop/parts/{part}/order` | `workshop.jobs.parts.order` |
| Parts & Materials | save or do | `/workshop/jobs/{job}/bought` | `workshop.parts.bought` |
| Parts & Materials | lookup | `/workshop/jobs/{job}/buying` | `workshop.parts.buying` |
| Parts & Materials | save or do | `/workshop/parts/{part}/hand-over` | `workshop.parts.hand-over` |
| External Services | save or do | `/workshop/jobs/{job}/outside` | `workshop.outside.store` |
| External Services | save or do | `/workshop/outside/{labour}/bill` | `workshop.outside.bill` |
| Labour Rates & Pricing | save or do | `/workshop/labour` | `workshop.labour.store` |
| Labour Rates & Pricing | change | `/workshop/labour/{labourCode}` | `workshop.labour.update` |
| Labour Rates & Pricing | save or do | `/workshop/labour/{labourCode}/rates` | `workshop.labour.rates.store` |
| My Jobs | save or do | `/workshop/my-jobs/day` | `workshop.my-jobs.day` |
| My Jobs | save or do | `/workshop/my-jobs/enter` | `workshop.my-jobs.enter` |
| My Jobs | save or do | `/workshop/my-jobs/leave` | `workshop.my-jobs.leave` |
| My Jobs | save or do | `/workshop/my-jobs/{job}/finish` | `workshop.my-jobs.finish` |
| My Jobs | save or do | `/workshop/my-jobs/{job}/found` | `workshop.my-jobs.found` |
| My Jobs | save or do | `/workshop/my-jobs/{job}/need-part` | `workshop.my-jobs.need-part` |
| My Jobs | lookup | `/workshop/my-jobs/{job}/parts` | `workshop.my-jobs.parts` |
| My Jobs | save or do | `/workshop/my-jobs/{job}/pause` | `workshop.my-jobs.pause` |
| My Jobs | save or do | `/workshop/my-jobs/{job}/start` | `workshop.my-jobs.start` |
| External Service Providers | save or do | `/workshop/providers` | `workshop.providers.save` |
| Service Catalogue | save or do | `/workshop/service-kinds/{category?}` | `workshop.services.kinds.save` |
| Service Catalogue | remove | `/workshop/service-kinds/{category}` | `workshop.services.kinds.drop` |
| Service Catalogue | save or do | `/workshop/services/{service?}` | `workshop.services.save` |
| Technicians & Skills | save or do | `/workshop/technicians` | `workshop.technicians.store` |
| Technicians & Skills | change | `/workshop/technicians/{technician}` | `workshop.technicians.update` |
| Technicians & Skills | save or do | `/workshop/technicians/{technician}/pin` | `workshop.technicians.pin` |
| Vehicles | save or do | `/workshop/vehicles` | `workshop.vehicles.store` |
| Vehicles | lookup | `/workshop/vehicles/customer-lookup` | `workshop.vehicles.customer-lookup` |
| Vehicles | save or do | `/workshop/vehicles/disc` | `workshop.vehicles.disc` |
| Vehicles | lookup | `/workshop/vehicles/models` | `workshop.vehicles.models` |
| Vehicles | change | `/workshop/vehicles/{vehicle}` | `workshop.vehicles.update` |
| Warranty Claims | save or do | `/workshop/warranty` | `workshop.warranty.store` |
| Warranty Claims | lookup | `/workshop/warranty/fitted` | `workshop.warranty.fitted` |
| Warranty Claims | save or do | `/workshop/warranty/{warrantyClaim}/transition` | `workshop.warranty.transition` |
