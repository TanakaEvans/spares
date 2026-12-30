# Tasks — Phase 16: Workshop Pro

> Legend: `[ ]` todo · `[~]` in progress · `[x]` done — a task is only `[x]` when code is written, automated tests pass, AND the feature was functionally exercised per [testing-strategy.md](../testing-strategy.md).
>
> **Status: approved 2026-12-22.** Spec: [product/06-workshop-pro.md](../product/06-workshop-pro.md). Needs Phase 10 (switches); uses Phase 13 (bills) and Phase 15 (kits). Blocks are in the order a car moves through the workshop; each is switchable and usable alone.

---

## 16.1 Car history and next service (no switch — improves what exists)
- [x] Car page as a timeline: visits, parts fitted, counter purchases for the car, advised work, warranty claims, kilometres line with a lower-reading flag — done 2026-12-22
- [x] `next_service_date`, `next_service_km`, `licence_expiry` on `customer_vehicles`; set from kit interval or by hand — done 2026-12-22
- [x] Comeback flag using `workshop.comeback_window_days`; *no charge* reason — done 2026-12-22
- [x] Warranty claim form records the failed part (existing gap in tasks/04) — done 2026-12-22
- [x] Tests: history lists every invoiced job; comeback detected; lower kilometres needs a reason — done 2026-12-22

## 16.0 A business that is only a workshop
> Ordered by the owner on 2026-12-22: some customers repair cars and sell no spares. Everything below must also work for the type *Workshop*, with an empty parts list and no counter.
- [x] Buy a part for a job that is on no list: type what it is, what it cost and what the customer pays; the system makes the part, the supplier order, the receipt and the hand-over (16.2 *Bought for this job*) — done 2026-12-22
- [x] The customer brings the part: written on the job, never in stock, never charged — done 2026-12-22
- [x] Workshop opens first: role landing, Home buttons and first steps speak of cars and jobs, not of a first sale — done 2026-12-22
- [x] Menus of Sell, Buy and Stock are short for this type; nothing asks for a counter (new switch `stock.shelves`) — done 2026-12-22
- [x] Tests: `WorkshopOnlyTest` — a new workshop with no parts takes in a car, buys a part, fits it, invoices and is paid; System check green — done 2026-12-22

## 16.2 Parts for jobs (`workshop.storeroom_issues`)
### Backend
> Built 2026-12-22. The states are stored as `requested`, `wanted`, `arrived`, `issued`, `returned`, `not_needed`, `brought`. A hand-over is one step, so nothing can be half-handed and a count is never blocked; the sheet says what was kept aside and what left after the count began.

- [x] Request states on `job_card_parts`: `requested → handed_over` / `wanted → arrived → handed_over` / `put_back` — done 2026-12-22
- [x] `JobPartsService`: ask (by car fitment, scan or kit), hand over (posts `JOB_CARD_OUT`), mark wanted (adds an urgent tagged line to What to order), on GRN receipt keep aside for the job and notify — done 2026-12-22
- [x] *Bought for this job*: one screen that creates the supplier order, the receipt and the hand-over in one transaction (order rule kept) — done 2026-12-22
- [x] Other branches' stock with *Ask branch to send* (creates a transfer) — done 2026-12-22
- [x] Sundries line from `workshop.sundries_pct`, capped by `workshop.sundries_max` — done 2026-12-22
- [x] Job cannot finish with open requests unless a manager marks them not needed — done 2026-12-22
### Frontend
- [x] **Parts for jobs** queue in Workshop and Stock menus: scan to hand over, waiting time, shelf — done 2026-12-22
- [x] Job card parts panel shows the state of each request — done 2026-12-22
### Stock counts
- [x] Count sheet shows *kept aside for jobs* and *handed to open jobs since the count started*; saving blocked while requests for counted parts are half-handed — done 2026-12-22
### Tests
- [x] `PartsForJobsTest`: queue order; hand-over posts stock; wanted → order → arrival keeps aside and notifies; bought-nearby creates order + receipt; count sheet explains a difference — done 2026-12-22

## 16.3 Mechanics: My jobs and clocking (`workshop.clocking`)
- [x] Mechanic PIN (hashed) on `technicians`; workshop-device login role limited to `workshop.my-jobs.*` — done 2026-12-22
- [x] **My jobs** screen for tablet and phone: Start, Pause (reason), Finish, I need a part, I found more work (text + photo) — done 2026-12-22
- [x] `ClockingService` writes `technician_time_logs`; one running job per mechanic; day start and end — done 2026-12-22
- [x] Efficiency and use-of-time on the mechanic's page and workshop report; job costing uses clocked hours when on — done 2026-12-22
- [x] Tests: `ClockingTest` — starting one pauses another; maths; PIN wrong three times locks for a minute — done 2026-12-22

