# 16. Settings register: who owns each setting, and does it work

> Part of [14 Zimbabwe, settings and tax](14-zimbabwe-settings-and-tax.md). Checked 2026-12-22 against `config/settings_registry.php` (100 settings). **Proposed: the "Owner" column is what the plan would make true, not what is true today.**

## How it was checked

Every key was searched for in the code, including keys that are built from parts (`feature.*`, `rules.*`, reminder texts). This proves whether a setting is **read**. It does not prove that the result is right: that is the *settings test* of Phase 19, where each setting is changed and the outcome checked.

| Result | Settings |
|---|--:|
| Read by the code | 72 |
| Saved and shown on a settings screen, but nothing obeys it | 10 |
| No code reads it: changing it does nothing | 18 |

| Owner (proposed) | Settings |
|---|--:|
| Business | 48 |
| Business + branch | 41 |
| Country | 4 |
| Platform | 7 |

**Platform** = only us, in the console. **Country** = we publish it, every shop in that country follows. **Business** = the owner. **Business + branch** = the owner, with a different value per branch if wanted.

## Business

| Setting | What it is | Owner | Today | Work |
|---|---|---|---|---|
| `business.type` | What this business does | Business | read by the code |  |
| `feature.sales.counter` | We sell parts over the counter | Business + branch | read by the code |  |
| `feature.sales.orders` | We keep parts aside for customers (customer orders) | Business | read by the code |  |
| `feature.sales.laybys` | We sell on lay-by | Business | read by the code |  |
| `feature.sales.deliveries` | We deliver goods | Business | read by the code |  |
| `feature.sales.specials` | We run specials | Business | read by the code |  |
| `feature.sales.loyalty` | We give loyalty points | Business | read by the code |  |
| `feature.buy.imports` | We import from other countries | Business | read by the code |  |
| `feature.business.companies` | We have more than one company | Business | read by the code | Phase 18.2 |
| `companies.transfer_markup_pct` | What a sister company pays on top of the cost | Business + branch | read by the code | Phase 18.2 |
| `feature.business.approvals` | Large amounts need the yes of more than one person | Business | read by the code | Phase 18.4 |
| `feature.money.departments` | We want to see the result of each department | Business | read by the code | Phase 18.5 |
| `feature.money.budgets` | We make a budget | Business | read by the code | Phase 18.5 |
| `feature.money.assets` | We keep a list of things we own | Business | read by the code | Phase 18.5 |
| `feature.money.standing_entries` | Entries that repeat, costs paid ahead, bills still to come | Business | read by the code | Phase 18.5 |
| `security.two_step_for` | Who must use a code from the phone | Business | read by the code | Phase 18.7 |
| `security.most_places` | Signed in at most in how many places | Business | read by the code | Phase 18.7 |
| `security.idle_minutes` | Sign out after how many minutes without work | Business | read by the code | Phase 18.7 |
| `security.office_addresses` | Head-office screens only from these internet addresses | Business | read by the code | Phase 18.7 |
| `keep.audit_years` | Who changed what (years) | Business | read by the code | Phase 18.7 |
| `keep.sends_years` | Documents and messages sent (years) | Business | read by the code | Phase 18.7 |
| `keep.customers_years` | Details of customers who no longer come (years) | Business | read by the code | Phase 18.7 |
| `feature.business.work_account` | People sign in with their work account (Microsoft, Google) | Business | read by the code | Phase 18.7 |
| `feature.business.connections` | Other programs work together with SparesPro (webshop, accounting, reports) | Business | read by the code | Phase 18.6 |
| `sales.credit_limit_approval_above` | Credit limit that needs approval | Business | read by the code | Phase 18.4 |
| `rules.credit_limit` | Rule on: credit limit | Business + branch | read by the code | Phase 18.4 |
| `approvals.own_work` | Who may approve can also approve their own work | Business | read by the code | Phase 18.4 |
| `approvals.remind_after_hours` | Ask again for approval after (hours) | Business | read by the code | Phase 18.4 |
| `feature.stock.depot` | One branch or store supplies the others | Business | read by the code | Phase 18.3 |
| `feature.business.franchise` | Shops of other people work under our name | Business | read by the code | Phase 18.3 |
| `feature.stock.multi_branch` | We move stock between branches | Business | read by the code |  |
| `feature.stock.serials` | We track serial numbers | Business | read by the code |  |
| `feature.workshop` | We repair cars (job cards) | Business + branch | read by the code |  |
| `feature.workshop.warranty` | We claim failed parts back from suppliers | Business | read by the code |  |
| `feature.money.vat` | We are registered for VAT | Business | read by the code |  |
| `feature.money.full_books` | Show the accountant’s screens (journals, trial balance, accounts) | Business | read by the code |  |
| `rules.low_price` | Rule on: low price | Business + branch | read by the code |  |
| `rules.refund` | Rule on: refund | Business + branch | read by the code |  |
| `rules.late_customers` | Rule on: late customers | Business + branch | read by the code |  |
| `rules.requisition` | Rule on: requisition | Business + branch | read by the code |  |
| `rules.orders_from_request` | Rule on: orders from request | Business + branch | read by the code |  |
| `rules.supplier_order` | Rule on: supplier order | Business + branch | read by the code |  |
| `rules.stock_correction` | Rule on: stock correction | Business + branch | read by the code |  |
| `rules.expense` | Rule on: expense | Business + branch | read by the code |  |
| `rules.slip` | Rule on: slip | Business + branch | read by the code |  |
| `setup.skipped` | Set-up steps left for later | Business | read by the code |  |

