# 6. Workshop Pro (Phase 16)

> Part of the [product plan](README.md). Status: built 2026-12-22; only the licence disc with a real scanner and a phone camera is still to try. Tasks: [tasks/19-workshop-pro.md](../tasks/19-workshop-pro.md).
> Extends [Module 4 — Workshop](../modules/04-workshop-management.md) and the [job lifecycle workflow](../workflows/workshop-job-lifecycle.md).

## Purpose

What we have covers the middle of a job: open the card, add labour and parts, finish, invoice. The best workshops make their money at the two ends: **before** the work (a full diary, a clear estimate the customer agrees to) and **after** it (the customer comes back because we reminded them, and we sell the work we advised last time). They also never let a mechanic stand waiting for a part. This phase builds those.

## 6.1 How the best workshop runs — ten steps

| # | Step | Who | Today | After this phase |
|--:|------|-----|-------|------------------|
| 1 | **Booking** | Front desk | — | Diary by day; knows how many hours are free; parts for the job kept aside |
| 2 | **Check-in** | Front desk | Fault, km | Scan the licence disc; checklist; fuel; marks and photos of existing damage; customer signs |
| 3 | **Estimate** | Front desk | — | Labour + parts (+ kits) as an estimate; printed or sent by WhatsApp |
| 4 | **Customer says yes** | Customer | — | Recorded: who, how, when; deposit if asked |
| 5 | **Give the job to a mechanic** | Foreman | Choose mechanic | Same, plus the board shows each mechanic's load |
| 6 | **Work** | Mechanic | Status only | *My jobs* on a tablet or phone: Start, Pause, Finish; time is clocked |
| 7 | **Parts** | Mechanic → storeroom | Mechanic adds; stock moves | Mechanic asks; storeroom sees a queue and hands over by scan; missing parts go to What to order, tagged with the job |
| 8 | **More work found** | Mechanic → front desk → customer | — | Extra estimate; job waits for a yes; nothing extra is charged without it |
| 9 | **Check, invoice, hand over** | Foreman, cashier | Invoice | Final checklist and road test; invoice; release note |
| 10 | **Follow up** | Front desk | — | Next service due; reminder list; "work we advised" list; a call after three days |

Steps a small workshop does not want are feature switches (`workshop.bookings`, `workshop.estimates`, `workshop.clocking`, `workshop.storeroom_issues`, `workshop.checklists`). With all of them off, the workshop behaves exactly as it does today.

## 6.2 Workshop menu after this phase

1 **Bookings** · 2 Cars · 3 Job cards · 4 Today's board · 5 **Parts for jobs** · 6 **Follow-ups** · 7 Warranty claims · More: **My jobs** · Mechanics · Labour prices · **Checklists** · **Outside work**

## 6.3 Bookings (`workshop.bookings.*`)

- Day and week view. Each booking: customer, car, what for (free text or a **kit** from Phase 15), drop-off time, promised time, estimated hours, mechanic (optional).
- **Capacity bar** per day: hours booked against hours available (mechanics on duty × `workshop.hours_per_day` × `workshop.target_utilisation_pct`). Over-booked days turn amber.
- Booking a kit **keeps its parts aside** for that date; missing parts go to *What to order* with the date needed.
- Day before: a *Remind tomorrow's customers* list with WhatsApp messages ready.
- On arrival: **Car is here** turns the booking into a job card with everything carried over. *Did not come* marks a no-show (counted per customer).
- Walk-ins skip the diary: *Book in a car* still opens a job card directly.

**As built (2026-12-22):** a booking is a job card with status `booked`, not a table of its own. The parts of its kit are ordinary job parts, so keeping aside, ordering, buying nearby and goods coming in work without extra code. Added to `job_cards`: `drop_off_at`, `estimated_hours`, `arrived_at`, `reminded_at`, `late_told_at`; new statuses `booked` and `no_show` (`JobCard::OVER` lists the statuses in which nothing more happens). Booking at the price of a kit is the customer's yes to that kit only. Parts stay on the shelf, kept aside, until the work starts. Code: `BookingService`, `LateJobs`, `workshop:work` (every five minutes). Switch: `workshop.bookings`.

## 6.4 Check-in

On the new job card screen, after choosing the car:

