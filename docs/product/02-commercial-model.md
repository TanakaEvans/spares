# 2. Commercial model — how SparesPro earns money

> Part of the [product plan](README.md). Status: proposed. **Updated 2026-12-22: SparesPro is sold as hosted software (SaaS).** Plans, billing and rules are run from the [platform console](11-platform-console.md).
> **Every price below is a starting guess.** Test it with at least five real prospects per segment before publishing a price list. Nothing here is legal or tax advice.

## 2.1 Six ways it earns

| # | Income | When | Notes |
|---|--------|------|-------|
| 1 | **Monthly subscription** per branch, by edition | Every month | The main income. Includes updates and backups check |
| 2 | **Set-up fee** | Once | Install, load their parts/customers/suppliers from Excel, opening stock, printers |
| 3 | **Training** | Once, then refreshers | Half-day per role. The plain screens keep this short, which keeps it profitable |
| 4 | **Add-on packs** | Monthly | Workshop Pro, Trade portal, WhatsApp/SMS, Phone stock count, Accounting export … ([07](07-add-ons-catalogue.md)) |
| 5 | **Usage** | As used | SMS bundles, hosted storage above a limit |
| 6 | **Services** | Per job | Custom reports, data clean-up, hardware (scanners, slip and label printers) supplied at a margin, yearly health visit |

A seventh for later: **partner licences** (wholesalers and resellers, §2.6).

## 2.2 Plans (editions)

Plans are data in the console, not code: names, prices, features and limits below can change without a programmer.

| | **Starter** | **Business** | **Enterprise** |
|---|---|---|---|
| For | One small shop | Shop with workshop, or a few branches | Groups, wholesalers, franchises |
| Branches | 1 | Up to 5 | Unlimited |
| Users | Up to 3 | Up to 15 per branch | Unlimited |
| Sell, Stock, Buy | ✅ | ✅ | ✅ |
| Money centre (who owes us, whom we owe, expenses) | ✅ | ✅ | ✅ |
| Books (VAT, P&L, balance sheet) | ✅ simple view | ✅ | ✅ |
| Kits, special orders, lost sales, exchange charges | ✅ | ✅ | ✅ |
| Workshop (job cards) | Add-on | ✅ | ✅ |
| Workshop Pro (bookings, estimates, reminders, clocking) | — | ✅ | ✅ |
| Branch transfers, group price lists | — | ✅ | ✅ |
| Automatic reports, WhatsApp documents | — | ✅ | ✅ |
| Trade portal, phone stock count | — | Add-on | ✅ |
| Many companies, head-office view, central buying | — | — | ✅ |
| Approvals, budgets, cost centres | — | — | ✅ |
| API, single sign-on, two-step login | — | — | ✅ |
| Support | Office hours, WhatsApp | Office hours, phone, remote | Agreed response times, named contact |

Rule: **money features are never held back from Starter.** Knowing who owes you is the reason a small shop buys.

## 2.3 Price guesses (rand, excluding VAT) — to be tested

| | Starter | Business | Enterprise |
|---|---|---|---|
| Monthly, first branch | R 650 – R 950 | R 1 900 – R 2 900 | Quoted; from about R 2 500 per branch |
| Each extra branch | — | R 1 200 – R 1 800 | Volume scale |
| Set-up | R 3 500 – R 6 000 | R 12 000 – R 25 000 | Project price |
| Training | Included, one half-day | R 2 500 per half-day | Project price |
| Add-on packs | R 150 – R 450 each | R 250 – R 650 each | Mostly included |

How to test: show the Money today page and the till to five shops, state the price, and count who says yes without bargaining. Raise the price until two of five hesitate.

Offer **yearly payment at ten months' price**. Small shops like one payment and it funds the set-up work.

## 2.4 How the product is delivered

| Mode | What it is | Fits | Phase |
|------|-----------|------|:-----:|
| **Hosted (main product)** | We run it. The shop opens its own web address. One database per business | Everyone with ordinary internet | 9–14 |
| **Hosted + selling offline** | The till keeps selling when the line or power to the router drops, and sends the sales later | Every hosted shop | 14 |
| **In the shop (option)** | One PC in the shop is the server, with a licence file | Very poor internet | 14 |

Sign-up, trial, payment and upgrades need no visit from us. That is what makes a small monthly price possible.

**From visitor to paying customer:** try free → set-up steps → first real sale → reminder before the trial ends → pay by transfer or card. Watch where people stop; the step between sign-up and first sale is where most are lost.

## 2.5 What it costs us to serve one customer

Track these from the first paying customer, because they decide whether Starter is worth selling at all:
- Hours to install and load data (target: under 6 for Starter).
- Support messages per month (target: under 4 after month two).
- Hosting, backup, payment-provider and SMS cost per business. Starter must cover these several times over; work it out from the Phase 9 load test before fixing prices.

Phases 11, 12 and 14 build the things that drive these down: self sign-up, the set-up steps, Load from Excel templates, in-app guides and a "send diagnostics" button.

## 2.6 How to reach customers

1. **The pilot shop** — finish the go-live, then (with the owner's written permission) use it as the reference: photos, numbers, a short video. Never use a customer's name or figures in marketing without that permission.
2. **Word of mouth among shops** — a month free for each referral that pays.
3. **Accountants and bookkeepers** — they serve many small shops and suffer from shoeboxes of slips. Give them a read-only login and an export. They recommend what makes their month-end easy.
4. **Wholesalers (the strong channel)** — a wholesaler wants its retail customers to order more and order correctly. Offer the wholesaler a partner edition: their catalogue and prices preloaded, an "order from [wholesaler]" button, and their logo on the setup. The wholesaler pays per shop or subsidises the subscription. One wholesaler can bring dozens of shops.
5. **IT resellers in each province** — they install and give first-line support for a share (20–30 %) of the subscription.
6. **Workshop associations and trade days** — demo Workshop Pro.

## 2.7 Numbers to watch

Trials started · trials that made a first sale · trials that paid · paying branches · monthly income · customers lost per quarter · set-up hours per customer · support messages per customer · add-ons per customer.

## 2.8 Things to settle before selling to a second customer

| Item | Why |
|------|-----|
| **Who owns the software** | Confirm in writing that the first customer bought a licence or a service, not the code. Get advice from a lawyer |
| **Customer contract** | Licence terms, what support covers, what happens to their data if they leave (they get a full export) |
| **POPIA** | The system holds customers' names, phones and cars. Need a privacy notice, an operator agreement for hosted customers, and a breach procedure |
| **Catalogue data rights** | A wholesaler's parts list belongs to the wholesaler. Ship it only to shops that wholesaler allows. Paid catalogues (TecDoc) need a licence |
| **Version control and releases** | The code is not in git today. A product needs tagged releases and a safe update path (Phase 9) |
| **Name and trademark** | Check "SparesPro" is free to use and register it |

## 2.9 Risks

| Risk | Answer |
|------|--------|
| Small shops will not pay monthly | Yearly option; wholesaler-subsidised channel; set-up fee covers our cost |
| Support swallows the margin | Plain screens, guides, wizard, diagnostics; resellers take first line |
| Large customers ask for custom work | Enterprise is quoted; custom work is paid and must fit behind a feature switch |
| A power or disk failure loses a shop's books | Backups and restore drill already exist; every hosted business is backed up off-site every night |
| One fault or outage now affects every customer | Separate databases, updates in waves, offline selling, alarms, practised restore |
| Card or debit-order provider lets us down | One interface, transfer always available, second provider ready |
| One developer | Docs-as-spec and tests already in place; keep both strict so others can join |