## General

| Setting | What it is | Owner | Today | Work |
|---|---|---|---|---|
| `general.date_format` | Date display format | Country | **removed**: the country decides | Done 2026-12-22 |
| `general.start_on_own_work` | Start each role on its own work | Business | read by the code |  |
| `general.rows_per_page` | Table rows per page | Business | **removed**: each list has the number that fits it | Done 2026-12-22 |

## Currency

| Setting | What it is | Owner | Today | Work |
|---|---|---|---|---|
| `currency.base` | Base currency (immutable once trading) | Business | **no effect** | Chosen once at set-up, then locked. Today two places hold it: this setting and the Currencies screen; only the screen counts |
| `currency.dual_display` | Dual-currency price display (base + secondary) | Business + branch | **no effect** | Build in Phase 21 |
| `currency.block_sales_without_daily_rate` | Block sales when today's exchange rate is missing | Business + branch | **no effect** | Build in Phase 21 |
| `currency.cash_rounding_step` | Cash rounding step | Business + branch | **no effect** | Build in Phase 21, per currency |

## Tax

| Setting | What it is | Owner | Today | Work |
|---|---|---|---|---|
| `tax.vat_rate_default` | Default VAT rate (%) | Country | read by the code | Dated list per country. After fiscalisation the rates come from ZIMRA |
| `tax.prices_include_vat` | Displayed prices include VAT | - | **taken out 2026-12-22** | Every price a customer sees includes VAT |

## Inventory

| Setting | What it is | Owner | Today | Work |
|---|---|---|---|---|
| `inventory.allow_negative_stock` | Allow negative stock | Business + branch | read by the code |  |
| `inventory.cost_method` | Inventory cost method | Business | **no effect** | Remove: the system only does average cost |
| `inventory.stock_take_variance_recount_value` | Stock count variance requiring recount (value) | Business + branch | read by the code |  |
| `inventory.dead_stock_days` | Dead stock definition (days without movement) | Business | works: Reports › Stock, *Parts that do not move* | Done 2026-12-22 |
| `inventory.health_days`, `inventory.too_little_days`, `inventory.slow_days`, `inventory.too_much_days`, `inventory.order_for_days`, `inventory.clear_out_off_pct` | Stock health: what counts as too little, slow, too much, and what it suggests | Business | works: Stock health | Done 2026-12-22 |
| `inventory.correction_approval_above` | Stock correction that needs approval (value) | Business + branch | read by the code |  |

