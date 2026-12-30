# Tasks — Phase 14: Launch readiness and selling offline

> Legend: `[ ]` todo · `[~]` in progress · `[x]` done — a task is only `[x]` when code is written, automated tests pass, AND the feature was functionally exercised per [testing-strategy.md](../testing-strategy.md).
>
> **Status: approved 2026-12-22. The code is built; what is left open below is for the owner, needs a server, or is written as a follow-up.** Specs: [product/10-saas-architecture.md](../product/10-saas-architecture.md) §10.10–10.12, [product/08-enterprise-scale.md](../product/08-enterprise-scale.md) Part A, [product/02-commercial-model.md](../product/02-commercial-model.md). **After this phase we take paying customers.**

---

## 14.0 Business tasks (owner — not code; start now, they take longest)
- [ ] Legal advice: who owns the code; the pilot shop's agreement
- [ ] Terms of service, privacy notice, operator agreement (POPIA), kept-for periods
- [ ] Check and register the name; register the company and bank account that will receive payments
- [ ] Test prices with five prospects per segment
- [ ] Written permission from the pilot shop before using its name or figures
- [ ] Pick three to five first customers for a paid trial, including one with poor internet
- [ ] First wholesaler or reseller to approach

## 14.1 Selling offline
- [x] Written design and risk review before code (stock, numbers, VAT invoice wording, fraud) — done 2026-12-22 ([product/13](../product/13-selling-offline.md))
- [x] Installable till; local copy of parts, prices, barcodes, stock; refresh rules; expiry; no cost prices stored — done 2026-12-22 (the shop's own address opens it by itself; no install step)
- [x] Number series per till; unique sale key — done 2026-12-22
- [x] Cash and card-machine sales, slip printing, hold — done 2026-12-22
- [ ] Cash drops and the end-of-day count offline (now: do them when the line is back)
- [x] Send on return through `SalesPostingService`; accepted once; **Check these sales** list — done 2026-12-22
- [x] Clear *Offline — you can keep selling* band; block closing with unsent sales — done 2026-12-22
- [x] Tests: line drops mid-sale; sent twice = one invoice; two tills offline together; price changed meanwhile; stock below zero; books balanced — done 2026-12-22 (`SellingOfflineTest`, and a real browser with the server switched off and restarted)
- [ ] Real test: pull the cable for a full trading day

## 14.2 Practice business
- [x] One press gives a practice copy with sample data and a clear band; cannot be mistaken for the real one — done 2026-12-22 (`PracticeShopTest`; hosted shops only; sends no email, costs nothing, is not backed up)
- [x] Three guided tasks: first sale, first order, first expense — done 2026-12-22

## 14.3 Support
- [x] Get help panel, short error codes, *What's new* notes — done 2026-12-22 (`resources/whats-new.md`: add a line with every release)
- [ ] Support hours, answer templates, who is on call

## 14.4 Security and proof
- [ ] Outside security test; findings fixed
- [ ] Breach and outage procedures practised once
- [ ] Public status page
- [ ] Load test repeated with offline tills returning together

## 14.5 In-shop edition (option for very poor internet)
- [x] Signed licence file checked without internet; same gentle steps as §11.6; a shop can always sell and read — done 2026-12-22 (`licence:make`, My business › Licence; `InShopEditionTest`; never goes further than *limited*)
- [x] `app:update` with backup; the shop is shut for that minute and the **data** goes back by itself after a fault — done 2026-12-22
- [ ] Put the old **program files** back by itself too (now by hand, deployment §10); needs a packaged installer
- [x] Off-site encrypted backup when a line exists — done 2026-12-22 (`PLATFORM_BACKUP_DIR` + `PLATFORM_BACKUP_KEY`: a second disk or a cloud-synced folder)
- [x] Move a business from in-shop to hosted and back — done 2026-12-22 (`app:pack`, `businesses:adopt`, `app:unpack`; compares every figure)

### Found while building
- [x] The books had no months after 31 December: every sale of the new year would have been refused. The next year now opens by itself (`FinancialYearService`, `NewYearTest`) — done 2026-12-22
- [x] A hosted shop is shut while it is updated or put back, so no sale can fall between the backup and the end — done 2026-12-22
- [x] Remove practice shops nobody opened for 60 days (`platform:daily`; the number of days is in the console, *Rules*) — done 2026-12-22
- [ ] `TenancyIsolationTest::test_nothing_done_at_one_shop_changes_another` failed once with an error in a full parallel run and passed in every later run (20+); keep the message when it happens again

## 14.6 Selling material
- [ ] Prices page, one page per plan, 15-minute demo script, three short videos

## 14.7 Launch check
- [ ] Three to five paying businesses for one month, no mixed data, no lost sale, all backups restored in test
- [ ] Set-up under one hour of our time each; support messages counted
- [ ] Decide: open sign-up to everyone, or fix first