- **Scan licence disc** — a 2D scanner reads the disc; plate, VIN, make, model, colour and licence expiry fill in. Typing still works.
- Kilometres (must not be lower than the last visit without a reason), fuel level (¼ steps).
- **Checklist** from a template (`workshop.checkin_checklist`): spare wheel, jack, radio, valuables, warning lights.
- **Marks on the car** — tap a car outline to mark scratches and dents; add photos from the tablet or phone camera. Stored on the shop's own server.
- Customer signs on the screen, or the printed **check-in sheet** is signed.

This step exists to stop "that scratch was not there" arguments. Data: `job_card_checkins` (answers as JSON, fuel, signature path), `job_card_photos` (`stage` `checkin|work|done`, path, note).

**As built (2026-12-22):** one row per job in `job_card_checks` holds check-in, final check and collection; photos are `job_card_notes` with `stage` `checkin`. Behind the switch `workshop.checklists` (off by itself). The questions are two settings, one on each line; an answer keeps the words of the question, so changing the list later changes no old paper. A check-in that was signed on the screen cannot be changed. The car drawing is `resources/data/car-outline.json`, used by the screen and the paper. The licence disc is read by `App\Support\LicenceDisc`: a 2D scanner types it into the car search or the *Add a car* page; the VIN, the plate and the date are found from the end of the code because the first fields differ. A phone camera cannot read it yet. Tested with made-up codes, not yet with a real disc. *Remove this person's details* also removes signatures and photos.

## 6.5 Estimate and approval

- Labour and part lines on a job can be **estimate lines** until approved. Parts on an estimate are not taken from stock.
- **Send estimate**: print, or a WhatsApp message with the total and the main lines. Optional add-on: a link the customer opens to tap *Yes, go ahead* (signed link, same method as document verification; needs internet, so never required).
- **Customer said yes**: records who, how (in person, phone, WhatsApp, link), when, and by which staff member. Approved lines become real; parts are requested (§6.7).
- **Customer said no**: the job closes as *estimate only*; an inspection fee line can be charged (`workshop.inspection_fee_code`).
- **More work found**: the mechanic or foreman adds an *extra estimate* to a running job. The job shows *Waiting for the customer* and the extra lines stay locked until a yes. The existing setting `workshop.scope_growth_approval_pct` decides when a yes is needed.
- **Advised, not done**: lines the customer declined are kept as *advised work* on the car with a priority (*soon*, *next service*, *safety*). They feed §6.11.
- **Deposit**: *Take a deposit* uses Money received and holds the amount against the job; it comes off the invoice.

Data: `job_card_estimates` (`job_card_id`, `number`, `kind` `first|extra`, `status` `draft|sent|approved|declined|part_approved`, totals, `sent_at`, `sent_via`, `decided_at`, `decided_via`, `decided_by_name`, `recorded_by`), `estimate_id` + `approved` on labour and part lines, `vehicle_advised_work`.

Job status path with estimates on: `open → estimate_sent → approved → in_progress → … → completed → invoiced`. Without the switch the short path stays.

> **As built:** `EstimateService`. `JobCard::labours()` and `parts()` give approved work only; everything with its estimates is `allLabours()` / `allParts()`. *Customer already agreed* starts a job without an estimate, with an optional limit. On a running job a line goes on an extra estimate when the job would pass the agreed price by more than `workshop.scope_growth_approval_pct`, or when the mechanic ticks *Ask the customer first*. The parts are kept aside at the yes and taken when the work starts. An estimate can hold a part that is on no list. A job with a no to everything is cancelled, or finished with the inspection fee. Deposits: `JobDepositService`, account 2320. A workshop that already had jobs keeps the switch off until it chooses.

## 6.6 Mechanics: My jobs and clocking

**My jobs** (`workshop.my-jobs`) — built for a phone or a tablet on the workshop wall, large buttons, no menus:
- The mechanic taps their name and enters a 4-digit PIN (no full login needed on a shared tablet; the tablet itself is logged in as a workshop device).
- Their jobs in order of promised time. On a job: **Start**, **Pause** (reason: waiting for parts, waiting for customer, break, other job), **Finish**; **I need a part**; **I found more work** (text + photo); the fault, the approved work and the checklist.
- Starting one job pauses the other; a mechanic is on one job at a time.

Clocking writes `technician_time_logs` (the table exists; nothing writes to it today). From it:
- **Efficiency** = hours sold ÷ hours clocked on jobs.
- **Use of time** = hours clocked on jobs ÷ hours at work.