## Labels

| Setting | What it is | Owner | Today | Work |
|---|---|---|---|---|
| `labels.default_format` | Default label format | Business + branch | read by the code |  |
| `labels.thermal_width_mm` | Label printer: label width (mm) | Business + branch | read by the code |  |
| `labels.thermal_height_mm` | Label printer: label height (mm) | Business + branch | read by the code |  |
| `labels.printer_dpi` | Label/receipt printer resolution (dpi) | Business + branch | read by the code |  |
| `labels.a4_columns` | A4 sheet: labels across | Business + branch | read by the code |  |
| `labels.a4_rows` | A4 sheet: labels down | Business + branch | read by the code |  |
| `labels.a4_margin_mm` | A4 sheet: page margin (mm) | Business + branch | read by the code |  |
| `labels.show_price` | Print the selling price on labels | Business + branch | read by the code |  |
| `labels.max_per_print` | Most labels in one print job | Platform | read by the code |  |

## Sales

| Setting | What it is | Owner | Today | Work |
|---|---|---|---|---|
| `offline.days_allowed` | Days a till may sell without internet | Business | read by the code | The console has its own rule offline_days: ours is the highest, the shop may go lower |
| `offline.full_invoice_over` | Full tax invoice needed above | Country | read by the code |  |
| `sales.max_discount_without_approval` | Max discount without supervisor approval (%) | Business + branch | read by the code |  |
| `sales.auto_price_from_cost` | Auto-price parts from cost | Business | read by the code |  |
| `sales.default_markup_pct` | Default markup over cost (%) | Business + branch | read by the code |  |
| `sales.quote_expiry_days` | Quote validity (days) | Business | read by the code |  |
| `sales.layby_minimum_deposit_pct` | Lay-by minimum deposit (%) | Business + branch | read by the code |  |
| `sales.return_window_days` | Standard return window (days) | Business | works: a later return needs a supervisor; 0 = no limit | Done 2026-12-22 |
| `sales.loyalty_earn_rate` | Loyalty points per 1 unit of base currency spent | Business | works: points with each counter sale to a named customer, back with a return | Done 2026-12-22 |
| `sales.loyalty_expiry_months` | Loyalty points expiry (months) | Business | **removed**: points do not end | Done 2026-12-22 |
| `sales.minimum_markup_pct` | Lowest price: cost plus (%) | Business + branch | read by the code |  |
| `sales.refund_approval_above` | Cash refund that needs approval | Business + branch | read by the code |  |
| `sales.stop_credit_after_days` | Stop account sales after (days late) | Business | read by the code |  |
| `loyalty.enabled` | Loyalty programme enabled | Business | **removed**: the switch *We give loyalty points* does it | Done 2026-12-22 |

## Money

| Setting | What it is | Owner | Today | Work |
|---|---|---|---|---|
| `money.till_float` | Money that stays in the till overnight | Business + branch | read by the code |  |
| `money.shift_show_expected` | Cashiers see what should be in the drawer before they count | Business + branch | works: Money, *Cashier shifts* | Done 2026-12-23 |
| `money.till_bank_when_over` | Say so when the till holds more than | Business + branch | read by the code |  |
| `money.expense_approval_over` | Expense that needs approval | Business + branch | read by the code |  |
| `money.slip_required_over` | Expense that needs a photo of the slip | Business + branch | read by the code |  |
| `money.bill_reminder_days` | Remind us of a repeating bill (days before) | Business | read by the code |  |
| `money.bank_match_days` | Bank: days between our books and the bank | Business | works: Money, *Bank* | Done 2026-12-23 |
| `money.xero_no_tax` | Xero: name of the tax rate for "no tax" | Business | works: Money, *For the accountant* | Done 2026-12-23 |
| `money.statement_day` | Day of the month to send statements | Business | read by the code |  |
| `money.phone_country_code` | Country code for WhatsApp | Country | read by the code |  |
| `money.reminder_friendly` | Friendly reminder | Business | read by the code |  |
| `money.reminder_firm` | Firm reminder | Business | read by the code |  |
| `money.reminder_final` | Last reminder | Business | read by the code |  |
| `money.daily_summary_to` | Send the day in short to (email) | Business | read by the code |  |
| `money.daily_summary_time` | Send it at | Business | read by the code |  |

