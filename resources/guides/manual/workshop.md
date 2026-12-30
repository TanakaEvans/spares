# Workshop

**Book → Check in → Estimate → Yes → Mechanic → Work → Parts → More work → Check → Invoice → Follow up.** Each job tells you the next step. Steps you don't use are switched off under [**My business → What we do**](route:admin.business-profile.index).

## How a job flows between modules

```
Customers  ─► car owner / their car
                    ↓
    Workshop ─► job card ── (labour) ── (parts from Stock)
                    ↓
       parts short?  →  What to order (Buy)
                    ↓
         Workshop invoice (Sell)
                    ↓
         Receipt or account (Money)
```

## 1. Book the car

[**Workshop → Bookings**](route:workshop.bookings.index) → **Book in a car**. You see how many hours are free on each day. Parts of a service kit are kept aside for the booking.
A car that just comes in needs no booking — open a [**job card**](route:workshop.jobs.index) direct.

## 2. The car is here

Press **Car is here**, then **Check the car in**: what's inside, fuel, marks on the body. The customer signs on the screen.

## 3. Make the estimate

Choose the work and the hours; add the parts. While they are *estimates*, nothing leaves stock and nothing is charged yet.

## 4. The customer says yes

Send the estimate by WhatsApp or print it. Write down who said yes to what and how. What they didn't want is remembered for next visit.

## 5. Choose a mechanic

Assign a mechanic on the job. [**Today's board**](route:workshop.board) shows who has how much to do.

## 6. Work

The mechanic opens [**My jobs**](route:workshop.my-jobs.index) on a phone or tablet — **Start**, **Pause**, **Finished**. Time is counted.

## 7. Parts

[**Parts for jobs**](route:workshop.parts.index) lists what the mechanics need.

- **Not in stock?** Put it on *What to order* — the buyer sees it against the job.
- **Bought nearby for this job?** Press **Bought for this job** — the cost lands on the job and a bill goes to the supplier.
- **Not used?** Press **Put back** — stock returns.
- **Another business does part of it** (wheel alignment, panel beating)? Press **Another business does it**; when their bill comes, press **Bill came**.

Issuing a part writes `JOB_CARD_OUT` on the stock ledger and `COGS` to the books at once.

## 8. More work found

Add it with **Ask the customer first**. It is not charged until the customer says yes.

## 9. Check, invoice, hand over

Go through the **Final check**, then **Make invoice and take payment**. Parts have already costed at issue, so the invoice posts revenue only (parts → sales, labour → labour revenue). A fleet or insurance pays? Set the *billed-to* party. Record who fetched the car.

## 10. Follow up

[**Follow-ups**](route:workshop.follow-ups.index) shows whose service is due, which work was put off, and who to call to ask how it was.

## Workshop-only businesses

Switch off the counter under *What we do*. You can still buy a part for a job and charge for it without running a parts list.

## Warranty claims

A part fails within warranty → [**Warranty claim**](route:workshop.warranty.index) to the supplier.

## See a mechanic's work

Open any [**mechanic**](route:workshop.technicians.index) for their jobs, hours and productivity.

## What's in the Workshop menu

- **Workshop overview** — [Dashboard](route:workshop.dashboard) · [Appointments & calendar](route:workshop.bookings.index) · [Workshop activity](route:workshop.activity).
- **Cars coming in** — [Vehicle reception](route:workshop.reception) · [Job cards](route:workshop.jobs.index) · [Work board](route:workshop.board).
- **Inspection & quotations** — [Inspections & diagnosis](route:workshop.inspections.index) · [Quotations & estimates](route:workshop.estimates.index) · [Pending customer approvals](route:workshop.estimates.waiting).
- **Doing the work** — [Parts & materials](route:workshop.parts.index) · [Technician schedule](route:workshop.schedule) · [Assignments](route:workshop.assignments.index) · [My jobs](route:workshop.my-jobs.index) · [External services](route:workshop.outside.index).
- **Done & collection** — [Quality control](route:workshop.quality) · [Ready for collection](route:workshop.ready) · [Vehicle handover](route:workshop.handover.index).
- **Vehicle records** — [Vehicles](route:workshop.vehicles.index) · [Service history](route:workshop.history) · [Maintenance reminders](route:workshop.follow-ups.index) · [Warranty claims](route:workshop.warranty.index) · [Comebacks](route:workshop.comebacks).
- **Workshop set-up** (folded) — [Service catalogue](route:workshop.services.index) · [Service packages](route:workshop.packages.index) · [Inspection templates](route:workshop.templates.index) · [Labour rates](route:workshop.labour.index) · [Technicians](route:workshop.technicians.index) · [Bays](route:workshop.bays.index) · [External providers](route:workshop.providers.index) · [Workshop settings](route:admin.settings.workshop).

## What comes after a job

- Parts went → stock dropped ([inventory guide](guide:inventory)).
- Invoiced on account → owed on [Who owes us](route:finance.owed-to-us.index) ([finance guide](guide:finance)).
- Profit on the job → shows in **Workshop → Job profitability** and [reports guide](guide:reports).
