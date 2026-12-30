# 14. Zimbabwe, settings and tax: the plan (Phases 19 to 24)

> Part of the [product plan](README.md). **Status: APPROVED by the owner 2026-12-22, with the advised answer to each decision. Progress: [tasks 23](../tasks/23-zimbabwe-settings-fiscalisation.md).**
> Goes with: [15 Fiscalisation](15-fiscalisation.md) · [16 Settings register](16-settings-register.md) · [tasks 23](../tasks/23-zimbabwe-settings-fiscalisation.md)

## 14.1 What was asked

1. SparesPro is for **Zimbabwe**.
2. Settings are sorted: **ours** (the system administrator's, for everybody) or **the company's**.
3. **Nothing is typed into the code** that could differ between shops, places or years.
4. A **test that every setting really does something**.
5. **Fiscalisation is plug and play**: the customer fills in their details and it works.

## 14.2 What we found (2026-12-22)

**The settings.** There are 100. 72 are read by the code. 10 are saved and shown but nothing obeys them (for example the sender name for email, receipt copies, terms on a quote). 18 do nothing at all (for example two-currency prices, base currency, date format). Full list: [16](16-settings-register.md).

**Ours or theirs.** The console already has our own rules (trial, billing, limits). But values such as backup age, disk warnings and the SMS cap sit among the shop's settings, and there is no place for values of a **country**, such as VAT.

**Zimbabwe.** The product was turned towards South Africa in October. What stands in the way today:

| Gap | Why it matters |
|---|---|
| VAT starts at 15%, one number, no dates | Zimbabwe charges **15.5% since 1 January 2026**. A change must start on a date, and old invoices keep the old rate |
| A sale has no currency | A shop cannot sell in ZiG and US dollars. The daily rates screen exists, but sales do not use it |
| Ways to pay are fixed: cash, card, EFT | No EcoCash or other mobile money |
| The clock is UTC | Between midnight and 02:00 in Harare, a sale gets yesterday's date. ZIMRA wants local time |
| VAT is rounded line by line | ZIMRA works it out on the total for each rate and marks a difference as an error |
| Parts have no HS code and no VAT type | ZIMRA refuses to close the day of a VAT-registered shop without HS codes |
| New shops start as South African, in rand | Wrong from the first minute |

## 14.3 The answer: five levels of settings

```
1 PLATFORM   only us, in the console            backups, server, SMS account, our billing, ZIMRA software details
2 COUNTRY    we publish, all its shops follow   VAT rates with dates, currencies, ways to pay, time zone, words, privacy law
3 BUSINESS   the owner, in My business          company details, prices, approvals, documents, VAT registered or not
4 BRANCH     the owner, only where it differs   address, till float, footer, discount limit, fiscal device
5 THIS PC    the till itself                    printer, label size, offline selling
```

**The order when a value is needed:** branch → business → country → platform starting value.

**Each setting also says who may change it:**

| Kind | Meaning | Example |
|---|---|---|
| **Set by us** | The shop sees it with a lock and the reason | VAT rate, ZIMRA address |
| **Our limit** | The shop may be stricter, never looser | Password length, days offline |
| **Free** | The shop decides; we only give a good start | Markup, quote days |

Shops never see platform settings. In the console we see all levels, who changed what, and *how many shops use their own value*.

**A country is a pack of values.** *Zimbabwe* and *South Africa* come ready. Each value has a start date, an end date and its source. We prepare a change, a second person of ours checks it, and it starts by itself on its date. Every shop gets a note a week before. A shop with its own server gets the packs with each update.

**Why not let each shop type its VAT rate?** Because a law change would then be right in some shops and wrong in others. The shop answers one question: *Are you registered for VAT?*

## 14.4 What each side sees

**Our console, new page *Countries*:** choose a country → VAT rates with dates · currencies · ways to pay · tax office and words on documents · privacy law · fiscalisation (test and live address, our product name and version). Existing page *Rules* gets the server settings.

**The shop, *My business*:** *All settings* is put into groups in the order an owner thinks: Company · Tax and ZIMRA · Money and currencies · Selling · Buying · Stock · Workshop · Documents · Messages · Safety. Each setting shows *From Zimbabwe*, *Your choice* or *Only this branch*, and a way back to the starting value. A setting whose feature is off is hidden.

**New screen *Tax and ZIMRA*:** VAT registered yes or no, numbers, rates in use and since when, and the ZIMRA connection ([15](15-fiscalisation.md)).

## 14.5 The phases

| Phase | Name | What it brings | Done when |
|--:|---|---|---|
| **19** | **Settings put right** | Five levels, locks, console screens; the 28 settings without effect are connected or removed; values typed into the code become settings; the settings test | Every setting has a test that changes it and sees the difference. A new setting without such a test, or a new typed-in value, fails the build |
| **20** | **Country and VAT** | Country packs for Zimbabwe and South Africa; VAT with dates and types (standard, zero, exempt); VAT worked out per rate; local time; HS codes; country chosen at sign-up | A new Zimbabwe shop sells at 15.5% in US dollars without touching a setting; a rate change on a date works by itself; the South African shop's figures do not move by a cent |
| **21** | **Two currencies and ways to pay** | Sell in US dollars or ZiG at the day's rate; both prices shown; EcoCash and others; a till count for each currency; profit or loss on exchange | A ZiG sale, its return and its cash-up balance in both currencies; books stay balanced in the base currency |
| **22** | **Fiscal receipts: the engine** | Fiscal day, receipt chain, signatures, QR code, counters, day report, waiting list; everything against our own copy of ZIMRA's rules | Every rule in ZIMRA's specification has a test; line cut in the middle of a sale loses and doubles nothing |
| **23** | **ZIMRA plug and play** | *Connect to ZIMRA* in five steps, a live status page, warnings before certificates end, our console view of all shops; samples sent to ZIMRA | A person who has never seen it connects a test shop alone, in under ten minutes; **ZIMRA approves our sample documents** |
| **24** | **First shops live** | Two or three friendly shops for one full month, then open to all | Every day of the month closed without an error; the VAT return equals ZIMRA's figures |

**Order.** 19 → 20 → 21 → 22 → 23 → 24. Each one needs the one before it. 21 can be moved after 24 only if the first shops sell in one currency; not advised in Zimbabwe.

**Before kits and Workshop Pro (15, 16)?** Advised. A VAT-registered shop in Zimbabwe may not trade on SparesPro without fiscal receipts, so kits earn nothing there until this is done.

## 14.6 The settings test (Phase 19)

1. **One test for each setting:** set value A, do the thing, see result A; set value B, see result B. *Quote days 7 → the quote ends in 7 days.*
2. **A branch test** for each setting that can differ per branch.
3. **A lock test:** a shop cannot change what is ours, also not by sending the request by hand.
4. **A guard:** a setting without a test fails the build.
5. **A search for typed-in values** (rates, currency signs, account numbers, countries) that fails the build.
6. **A button in the console, *Check settings*,** that shows for a shop what each value is and where it comes from.

## 14.7 Decisions needed

| # | Question | Advice |
|--:|---|---|
| **D16** | Zimbabwe is the starting country; South Africa stays as a second pack so the Limpopo shop goes on unchanged | Yes |
| **D17** | Do this before kits and Workshop Pro (15, 16) | Yes |
| **D18** | VAT rates are set by us, locked for shops | Yes |
| **D19** | Zimbabwe books are kept in US dollars; ZiG sales are changed at the day's rate | Yes. Confirm with an accountant |
| **D20** | Selling without internet with fiscal receipts: which way ([15 §15.8](15-fiscalisation.md)) | Ask ZIMRA before Phase 22 |
| **D21** | Who is the software developer in ZIMRA's eyes: a registered company of ours is needed | Decide now; approval takes time |
| **D22** | Our own invoices to shops: US dollars, and fiscal once we are VAT registered | Yes. Ask an accountant |

## 14.8 Only you can do these

- Write to ZIMRA for entry to the **test environment** and ask the questions in [15 §15.9](15-fiscalisation.md). Start now: it needs nothing from us and we do not control how long it takes.
- Find a **Zimbabwean accountant** to check rates, HS codes and the VAT return.
- Find **two or three friendly shops**, at least one registered for VAT.

## 14.9 Risks

| Risk | Answer |
|---|---|
| ZIMRA approval is slow or comes for each shop separately | Ask first; build the engine meanwhile; the shop's wait is shown honestly |
| ZIMRA changes its specification (v7.2 today) | All ZIMRA code sits in one part, and its version is a platform setting |
| Budget 2027 measures change the figures | Dated values: we add the new one when it is law |
| A mistake in a country pack hits every shop | Second person checks, starts on a date, one press back to the previous version |
| The South African shop changes by accident | A before-and-after comparison of its figures is part of Phase 20 |

## 14.10 Sources (read 2026-12-22)

- VAT 15.5% from 1 January 2026: [MMM Law](https://www.mmmlawfirm.co.zw/taxes-in-zimbabwe-value-added-tax-changes-for-2026/), [LookupTax](https://www.lookuptax.com/tax-changes/zimbabwe/vat-rate-15-5). To be confirmed against the Finance Act by the accountant.
- Budget 2027, **proposals only**: transfer tax (IMTT) 1.25% on ZiG and 1.75% on foreign currency; one VAT return for all currencies; no change to the VAT rate found. [Lucent](https://lucent.co.zw/tax/unpacking-the-2027-national-budget-major-tax-highlights-and-what-they-mean-for-zimbabwe/), [Regfollower](https://regfollower.com/zimbabwe-proposes-personal-tax-relief-and-new-corporate-tax-incentives-in-2027-budget/).
- ZIMRA: see [15 §15.10](15-fiscalisation.md).
- **Not confirmed:** whether the law demands both prices on the shelf, and today's turnover limit for VAT registration. For the accountant.