## Purchasing

| Setting | What it is | Owner | Today | Work |
|---|---|---|---|---|
| `buy.price_jump_pct` | New supplier prices: look twice at a rise of more than (%) | Business | works: Buy, *Supplier prices* | Done 2026-12-23 |
| `purchasing.requisition_approval_above` | Value of a purchase requisition that needs approval | Business + branch | read by the code |  |
| `purchasing.po_approval_threshold` | Order value requiring second approval | Business + branch | read by the code |  |
| `purchasing.grn_over_receive_tolerance_pct` | Extra goods allowed when receiving (%) | Business | read by the code |  |
| `purchasing.invoice_match_tolerance_pct` | Supplier invoice: allowed difference (%) | Business | read by the code |  |
| `purchasing.auto_requisition_on_reorder` | Auto-create requisitions at lowest quantity | Business + branch | **removed**: *What to order* makes the orders | Done 2026-12-22 |

## Customers & Credit

| Setting | What it is | Owner | Today | Work |
|---|---|---|---|---|
| `credit.overdue_hold_days` | Auto-hold customers overdue beyond (days) | Business | **no effect** | Remove: same as sales.stop_credit_after_days |
| `credit.over_limit_hold_pct` | Auto-hold at % of credit limit | Business | **removed**: above the limit nothing can be bought on account anyway | Done 2026-12-22 |
| `credit.statement_day` | Monthly statement day | Business | **no effect** | Remove: same as money.statement_day |

## Workshop

| Setting | What it is | Owner | Today | Work |
|---|---|---|---|---|
| `workshop.promised_time_reminder_mins` | Warn when a car is not finished (minutes before it is promised) | Business + branch | works | — |
| `workshop.hours_per_day` | Hours one mechanic works in a day | Business + branch | works | — |
| `workshop.target_utilisation_pct` | How much of that day to book (%) | Business + branch | works | — |
| `workshop.reminder_days_before` | Remind this many days before a service is due | Business | works | — |
| `workshop.how_was_it_days` | Ask how it was after this many days | Business | works | — |
| `workshop.ask_again_days` | After asking, wait this many days before a car shows again | Business | works | — |
| `workshop.follow_up_months` | Stop asking after this many months | Business | works | — |
| `workshop.message_service` | WhatsApp message: due for a service | Business + branch | works | — |
| `workshop.message_advised` | WhatsApp message: work we advised | Business + branch | works | — |
| `workshop.message_how` | WhatsApp message: how it was | Business + branch | works | — |
| `workshop.message_licence` | WhatsApp message: licence disc | Business + branch | works | — |
| `workshop.incentive_per_sold_hour` | A mechanic earns for each hour sold | Business | works | — |
| `workshop.incentive_pct` | And of the labour sold above the target (%) | Business | works | — |
| `workshop.incentive_target` | Labour each mechanic must sell in a month first | Business | works | — |
| `workshop.checkin_checklist` | Questions when a car comes in | Business + branch | works | — |
| `workshop.final_checklist` | Check these before a car leaves | Business + branch | works | — |
| `workshop.booking_message` | WhatsApp message the day before a booking | Business + branch | works | — |
| `workshop.scope_growth_approval_pct` | Ask the customer again when a job grows by more than (%) | Business | works | — |
| `workshop.inspection_fee_code` | Inspection fee: code of the labour price | Business + branch | works | — |
| `workshop.estimate_message` | WhatsApp message with an estimate | Business + branch | works | — |
| `workshop.estimate_terms_text` | Text at the bottom of an estimate | Business + branch | works | — |
| `workshop.comeback_window_days` | Comeback window (days) | Business | works | — |

## Documents

