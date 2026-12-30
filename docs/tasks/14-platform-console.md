# Tasks — Phase 11: Platform console, plans and billing

> Legend: `[ ]` todo · `[~]` in progress · `[x]` done — a task is only `[x]` when code is written, automated tests pass, AND the feature was functionally exercised per [testing-strategy.md](../testing-strategy.md).
>
> **Status: BUILT 2026-12-22, waiting for real hosting and a payment provider.** Spec: [product/11-platform-console.md](../product/11-platform-console.md). Needs Phase 9; plans use the switches of Phase 10.

---

## 11.1 Console base
- [x] Separate address, login, session and layout; roles Owner, Billing, Support, Technical, Partner — done 2026-12-22
- [x] Two-step login compulsory — done 2026-12-22
- [x] Every action audited with a reason — done 2026-12-22
- [x] Tests: `PlatformAccessTest` — no crossing between console and business logins — done 2026-12-22

## 11.2 Plans, add-ons and limits
- [x] `plans`, `plan_versions`, `plan_features`, `addons`, `subscriptions`, `subscription_items`, `business_exceptions` — done 2026-12-22
- [x] Plan editor: price shape, features (on / add-on / no), limits, trial; publishing makes a new version — done 2026-12-22
- [ ] `EntitlementService` feeding `FeatureService`; copy kept in the business database for when the centre is down — built and feeding `FeatureService`; the copy waits: while the register is down no web address can be matched to a shop, so a copy alone helps nobody. Do both together when the register gets its own server
- [x] Limits: told at 80 %, next branch or user refused at 100 %, sale never refused — done 2026-12-22
- [x] Tests: `PlanChangeTest`, `LimitTest` — done 2026-12-22

## 11.3 Businesses
- [x] List with filters (trial, late, quiet, red check, plan, partner) and the business page — done 2026-12-22
- [x] Actions per spec §11.4; restore needs two people — done 2026-12-22
- [x] Nightly `usage_snapshots`: counts only, no business data — done 2026-12-22

## 11.4 Rules and status
- [x] Rules screen with defaults, per-plan and per-business exceptions — done 2026-12-22
- [x] `SubscriptionService` works out the status; `EnforceSubscription` middleware applies the table in spec §11.6 — done 2026-12-22
- [x] Bands and notes for the owner; nothing shown at the till while only late — done 2026-12-22
- [x] Tests: `SubscriptionStatusTest` through every step with a fixed clock — done 2026-12-22

## 11.5 Billing
- [x] Our invoices: gapless numbers, VAT when registered, PDF, email; part-month charges; credits — done 2026-12-22
- [x] Bank transfer: reference per business, load our bank statement, match, confirm — done 2026-12-22
- [ ] `PaymentGateway` interface; written quotes and one live recurring test before choosing the provider (D13) — the interface, the message handler and a test provider are built; quotes and the live test are still to do
- [ ] First card provider: token only, monthly charge, retries, signed messages handled once — waits for the provider (D13)
- [x] Discounts and codes with approval limit — done 2026-12-22
- [x] Income reports and export for our accountant — done 2026-12-22
- [x] Tests: `PaymentWebhookTest`, invoice totals, retry timetable — done 2026-12-22

## 11.6 Sign-up
- [x] Public site: what it does, prices, sign up, find my shop — done 2026-12-22
- [x] Sign-up form → email or phone check → `ProvisionBusiness` → owner's set-up steps — done 2026-12-22
- [x] Protection against robots and throw-away sign-ups; reserved and rude names refused — done 2026-12-22
- [x] Terms and privacy accepted with version and time kept — done 2026-12-22

## 11.7 Support
- [x] Help requests with screen, version and check result — done 2026-12-22
- [x] Support access: ask, approve, time limit, band, blocked actions, entry in the owner's audit trail — done 2026-12-22
- [x] Announcements — done 2026-12-22

## 11.8 Today, Health, partners, shared catalogues
- [x] Today page with quiet-business list — done 2026-12-22
- [x] Health page: version, backup, check, errors, queue — done 2026-12-22
- [x] Partner login, sign-up link, commission statement; `PartnerScopeTest` — done 2026-12-22
- [ ] Shared catalogue updates; the business's own changes win — moved to a later phase

## 11.9 Functional pass
- [ ] Stranger signs up, tries, pays by transfer; another pays by card — covered by `SignupAndHelpTest` and `BillingTest`; still to do by hand with real mail and a real card
- [ ] Upgrade mid-month, buy an add-on, downgrade — covered by `BillingTest`; still to do by hand
- [ ] Late → limited (still sells) → paused → pays → all back within a minute — covered by `BillingTest`; still to do by hand
- [ ] Change a price: existing customers unaffected — covered by `BillingTest`; still to do by hand
- [x] Support enters with permission only — done 2026-12-22

## 11.10 Found while building
- [x] MariaDB changes the first required `timestamp` of a table by itself on every update: `login_links`, `technician_time_logs.clock_on` and `health_check_runs.ran_at` corrected — done 2026-12-22. New tables use `dateTime` for a required moment
- [x] `Back up now` failed on Windows under some web servers (`SystemRoot` missing) — done 2026-12-22
- [ ] The clock of the application is UTC: times printed on slips are two hours behind South Africa, and a sale between midnight and 02:00 falls on the day before. Decide how to move existing records before changing `app.timezone`
- [ ] The trade-off to confirm with the owner: a shop that does not pay can sell for 45 days and read after that (Rules)
