# All Settings Explained

Every number, percentage, day and switch the business runs on. Settings live under **My business → Business rules** ([open](route:admin.settings.index)); each module also has its own slice (Sales, Buying, Stock, Workshop, Money).

Most settings can be set **per branch** — the branch value wins, then the business value, then the default.

> **Where a setting is read:** branch → business → country → platform → default. A change takes effect the moment it is saved. Every change is written to [Audit logs](route:admin.audit-log.index).

---

## Business

| Setting | What it does |
|---|---|
| **What this business does** (`business.type`) | *Spares shop · Workshop · Both*. Hides screens and menus you don't use. Change it on [What we do](route:admin.business-profile.index). |
| **Feature switches** (`feature.*`) | One switch per thing: counter sales, workshop, kits, lay-bys, deliveries, exchange deposits, loyalty, VAT, two currencies, offline till. Off = disappears everywhere. Old documents still open. |

## General

- **Start each role on its own work** (`general.start_on_own_work`, default **on**). Cashier opens on the till, buyer on What to order, mechanic on Today's board. Off: everyone starts on Home.

## Currency

- **Base currency** (`currency.base`, default **ZAR**). The one the books post in. **This setting is read-only on the Settings page.** Change it on [Currencies & Payment Methods](route:admin.currencies.index): press **Make base** on the currency you want, type its code to confirm. Only possible before the first journal has been posted — the option disappears the moment trading begins (changing the base after that would misstate every balance on the ledger). The switch is audited.
- **Show the total in the second currency too** (`currency.dual_display`, per branch). On the till, slips and invoices, at the day's rate.
- **Take other currencies only with today's rate** (`currency.block_sales_without_daily_rate`). On: no sale in a foreign currency without a fresh rate.
- **Cash rounding step** (`currency.cash_rounding_step`, default **0.01**). When small coins are scarce. The difference posts as till over/short.

## Tax

- **Default VAT rate** (`tax.vat_rate_default`, default **15%**). Applied when a part has no specific VAT code.
- **HS code for workshop labour** (`tax.work_hs_code`). Needed on fiscal receipts.
- **Close the fiscal day by itself at** (`tax.fiscal_day_closes`, default **22:00**, per branch). For fiscal receipts.

## Stock

- **Allow negative stock** (`inventory.allow_negative_stock`, default **off**, per branch). Off: sales that would push stock below zero are blocked.
- **Stock count variance requiring recount** (`inventory.stock_take_variance_recount_value`, default **R50**). Line variances above this force a second count.
- **Correction approval above** (`inventory.correction_approval_above`). Write-offs above this need a supervisor.
- **Days to count** — too little / too much / slow / dead / clear-out (`inventory.too_little_days`, `too_much_days`, `slow_days`, `dead_stock_days`, `clear_out_off_pct`). Feed the Stock Health screens.
- **Order for how many days** (`inventory.order_for_days`). What *What to order* suggests ordering for.

## Labels (barcode labels)

- **Default format** (`labels.default_format`). A4 sheet, label printer or 80 mm roll.
- **Printer DPI** (`labels.printer_dpi`, default **203**). The system snaps bar widths to whole printer dots so scanners read them.
- **Thermal width × height** (`labels.thermal_width_mm` / `height_mm`, default **50×30 mm**).
- **Show price on labels** (`labels.show_price`).
- **Most labels per print** (`labels.max_per_print`, default **300**). Larger runs split into batches.

## Sales

- **Auto-price from cost** (`sales.auto_price_from_cost`, default **on**). A part with no price list entry sells at cost × (1 + markup).
- **Default markup** (`sales.default_markup_pct`, default **40%**, per branch). The markup for auto-priced parts.
- **Minimum markup** (`sales.minimum_markup_pct`). The till blocks selling below this.
- **Max discount without approval** (`sales.max_discount_without_approval`). Bigger discounts ask a supervisor to log in on the spot.
- **Refund / credit-limit / stop-credit approvals** (`sales.refund_approval_above`, `credit_limit_approval_above`, `stop_credit_after_days`).
- **Return window** (`sales.return_window_days`). How many days after the sale a return is allowed.
- **Quote expiry** (`sales.quote_expiry_days`). When a quote goes stale.
- **Lay-by minimum deposit %** (`sales.layby_minimum_deposit_pct`).
- **Special order deposit % / hold days** (`sales.special_order_deposit_pct`, `special_order_hold_days`).
- **Exchange deposit expiry** (`sales.deposit_expiry_days`). After this many days, the old-unit deposit is written off.
- **Loyalty earn rate** (`sales.loyalty_earn_rate`).
- **Kit print style** (`sales.kit_print_style`). Show kit lines or only the kit name.

## Buying

- **GRN over-receive tolerance** (`purchasing.grn_over_receive_tolerance_pct`). Over this %, receipt needs approval.
- **Supplier invoice match tolerance** (`purchasing.invoice_match_tolerance_pct` + `invoice_match_min_amount`, default **2% or R10**). Bigger gaps mark the invoice *Does not match*.
- **PO approval threshold** (`purchasing.po_approval_threshold`).
- **Requisition approval above** (`purchasing.requisition_approval_above`).
- **Stale draft days** (`purchasing.stale_draft_days`). After this, a draft PO flags on System check.
- **Buy price jump %** (`buy.price_jump_pct`). When a supplier's cost jumps by more than this, the buyer is alerted.

## Workshop