| Setting | What it is | Owner | Today | Work |
|---|---|---|---|---|
| `documents.invoice_footer_text` | Invoice footer text | Business + branch | read by the code |  |
| `documents.quote_terms_text` | Quote terms text | Business | **shown only** | Connect: saved on its screen, nothing obeys it |
| `documents.receipt_copies` | Thermal receipt copies | Business + branch | **shown only** | Connect: saved on its screen, nothing obeys it |

## Notifications

| Setting | What it is | Owner | Today | Work |
|---|---|---|---|---|
| `notifications.low_stock_email` | Email buyers on low stock | Business + branch | **removed**: under *Alerts* you choose who is told, and how | Done 2026-12-22 |
| `notifications.sms_monthly_cap` | SMS monthly cap per branch | Platform | **shown only** | Connect: saved on its screen, nothing obeys it |

## Security

| Setting | What it is | Owner | Today | Work |
|---|---|---|---|---|
| `security.password_min_length` | Minimum password length | Business | read by the code | We set the lowest allowed value; the shop may be stricter |
| `security.password_require_mixed_case` | Require upper & lower case | Business | read by the code | We set the lowest allowed value; the shop may be stricter |
| `security.password_require_number` | Require a number | Business | read by the code | We set the lowest allowed value; the shop may be stricter |
| `security.password_expiry_days` | Password expiry (days, 0 = never) | Business | read by the code | We set the lowest allowed value; the shop may be stricter |
| `security.max_failed_attempts` | Max failed logins before lockout | Business | read by the code | We set the lowest allowed value; the shop may be stricter |
| `security.lockout_minutes` | Lockout duration (minutes) | Business | read by the code | We set the lowest allowed value; the shop may be stricter |

## Communications

| Setting | What it is | Owner | Today | Work |
|---|---|---|---|---|
| `comms.email_from_name` | Email "from" name | Business + branch | **shown only** | Connect: saved on its screen, nothing obeys it |
| `comms.email_from_address` | Email "from" address | Platform | **shown only** | Ours when hosted; the shop sets only the reply-to address |
| `alerts.margin_pct` | Alert: a part earned less than this part of its price (%) | Business | works: My business, *Alerts* | Done 2026-12-23 |
| `alerts.refund_above` | Alert: cash given back above | Business | works: My business, *Alerts* | Done 2026-12-23 |
| `alerts.correction_above` | Alert: stock correction worth more than | Business | works: My business, *Alerts* | Done 2026-12-23 |
| `alerts.price_change_pct` | Alert: selling price changed by more than (%) | Business | works: My business, *Alerts* | Done 2026-12-23 |
| `alerts.till_short_above` | Alert: drawer or petty cash short by more than | Business | works: My business, *Alerts* | Done 2026-12-23 |
| `alerts.open_from` | Alert: people start working at | Business | works: My business, *Alerts* | Done 2026-12-23 |
| `alerts.open_until` | Alert: people stop working at | Business | works: My business, *Alerts* | Done 2026-12-23 |
| `alerts.off` | Alerts that are switched off | Business | works: My business, *Alerts* | Done 2026-12-23 |
| `alerts.email` | Send alerts by email too | Business | works: My business, *Alerts* | Done 2026-12-23 |
| `comms.links_outside` | Customers can open links to this system from outside the shop | Ours | works: *Send* on every document | Done 2026-12-23 |
| `portal.link_days` | A new login link for online orders works for (days) | Business | works: *Online orders* | Done 2026-12-23 |
| `portal.low_stock` | Online, a part is Low from this many | Branch | works: the trade portal | Done 2026-12-23 |
| `comms.link_days` | A link to a document works for (days) | Business | works: *Send* on every document | Done 2026-12-23 |
| `comms.text_invoice` | Message with an invoice | Business + branch | works: *Send* on every document | Done 2026-12-23 |
| `comms.text_quote` | Message with a quote | Business + branch | works: *Send* on every document | Done 2026-12-23 |
| `comms.text_credit` | Message with a credit note | Business + branch | works: *Send* on every document | Done 2026-12-23 |
| `comms.text_statement` | Message with a statement | Business + branch | works: *Send* on every document | Done 2026-12-23 |
| `comms.text_order` | Message with an order to a supplier | Business + branch | works: *Send* on every document | Done 2026-12-23 |
| `comms.sms_enabled` | SMS notifications enabled | Business + branch | **shown only** | Shop switch; the SMS account is ours |
| `comms.sms_sender_id` | SMS sender ID | Business + branch | **shown only** | Connect: saved on its screen, nothing obeys it |

