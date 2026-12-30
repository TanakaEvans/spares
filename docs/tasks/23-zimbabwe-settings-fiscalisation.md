# Tasks: Zimbabwe, settings and fiscalisation (Phases 19 to 24)

> **APPROVED by the owner 2026-12-22 (Phases 19–24). Order: Phase 15 is finished first, then 19 to 21, then Phase 16, then 22 to 24.** Plan: [product/14](../product/14-zimbabwe-settings-and-tax.md) · ZIMRA: [product/15](../product/15-fiscalisation.md) · every setting: [product/16](../product/16-settings-register.md)

## Before we start (owner)
- [x] Decisions D16 to D22: as advised, 2026-12-22; D20 waits for ZIMRA's answer ([14 §14.7](../product/14-zimbabwe-settings-and-tax.md))
- [ ] Ask ZIMRA for the test environment and send the six questions ([15 §15.9](../product/15-fiscalisation.md))
- [ ] Accountant in Zimbabwe; two or three friendly shops

## Phase 19: Settings put right
- [x] 19.1 Who owns each setting: `config/settings_owners.php` (ours, our limits, without effect; everything else is the shop's) — done 2026-12-22. Country owners are added in 20.1
- [x] 19.2 `SettingsService`: branch → business → platform; locks and limits enforced on the server — done 2026-12-22. The country level is added in 20.1
- [x] 19.3 The 7 platform settings are in the console (*Rules*); own-server shops keep them under *Operations* — done 2026-12-22
- [~] 19.4 Works: sender name and address, answers go to the shop, SMS switch and cap, quote terms, receipt copies, loyalty points (earned with a counter sale, back with a return, used by hand), running low (Alerts; each part told once). Still hidden: the SMS name, which needs an SMS company. Workshop invoices give no points yet
- [x] 19.5 Every setting that did nothing is connected or removed; the register says which. Two of the workshop stay hidden until Phase 16 uses them — done 2026-12-22
- [x] 19.6 Account numbers are in one place, `App\Support\Books`; 22 of 23 files proven word for word the same as before once the names are put back, the 23rd differs only by the fiscal check — done 2026-12-22
- [x] 19.7 Typed-in values of the register: invoice difference, orders not sent, licence days; dates follow the country; rows per list stay fixed on purpose. The forecast stays at 30 days: its screen says so — done 2026-12-22
- [x] 19.8 *All settings* screen: groups, where a value comes from, locks, back to the starting value — done 2026-12-22
- [x] 19.9 Console: *Check settings* for a shop, with the source of each value — done 2026-12-22
- [x] 19.10 `SettingsTakeEffectTest`, `BusinessRulesTest`, `FeatureSwitchTest`: settings are changed and the outcome is checked; a new setting that no code reads fails the build. Not each one has its own test yet: thresholds of our own checks (disk, backup, scheduler) are only proven to be read — done 2026-12-22
- [x] 19.11 `NoTypedInValuesTest`: account numbers, rates, countries, currency signs, number style and the UTC "today" fail the build. Our own console invoices are excepted until 21.9 — done 2026-12-22
- [x] 19.12 Guides, configuration-centre.md, both tenancy modes — done 2026-12-22

## Phase 20: Country and VAT
- [x] 20.1 Country packs with dates and source; Zimbabwe and South Africa: `config/countries.php`, `CountryService` — done 2026-12-22. A shop follows the country in its Company details
- [x] 20.2 Console page *Countries*: write a change, a second person checks it, it starts by itself; take back before its day; note to shops a week before — done 2026-12-22
- [x] 20.3 VAT types (normal, zero-rated, exempt): `PartTax`; on the part type, on a part only where it differs; labour has the normal rate and an expense has VAT or none. The rate of the day comes from the country — done 2026-12-22
- [x] 20.4 VAT per rate on the document total where the country says so (`vat_on`), else line by line: `PricingService::settle()`, till, quotes, orders, workshop, returns. The total the customer pays never changes. Slips of the offline till stay as printed; purchases follow the supplier's paper — done 2026-12-22
- [x] 20.5 The setting "displayed prices include VAT" is taken out: till, labels and slips always show what the customer pays, price lists show both — done 2026-12-22
- [x] 20.6 The clock is Harare time (`APP_TIMEZONE`), right for both countries; "today" on every screen is the shop's day (`lib/local.js`); `CountriesTest` fails if a country with another clock is added — done 2026-12-22
- [x] 20.7 HS codes: a starting code on the part types (**the accountant must check them**), per part, a column in *Load from Excel*, the list *Parts without an HS code* — done 2026-12-22
- [x] 20.8 Country at sign-up, in the console, in Company details and at first set-up (`OpenInCountry`: currency of the books, other currencies, starting amounts, labour rates). Number style, currency sign and the name of the tax office follow the country; no screen names a privacy law of one country — done 2026-12-22
- [x] 20.9 *Tax* screen, first part: registered or not, numbers, rate in use, the next change, parts without a code. It says plainly that nothing goes to ZIMRA yet — done 2026-12-22
- [x] 20.10 VAT return: sales less returns for each type and rate, agreed with the books; the country's own tax office. The exact boxes of the ZIMRA form wait for the accountant — done 2026-12-22
- [x] 20.11 South African shop: 300 sales with quotes and returns on the code before and after, 3 663 lines of amounts, all equal — done 2026-12-22
- [x] 20.12 `VatTypesTest`: rate change at midnight, return after a rate change, mixed types on one invoice — done 2026-12-22

## Phase 21: Two currencies and ways to pay
- [x] 21.1 Currency and rate on every sales document, receipt, payment and bank account; the bank account has the currency, the price of a document stays in the currency of the books — done 2026-12-22
- [x] 21.2 Ways to pay as a list: name, currency, account, ZIMRA type, needs a reference; EcoCash and others from the pack; My business › Ways to pay and rates — done 2026-12-22
- [x] 21.3 Till: choose the currency, both prices, part payment in another currency, change in a chosen currency, cash rounding — done 2026-12-22
- [x] 21.4 Day's rate: reminder in the morning; stop or warn without a rate; Home reminds whoever may enter the rate — done 2026-12-22
- [x] 21.5 Till count, cash-up and banking per currency; a till shows below zero until its float is written in — done 2026-12-22
- [x] 21.6 Exchange profit and loss; customer and supplier balances per currency; one selling rate for all. Customers and suppliers owe in the currency of the books and may pay in another (advised in D19) — done 2026-12-22
- [x] 21.7 Returns in the currency and at the rate of the sale — done 2026-12-22
- [~] 21.8 Reports, cash-up, cash forecast and Money today count foreign money at its worth; slips and invoices show the second currency — done 2026-12-22. Still in the currency of the books only: offline till (waits for D20), deposits on special orders, statements. Shelf labels stay in one currency on purpose: the rate changes every day and the paper does not
- [x] 21.9 Our own prices and invoices in US dollars; the sign is under Rules, and each invoice keeps its own. Amounts of plans already made do not change by themselves — done 2026-12-22
- [x] 21.10 Tests: books balanced in the base currency after a mixed day; `TwoCurrenciesTest` — done 2026-12-22

## Phase 22: Fiscal receipts, the engine
- [x] 22.1 `app/Fiscal/` with a plug per country; tables; the switch *Our receipts go to the tax office by themselves* (`money.fiscal`), shown only in a country with that duty — done 2026-12-22
- [~] 22.2 Signing, chain and QR code: `Seal`, `DeviceKey`, `Counters`, `FdmsClient` in `app/Fiscal/Zimbabwe/`. The web addresses of the messages in `config/fiscal.php` are NOT confirmed: the specification does not name them; compare with ZIMRA's Swagger page first. Equal to ZIMRA's examples where they can be repeated (credit note 2, server signature; credit note 1 and debit note 1 with a stray space of the document). Four printed examples cannot be repeated from the text: to be settled on the test environment (23.6)
- [x] 22.3 `FiscalDocuments::seal()`, last call in the posting of sales, workshop invoices and returns; what ZIMRA would refuse is refused before posting, with plain words. A deposit for an old unit is left out; a deposit paid with an order is payment type Other. Deliveries and lay-bys make no sale of their own here, so there is nothing to seal: the goods must be invoiced at the till when they are handed over — done 2026-12-22
- [x] 22.4 Fiscal day: opens with the first sale, counters, closes at cash-up, by itself at the hour in Settings › Tax or before the longest day; state on the till — done 2026-12-22
- [x] 22.5 Waiting list per device: in order, tries again, survives a restart — done 2026-12-22: `FiscalService::work()`, job after each sale, `fiscal:work` every minute
- [x] 22.6 A stand-in ZIMRA for tests that obeys the rules of the specification — done 2026-12-22: `tests/Fakes/FakeZimra.php`
- [x] 22.7 Receipt, A4 invoice, return and Z/X report as ZIMRA's layouts, printed from the signed message (`FiscalPaper`); our own stamp steps aside — done 2026-12-22. ZIMRA must still look at samples (23.6)
- [x] 22.8 Never a double or false receipt: books behind ZIMRA stop selling; practice shops never seal or send; the key is left out of *My data*; a shop that moves to another server takes its key along in the locked package, or stops with a clear message — done 2026-12-22
- [ ] 22.9 Offline till as decided in D20. Until then a branch with fiscal receipts cannot set up such a till, and says why
- [x] 22.10 Tills selling at the same moment — done 2026-12-22: four processes, 100 sales on MySQL, no gap, no double, chain and stock right. ZIMRA wants no two receipts in the same second, so after a burst the times run ahead of the clock (here 89 seconds); normal selling catches up

## Phase 23: ZIMRA plug and play
- [x] 23.1 *Connect* in five steps, per branch: My business › More › *Fiscal receipts* (`my-business.fiscal`), with the letter to ask for the numbers, the list *Ready to sell?* (`FiscalChecks`) and a printed sample — done 2026-12-22
- [x] 23.2 Certificates: made, stored encrypted, renewed by itself 30 days before the end — done 2026-12-22, against the stand-in
- [x] 23.3 Status page: days, waiting, errors in plain words, *Try again now*, *Connect this branch again* — done 2026-12-22
- [x] 23.4 Console › Fiscal receipts: every shop, worst first, told by `fiscal:work`; the rule `fiscal_live` (Exception on the shop's page) moves one shop from test to live. The test receipts are then removed and numbers begin at 1 — done 2026-12-22
- [x] 23.5 Health checks, permissions, guides, letter to ZIMRA — done 2026-12-22
- [ ] 23.6 Everything run on ZIMRA's test environment; samples sent
- [ ] 23.7 **ZIMRA approves**
- [ ] 23.8 Outside check of key storage

## Phase 24: First shops live
- [ ] 24.1 Two or three shops, one with VAT and two currencies
- [ ] 24.2 Each day closed; VAT return equals ZIMRA's figures; accountant signs off
- [ ] 24.3 Set-up time and support questions counted; steps improved
- [ ] 24.4 Open to all shops in Zimbabwe
