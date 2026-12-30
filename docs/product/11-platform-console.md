# 11. Platform console — our side: customers, plans, rules, billing (Phase 11)

> Part of the [product plan](README.md). Status: built 2026-12-22 (card provider, shared catalogues and moving a shop to another server are still open). Tasks: [tasks/14-platform-console.md](../tasks/14-platform-console.md).
> For our own staff only. Separate address, login and database tables from every customer.

## 11.1 Purpose

The place where we run SparesPro as a business: who our customers are, what they pay, what they may use, who is late, who needs help. **Prices, limits and rules change here without a programmer.**

## 11.2 Menu

1 **Today** · 2 **Businesses** · 3 **Money** (invoices, payments, late) · 4 **Plans and add-ons** · 5 **Rules** · 6 **Help requests** · 7 **Health** · More: Announcements · Partners · Discounts · Updates · Shared catalogues · Our staff · What we did (audit)

## 11.3 Today

Monthly income and its change · new, lost and trial businesses · trials ending this week · late payments · businesses with a red System check · businesses gone quiet (no sale in 7 days) · open help requests. Each figure opens its list. "Gone quiet" matters most: a shop that stops using the system is about to cancel, and a call this week can save it.

## 11.4 Businesses

One page per business: plan, add-ons, status, branches and users against limits, last activity, version, server, health, payments, notes, help requests.

Actions, each needing a reason and recorded: change plan · extend trial · give an add-on free until a date · pause or resume · send the owner a new login link · ask for support access · back up now · restore to a time (two people) · move to another server · export · close.

## 11.5 Plans and add-ons

A **plan** is data, not code:

| Part | Example |
|------|---------|
| Name, price per month and per year, currency, VAT | Business, R … |
| Price shape | Base price + per extra branch + per extra user |
| Features | Switches from [03](03-business-profile.md): on, available as add-on, or not available |
| Limits | Branches, users, storage, SMS per month, documents per month |
| Trial | Days, card needed or not |

**Versions.** Changing a plan makes a new version. Existing customers stay on theirs until we move them, with notice. A price rise can never happen to them by accident.

**Add-ons** ([07](07-add-ons-catalogue.md)) are bought by the owner in *My plan*, start at once, and are charged for the part of the month left.

**Limits are kind.** At 80 % the owner is told. At 100 % the *next* branch or user is refused, with the upgrade price shown. A sale is never refused because of a limit.

**How a feature is decided:** the plan allows it → the owner switched it on → the branch uses it → the person has permission. Four gates, always in that order, all through `FeatureService`.

## 11.6 Rules

Rules we set, with a default, and an exception for one plan or one business:

| Rule | Starting value |
|------|----------------|
| Trial length | 14 days |
| Remind before payment is due | 7 and 1 days |
| Try a failed payment again | after 1, 3 and 7 days |
| Days late before *limited* | 14 |
| Days late before *paused* | 45 |
| Keep data after closing | 90 days |
| Longest support access | 24 hours |
| Discount our staff may give without approval | 10 % |
| Offline copy on a till expires after | 7 days |

**What each status allows**

| Status | Sell and take money | New orders, jobs, changes | Read, print, export | Owner sees |
|--------|:---:|:---:|:---:|------|
| Trial, Active | ✅ | ✅ | ✅ | nothing |
| Payment late | ✅ | ✅ | ✅ | friendly note, owner only, never at the till |
| Limited | ✅ | ✗ | ✅ | clear band with *Pay now* |
| Paused | ✗ | ✗ | ✅ | *Pay now* and *Download my data* |
| Closed | ✗ | ✗ | download only until the end date | |

Status is worked out by one service (`SubscriptionService`) from dates and payments. Paying restores everything within a minute.

## 11.7 Our money

- Monthly or yearly invoices in the owner's *My plan* and by email, as tax invoices with our VAT number once we are VAT-registered.
- **Ways to pay:** bank transfer with a reference, from day one; card charged every month; debit order later. Many small shops will want transfer, so it must work well: load our bank statement and match payments by reference.
- **Payment provider behind one interface** (`PaymentGateway`), so it can be changed. Candidates in South Africa: Paystack, Peach Payments, PayFast, and Netcash for debit orders. Fees and monthly-charge support differ between them and change often: **get written quotes and test one real recurring charge before choosing** (decision D13).
- We never store card numbers. The provider holds them and gives us a token.
- Provider messages are checked for a genuine signature and handled once, even when sent twice.
- Part-month charges when upgrading; downgrades start next month; refunds and credits need a reason; discounts by code, amount or months.
- Income report by plan, partner and month; export to our own accountant.

## 11.8 Help and health

- **Help requests** arrive from the *Get help* button with the screen, version and System check result attached.
- **Health** lists every business: version, last backup, last check, errors, queue. Red ones first.
- **Announcements** by plan, place or version: planned maintenance, new features.

## 11.9 Partners

Wholesalers, resellers and accountants get a limited login: only their own businesses, no business data, their commission statement. Their logo and catalogue can be loaded when a shop signs up through their link.

## 11.10 Shared catalogues

Car makes, models, engines and part types are kept once by us and sent to businesses as updates. The business's own changes always win. A wholesaler's catalogue goes only to shops that wholesaler allows.

## 11.11 Our staff

| Role | May |
|------|-----|
| Owner | Everything |
| Billing | Invoices, payments, discounts within the limit |
| Support | See businesses, ask for access, answer requests |
| Technical | Health, updates, servers, restore (with a second person) |
| Partner | Their own businesses only |

Two-step login for everyone. Every action is kept: who, when, why, before, after.

## 11.12 Tests

`PlanChangeTest` (part-month charge, downgrade next month, old version kept) · `SubscriptionStatusTest` (every step of §11.6; a late shop can still sell) · `PaymentWebhookTest` (forged, repeated, out of order) · `LimitTest` (branch refused, sale never refused) · `PlatformAccessTest` (no console page opens with a business login or the reverse; support cannot enter without permission) · `PartnerScopeTest`.