## Operations

| Setting | What it is | Owner | Today | Work |
|---|---|---|---|---|
| `backup.retention_days` | Keep backups for (days) | Platform | read by the code |  |
| `backup.max_age_hours` | Backup considered stale after (hours) | Platform | read by the code |  |
| `ops.scheduler_stale_minutes` | Scheduler heartbeat stale after (minutes) | Platform | read by the code |  |
| `ops.disk_warn_free_pct` | Warn when free disk below (%) | Platform | read by the code |  |

## Already in the console (`config/platform.php`): all Platform

Trial length, invoice and reminder days, retry days, days until limited and paused, days data is kept, support hours, staff discount, quiet days, offline days; our name, address, VAT number, VAT rate, bank, terms and privacy; plan limits. Our VAT rate should follow the country list instead of its own box.

## Written into the code today (to become settings)

| What | Where | Becomes | Owner | Phase |
|---|---|---|---|--:|
| Account numbers (`1110`, `1210`, `2210`…): 79 places in the services and controllers | `SalesPostingService`, `ArReceiptService`, `ApPaymentService`, `GrnPostingService`, `JobCardService` and others | A posting map: *till*, *bank*, *customers owe*, *VAT on sales*… | Business | 19 |
| Ways to pay (cash, card, eft, account): fixed lists in 9 checks and most payment screens | `PointOfSaleController`, `CashupService`, `PaymentPanel.jsx`… | A list of ways to pay, each with currency, account and ZIMRA type | Country brings it, Business edits | 21 |
| Lowest supplier-invoice tolerance of 10.00 | `SupplierInvoiceService` | Setting next to the percentage | Business | 19 |
| Number and date style `en-ZA` in 15 files | `MoneyDisplay.jsx`, `posMath.js`… | Style of the country | Country | 20 |
| `R` typed on the till price box, lay-by buttons, console and our invoices | `CartPanel.jsx`, `Laybys/Show.jsx`, `Console/kit.jsx`, `platform/*.blade.php` | Symbol of the currency | from Currency | 20 |
| Bank account form starts at `USD`; emergency currency is `ZAR` | `Bank/Index.jsx`, `HandleInertiaRequests` | Base currency | from Currency | 20 |
| Clock is `UTC` for everybody | `config/app.php` | Time zone. Zimbabwe is two hours ahead: a sale before 02:00 gets yesterday's date, and ZIMRA wants local time | Country | 20 |
| New business starts in `South Africa`; base currency `ZAR` | `config/setup.php`, `CurrencySeeder` | Country chosen at sign-up | Country | 20 |
| POPIA wording, keep records 5 years | `ForgetCustomer`, `CustomerController` | Name of the privacy law, years to keep | Country | 20 |
| Cash forecast: 30 days, lost after 90, late money after 14 | `CashForecastService` | Settings | Business | 19 |
| Order drafts are stale after 7 days | `HealthCheckRunner` | Setting | Business | 19 |
| Licence limited after 14 days | `LicenceService` | Follows the console rule | Platform | 19 |
| Rows per list (53 lists), date formats (63 places) | controllers, print templates | The two settings that exist already | Business / Country | 19 |
| Rand in help pages and promotions | `resources/guides`, `Promotions/Index.jsx` | Neutral words or the currency | — | 20 |

**Stays in the code on purpose:** barcode patterns, label geometry, security lists, the order of job steps, and the rule that debits equal credits. These are how the system works, not choices of a business.