**As built (2026-12-22):** a mechanic with a login of their own (`technicians.user_id`) needs no PIN; on a shared tablet the name is forgotten after five minutes. The role *Workshop tablet* opens only this screen. No price is ever sent to it. The day is kept in `technician_days`. A job counts for efficiency on the day it was finished, with all its clocked time. A clock nobody stopped ends after a normal day (`workshop.hours_per_day`) and is marked with a star. Every change of a job's status away from *being worked on* stops its clocks (`ClockingService::jobStopped()`). What a mechanic finds, and photos, are in `job_card_notes`. A part that is on no list waits on *Parts for jobs*, or goes to the office first when customers must agree to prices.

- Per mechanic, per week, on the mechanic's page and the workshop report. Labour cost on job costing switches from booked hours to clocked hours when clocking is on.

## 6.7 Parts for jobs — the seamless part

The aim: a mechanic never walks to the counter to ask, the storeroom never issues from memory, and stock is always right.

1. **Ask** — from *My jobs* or the job card: search by car (fitment already known from the job's car) or scan. A kit can be asked for in one go.
2. **Queue** — Stock and Workshop both show **Parts for jobs**: one line per request with job, car, mechanic, part, shelf, quantity, how long it has waited. Sorted by promised time.
3. **Hand over** — the storeroom scans the part (or presses *Hand over*). Stock moves now (`JOB_CARD_OUT`, as today). The mechanic's screen shows it is ready.
4. **Not in stock** — the line becomes *Wanted*: it joins **What to order** marked urgent with the job number; the job shows *Waiting for parts*; when the part is received on a supplier order it is kept aside for that job, the queue shows *Arrived*, and the front desk and mechanic are told. Other branches' stock is shown with *Ask branch to send* (a transfer).
5. **Bought nearby for this job** — common in practice. *Bought for this job* makes the supplier order and the receipt in one short screen (supplier, part, cost, slip number), then hands the part to the job. The rule "goods are received only against an order" holds because the order is created.
6. **Not used** — *Put back* returns it to stock (exists).
7. **Small items** — sundries (rags, cleaner, cable ties) as an automatic line of `workshop.sundries_pct` of labour, capped by `workshop.sundries_max`, instead of counting every item.

With `workshop.storeroom_issues` off, the mechanic's request takes the part at once, as it does today.

**Stock counts and the workshop** — the count sheet shows, per part, the quantity *kept aside for jobs* and *handed to open jobs since the count started*, so a difference is explained before it is written off. A count cannot be saved while requests for the counted parts are half-handed.

**Outside work** (sublet) — machining, wheel alignment, towing done by someone else: a job line with the outside supplier, cost and selling price. Saving it creates a bill in **Whom we owe** (Phase 13). Cost and income both show on job costing.

**Outside work as built (2026-12-22):** a labour line with `outside_by` filled, one piece at the price the customer pays; it follows the estimate rules like any other line and never counts as hours of our mechanics. Their bill is entered with **Bill came** (`OutsideWorkService::bill()`), now or later, also after the invoice: an ordinary expense on account 5250 *Outside Work* (cost of sales), paid now or unpaid in *Whom we owe*. The limits, slips and approvals of expenses apply. Until the bill comes, the job counts the expected cost. A line with a bill cannot be removed before that expense is cancelled.

**Who pays as built:** `job_cards.bill_to_customer_id` and `order_number`; the invoice, its credit check and the debt belong to the payer, the car stays on the invoice. `customers.needs_order_number` stops an invoice without one.

## 6.8 Board

- Columns: Booked today · Waiting to start · Being worked on · Waiting for parts · Waiting for customer · Checking · Ready to collect.
- Cards show car, mechanic, promised time and a colour: green (on time), amber (under `workshop.promised_time_reminder_mins` left — the setting exists), red (late).
- Filter by mechanic; **Wall screen** mode (full screen, refreshes by itself) for a TV in the workshop.
- A load strip per mechanic: hours assigned today against hours available.

## 6.9 Final check and handover

- **Final check** checklist (`workshop.final_checklist`): wheel nuts torqued, oil level, no warning lights, road test done, car clean. Required before *Job finished* when `workshop.checklists` is on.
- Invoice as today (`WorkshopInvoiceService`), less any deposit. Fleet and insurance jobs can bill a different account from the car's owner (`bill_to_customer_id`) and require their order number.
- **Release note** prints with the invoice: car, kilometres out, items returned, who collected.
- Printed documents added: job card, estimate, check-in sheet, release note — all through `DocumentPdfService` with the shared header and stamp.

**As built (2026-12-22):** with a list set, the mechanic's *Finished* moves the job to *being checked*, and *Job finished* becomes *Final check*: every line must be *in order* or *not on this car*. `JobCheckService::assertChecked()` guards the step for every way in. The job card (without prices) prints without any switch. The payer and order number come with part 16.8.

## 6.10 Car history

The car's page becomes a **timeline**: every visit (date, kilometres, fault, work done, parts fitted with part numbers, mechanic, invoice), parts bought over the counter for that car, advised work still open, warranty claims, and a kilometres-over-time line that flags a reading lower than the one before.

At the top: **Next service due** (date and kilometres, set from the kit's interval or by hand) and the licence expiry from the disc.

A car that returns within `workshop.comeback_window_days` (setting exists) for a related fault is flagged a **comeback** on the job, the mechanic's page and the workshop report. Comeback work can be marked *no charge* with a reason.

## 6.11 Follow-ups (`workshop.follow-ups.*`) — repeat business

One list, four tabs, each row with a ready WhatsApp message and a *Book them in* button:

1. **Service due** — next service within `workshop.reminder_days_before` days, or overdue.
2. **Work we advised** — open advised lines, safety items first.
3. **How was it?** — jobs finished three days ago; record the answer (happy / problem). A problem opens a note for the foreman.
4. **Licence disc expiring** — a reason to call, and to sell a roadworthy check.

Each contact is written to Calls and notes. A report shows reminders sent, bookings that followed and their value, which proves the feature's worth to the owner.

**As built (2026-12-22):** the lists are worked out live from the cars, the advised work and the finished jobs (`FollowUpService`); only what was said is kept, in `workshop_follow_ups`. At night `workshop:work --night` fills `customer_vehicles.service_due_on`: the date of the next service, or the day the car reaches its kilometres, counted from how far it went between visits. A car that is here or booked is on no list. Asked cars rest for `workshop.ask_again_days`; a car that stayed away for `workshop.follow_up_months` goes off the lists. A customer can say *do not ask me again* (`customers.no_follow_ups`). A problem shows on the job as something to deal with. The report counts a car once, when it came within 60 days after the first question; it cannot know who would have come anyway, and says so. Switch: `workshop.follow_ups`, on by itself. Nothing is ever sent without a person.

## 6.12 Warranty and quality

- Fix the existing gap: the warranty claim form records the failed part.
- A part fitted under warranty shows its supplier and fitting date; a failure inside the period offers *Start a warranty claim* from the job.
- Comeback rate and warranty cost per mechanic and per part brand.

## 6.13 Pay and targets (optional switch `workshop.incentives`)

Per mechanic: hours sold, efficiency, comebacks, and an incentive worked out from a simple rule (`workshop.incentive_per_sold_hour` or a percentage of labour sold above a target). A report only; it does not post payroll.

**As built (2026-12-22):** Reports › Workshop, `TargetService`. Each month: hours sold × `workshop.incentive_per_sold_hour`, plus `workshop.incentive_pct` of the labour above `workshop.incentive_target`. Free work, warranty and outside work earn nothing. A comeback is counted against the mechanic of the first job. Only for people who may see cost.

## 6.14 Rules

1. Nothing is charged that the customer did not approve when estimates are on. The invoice builder (`WorkshopInvoiceService::billable`) includes only approved lines.
2. Parts leave stock only at hand-over; estimate lines never move stock.
3. A job cannot be finished with parts still *Wanted* or requests still open unless a manager marks them not needed.
4. Photos and signatures are stored locally under the branch; backups include them.
5. Every status change, approval and hand-over records who and when (audit trail).

## 6.15 Tests

`BookingFlowTest` (capacity, kit parts kept aside, arrival creates job, no-show) · `EstimateApprovalTest` (unapproved lines not invoiced, extra estimate blocks, declined lines become advised work) · `ClockingTest` (one job at a time, efficiency maths) · `PartsForJobsTest` (queue, hand-over posts stock, wanted → order → arrival keeps aside, bought-nearby keeps the order rule, count sheet explains differences) · `OutsideWorkTest` (creates a bill, shows in costing) · `FollowUpTest` (due lists, comeback flag) · browser pass of the ten steps on a tablet-width screen.