## 16.4 Estimates and approval (`workshop.estimates`)
### Backend
- [x] Migrations: `job_card_estimates`; `estimate_id`, `approved` on labour and part lines; `vehicle_advised_work` — done 2026-12-22
- [x] Job flow gains `estimate_sent`, `approved`; short path kept when the switch is off — done 2026-12-22
- [x] `EstimateService`: build, send (print / WhatsApp text), record yes or no (who, how, when), extra estimate on a running job (locks extra lines), declined lines become advised work — done 2026-12-22
- [x] `WorkshopInvoiceService::billable()` includes only approved lines when the switch is on — done 2026-12-22
- [x] Deposit against a job through Money received; comes off the invoice — done 2026-12-22
- [x] Inspection fee when the customer says no (`workshop.inspection_fee_code`) — done 2026-12-22
### Frontend
- [x] Estimate panel on the job card with `NextStep` (*Send estimate* → *Customer said yes*) — done 2026-12-22
- [x] Estimate print template (shared header and stamp) — done 2026-12-22
### Tests
- [x] `EstimateApprovalTest`: unapproved lines not invoiced and never move stock; extra estimate blocks; decline creates advised work; deposit deducted — done 2026-12-22

## 16.5 Check-in and final check (`workshop.checklists`)
- [x] Checklist templates (two settings, one question on each line, instead of a screen of its own); `workshop.checkin_checklist`, `workshop.final_checklist` — done 2026-12-22
- [x] `job_card_checks`, photos in `job_card_notes`; camera upload from tablet or phone; local storage included in backups — done 2026-12-22
- [x] Marks on a car outline; fuel level; customer signature on screen — done 2026-12-22
- [x] Licence-disc scan fills plate, VIN, make, model, colour, expiry (parser for the disc's 2D barcode text; typing still works) — done 2026-12-22
- [x] Final check required before *Job finished* — done 2026-12-22
- [x] Prints: check-in sheet, job card, release note — done 2026-12-22
- [x] Tests: disc parser on sample strings; final check gate; photos stored under the branch — done 2026-12-22
- [ ] Try the licence disc with a real scanner and a real disc (only made-up codes were tested)
- [ ] Read the disc with a phone camera

## 16.6 Bookings (`workshop.bookings`)
- [x] Bookings kept as job cards with status `booked` (spec §6.3, as built); `BookingService` (capacity from mechanics × `workshop.hours_per_day` × `workshop.target_utilisation_pct`; keep kit parts aside for the date; missing parts to What to order with date needed) — done 2026-12-22
- [x] **Bookings** day and week views; capacity bar; *Car is here* creates the job card; *Did not come* — done 2026-12-22
- [x] *Remind tomorrow's customers* list with WhatsApp messages — done 2026-12-22
- [x] Tests: `BookingFlowTest` — capacity warning; parts kept aside and released on cancel; arrival carries everything to the job; no-show count — done 2026-12-22

## 16.7 Board
- [x] Columns per spec §6.8; promised-time colours using `workshop.promised_time_reminder_mins`; filter by mechanic; load strip per mechanic — done 2026-12-22
- [x] **Wall screen** mode (full screen, refreshes by itself) — done 2026-12-22
- [x] Notification `workshop.job_running_late` — done 2026-12-22

## 16.8 Outside work and third-party billing
- [x] Outside-work line on a job (supplier, cost, selling price) creates a bill in Whom we owe (Phase 13); shows in job costing — done 2026-12-22
- [x] `bill_to_customer_id` and required order number for fleet and insurance jobs — done 2026-12-22
- [x] Tests: `OutsideWorkTest` — done 2026-12-22

## 16.9 Follow-ups (`workshop.follow_ups`)
- [x] **Follow-ups** screen, four tabs: Service due · Work we advised · How was it? · Licence disc expiring; WhatsApp message and *Book them in* on each row; contact logged to Calls and notes — done 2026-12-22
- [x] Nightly job builds the lists; setting `workshop.reminder_days_before` — done 2026-12-22
- [x] Report: reminders sent → bookings → value — done 2026-12-22
- [x] Tests: `FollowUpTest` — done 2026-12-22

## 16.10 Pay and targets (`workshop.incentives`, optional)
- [x] Incentive report per mechanic from hours sold and the rule in settings — done 2026-12-22

## 16.11 Menus, guides, docs
- [x] `resources/js/nav/workshop.js` per spec §6.2; navigation, search pages, SystemRoute seeds, role grants (new role default: Mechanic) — done 2026-12-22
- [x] Page guides for every new screen; `manual/workshop.md` rewritten around the ten steps — done 2026-12-22
- [x] Update `docs/modules/04-workshop-management/` 4.1, 4.3, 4.4, 4.5; new 4.9 Bookings, 4.10 Estimates, 4.11 Follow-ups; update `docs/workflows/workshop-job-lifecycle.md` — done 2026-12-22
- [x] AGENTS.md current-state entry — done 2026-12-22

## 16.12 Functional pass (tablet-width and desktop, throwaway database)
- [x] One car through all ten steps of spec §6.1, including a part that is not in stock and an extra estimate (`WorkshopTenStepsTest`, and each step in the browser at tablet and phone width) — done 2026-12-22
- [x] Same job with every workshop switch off behaves as today (`JobCardFlowTest`, `test_with_the_switch_off_everything_is_as_before`, `test_switched_off_nothing_changes_but_old_papers_open`) — done 2026-12-22
- [x] Count stock while a job has parts requested (`PartsForJobsTest::test_a_stock_count_explains_what_the_workshop_has`) — done 2026-12-22
- [x] System check green; full suite green (both ways) — done 2026-12-22