- **Hours per day** (`workshop.hours_per_day`). For capacity planning.
- **Target utilisation %** (`workshop.target_utilisation_pct`).
- **Comeback window** (`workshop.comeback_window_days`). A car returning within this many days flags as a comeback.
- **Promised time reminder** (`workshop.promised_time_reminder_mins`).
- **Scope growth approval %** (`workshop.scope_growth_approval_pct`). Extra work past this % of the estimate needs the customer's OK.
- **Follow-up months** / **How was it days** / **Ask again days** (`workshop.follow_up_months`, `how_was_it_days`, `ask_again_days`).
- **Reminder days before service** (`workshop.reminder_days_before`).
- **Sundries % / max** (`workshop.sundries_pct`, `sundries_max`). Workshop consumables automatically added.
- **Incentive target / per sold hour / % / target** (`workshop.incentive_*`).
- **Inspection fee code** (`workshop.inspection_fee_code`).
- **Message templates** — booking, estimate, service, how, licence (`workshop.message_*`).
- **Check-in checklist / final checklist / estimate terms** (`workshop.checkin_checklist`, `final_checklist`, `estimate_terms_text`).

## Money

- **Till float** (`money.till_float`). The opening drawer.
- **Till bank-when-over** (`money.till_bank_when_over`). Cashier is told to bank when cash exceeds this.
- **Slip required over** (`money.slip_required_over`). An expense above this needs a photo of the slip.
- **Expense approval over** (`money.expense_approval_over`).
- **Reminder tones** — friendly / firm / final (`money.reminder_friendly`, `reminder_firm`, `reminder_final`). Text sent to debtors at each ageing bucket.
- **Statement day of month** (`money.statement_day`). When monthly statements go out.
- **Bill reminder days** (`money.bill_reminder_days`). Alerts before a supplier bill is due.
- **Daily summary to / time** (`money.daily_summary_to`, `daily_summary_time`). The owner's daily money email.
- **Bank match tolerance days** (`money.bank_match_days`).
- **Shift show expected** (`money.shift_show_expected`). On: cashier sees the expected drawer total during cash-up.
- **Xero no-tax code** (`money.xero_no_tax`). For export.
- **Phone country code** (`money.phone_country_code`).

## Documents

- **Receipt copies** (`documents.receipt_copies`).
- **Invoice footer text** (`documents.invoice_footer_text`). The tagline printed at the bottom of every invoice.
- **Quote terms text** (`documents.quote_terms_text`).

## Communications

- **Email from name / address** (`comms.email_from_*`).
- **SMS enabled** (`comms.sms_enabled`) + **SMS sender id** (`comms.sms_sender_id`).
- **Text templates** — invoice, quote, order, statement, credit (`comms.text_*`). The WhatsApp/SMS wording.
- **Links outside** (`comms.links_outside`). Allow links in messages to the customer.
- **Link validity days** (`comms.link_days`).

## Notifications

- **SMS monthly cap** (`notifications.sms_monthly_cap`). Spend limit for the SMS gateway.

## Alerts

- **Till short above** (`alerts.till_short_above`).
- **Refund above** / **Correction above** / **Margin %** / **Price change %** (`alerts.refund_above`, `correction_above`, `margin_pct`, `price_change_pct`).
- **Email** (`alerts.email`). Who gets alerts.
- **Open from / until** (`alerts.open_from`, `open_until`). Hours when alerts fire.
- **Alerts off** (`alerts.off`). Master switch.

## Security

- **Password min length / mixed case / number** (`security.password_*`). What a new password must contain.
- **Password expiry days** (`security.password_expiry_days`). After this many days, the user must change it.
- **Max failed attempts** (`security.max_failed_attempts`) + **Lockout minutes** (`security.lockout_minutes`). Temporary lockout after too many wrong guesses.
- **Idle minutes** (`security.idle_minutes`). Auto-logout.
- **Two-step for** (`security.two_step_for`). Which users need the code from the phone.
- **Most places** (`security.most_places`). How many places one login may be open at once.
- **Office addresses** (`security.office_addresses`). IP ranges that count as the office.

## Approvals

- **Own work** (`approvals.own_work`). Who may approve their own request.
- **Remind after hours** (`approvals.remind_after_hours`). When a waiting approval nudges again.

## Keep (data retention)

- **Audit years** (`keep.audit_years`). How long the audit log is kept.
- **Customers years** (`keep.customers_years`). Dormant customer anonymisation.
- **Sends years** (`keep.sends_years`). Message history retention.

## Operations

- **Scheduler stale minutes** (`ops.scheduler_stale_minutes`). When the heartbeat is this stale, System check goes red.
- **Disk warn free %** (`ops.disk_warn_free_pct`).
- **Backup max age hours** (`backup.max_age_hours`). Red on System check if the last backup is older.
- **Backup retention days** (`backup.retention_days`). Old backups are pruned after this.

## Offline till

- **Days allowed** (`offline.days_allowed`, default 7). A till with no internet for longer than this stops being trusted.
- **Full invoice over** (`offline.full_invoice_over`). Over this amount, the sale must wait for the connection back.

## Portal

- **Low stock** (`portal.low_stock`). What the customer portal shows as *low*.
- **Link days** (`portal.link_days`).

## Setup

- **Skipped** (`setup.skipped`). The first-steps items you chose to skip.

---

## Where to find a setting

Three ways:

1. **Module-specific** — each module's menu has its own settings page at the bottom: **Sales Settings**, **Purchasing Settings**, **Stock Settings**, **Workshop Settings**, **Money Settings**.
2. **All in one place** — [All Settings](route:admin.settings.index) lists every setting with its description, grouped.
3. **Business rules in plain English** — [Business Rules](route:my-business.rules) puts the approval thresholds and limits as sentences you fill in.

Every change is audited — who, when, before, after — on [Audit logs](route:admin.audit-log.index).
