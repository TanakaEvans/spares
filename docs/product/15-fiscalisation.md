# 15. Fiscalisation: connect to ZIMRA

> Part of [14 Zimbabwe, settings and tax](14-zimbabwe-settings-and-tax.md), Phases 22 to 24. **Status: APPROVED 2026-12-22. Everything of Phases 22 and 23 that we can do alone is built and tested against a stand-in for ZIMRA; nothing has been sent to ZIMRA itself.**
> Based on ZIMRA's own *Fiscal Device Gateway API Specification v7.2* and its public notices.

## 15.1 Is plug and play possible?

**Yes, for our part.** ZIMRA lets a point-of-sale system connect directly, with no extra machine (Public Notice 26 of 2024). After the shop types **two numbers**, everything else can be fetched or made by the system: name, TIN, VAT number, branch, address and the allowed VAT rates come from ZIMRA itself.

**Two things we cannot do for the shop:**

1. The shop registers with ZIMRA and receives a **Device ID** and an **Activation Key** for each branch.
2. ZIMRA must **approve sample documents** before going live. Whether one approval covers all shops on SparesPro is **not stated** in what we read. It is question 1 in §15.9 and decides how fast a new shop can start.

## 15.2 What the shop does: *My business › Tax and ZIMRA › Connect*

| Step | The owner sees | What happens behind |
|--:|---|---|
| 1 | *Do you have your Device ID and Activation Key?* If not: what to ask ZIMRA for, with a letter ready to send | — |
| 2 | Types the two numbers | We ask ZIMRA who this is |
| 3 | *Is this you?* Name, TIN, VAT number, branch, address. **Yes, this is me** | We make the secret key, ask for the certificate, link the branch |
| 4 | *Ready to sell?* A list with green ticks: company details, VAT rates matched, HS codes, ways to pay. What is missing has a button to fix it | We fetch the settings and compare them with ours |
| 5 | Prints a sample, marked as a sample. **Start on (date)** | From that moment each sale is a fiscal sale |

The same five steps for each branch. The owner can stop and come back. Our support can do it with them, with the owner's permission.

## 15.3 What the cashier does

Nothing new. The till opens the fiscal day with the first sale. The receipt carries the ZIMRA details and QR code. The day closes at cash-up, or by itself at a time the owner sets, before ZIMRA's longest allowed day. A small sign shows *ZIMRA: connected*, *3 receipts waiting* or *Needs attention*.

## 15.4 Who sets what

| Platform (us) | Country (us) | Business (owner) | Branch (owner) |
|---|---|---|---|
| Product name and version registered with ZIMRA | Test and live address | Fiscalisation on or off | Device ID and Activation Key |
| Test or live, for each shop | VAT types and rates, until ZIMRA's own arrive | TIN, VAT number (compared with ZIMRA) | Start date |
| Waiting times, tries again, warning days | HS code list, starting HS code for each part type | HS code for each part type or part | Closing time of the day |
| Who may see a shop's connection | Words on the receipt | Who gets the warnings | Receipt or A4 |

Received from ZIMRA and never typed: rates and their numbers, longest day, warning hours, QR address, certificate end date.

## 15.5 Rules from ZIMRA that shape the design

| Rule | Our answer |
|---|---|
| Receipts are numbered without a gap and each is signed together with the one before it | One **fiscal device per branch**; its counter is locked while a sale is posted, as we do for stock |
| Receipts are sent one by one, in order | One waiting list per device; a later one never overtakes |
| Without a connection, receipts may wait but must be sent before the day is closed | We sign at once and print at once. Selling never waits for ZIMRA |
| Sending the same receipt twice is safe | We may always try again |
| A day has a longest length; after that no receipts | Warning at the hour ZIMRA gives; the day is closed and a new one opened |
| Payments must equal the total; VAT is worked out per rate on the total | Phase 20 changes how VAT is rounded |
| One currency per receipt; a return uses the same currency | Phase 21 |
| A return names the first receipt, not older than 12 months, never more than was sold | We check before posting and explain in plain words |
| HS code: 4 or 8 digits; 8 when the rate is zero or exempt | Set per part type, changed per part where needed |
| Business customers: name **and** TIN, or neither | TIN box on the customer |
| Ways to pay are Cash, Card, Mobile wallet, Coupon, Credit, Bank transfer, Other | Each way to pay is linked to one of these |
| The certificate ends; it should be renewed a month before | Renewed by itself; we get a warning if that fails |
| VAT number received in the middle of a day | Close the day first, then sell with VAT |
| A red error stops the day from closing | Checked **before** posting, so it should not happen; if it does, *Needs attention* shows what to do |

## 15.6 How it is built

- **One module, `app/Fiscal/`,** with a plug for each country. Zimbabwe is the first plug; a country without the duty uses the empty one. No other code knows about ZIMRA.
- `FiscalService::seal()` is called inside the posting of an invoice or credit note, in the same transaction. Sale, stock, books and fiscal receipt exist together or not at all.
- `ZimraClient` talks to ZIMRA; `ZimraSigner` signs; `FiscalDayService` opens, counts and closes; one queued job per device sends.
- **Tables:** `fiscal_devices`, `fiscal_days`, `fiscal_receipts` (never changed after sealing, except the answer of ZIMRA), `fiscal_messages` (what was sent and answered, without secrets), `hs_codes`. Ways to pay and VAT types come from Phases 20 and 21.
- **The secret key** is made on the server, stored encrypted, never shown, never in an export or a support view.
- **Practice shops and copies never send.** A restored backup is behind ZIMRA: before selling, it asks ZIMRA for the last number and stops with a clear message if they differ.
- **A document is never edited.** A mistake is put right with a credit note, as today.
- Health checks: receipts waiting too long, day open too long, certificate ending, our VAT total equal to the fiscal total.

## 15.7 On paper

ZIMRA gives fixed layouts for the 48-character receipt and the A4 invoice, for sales, returns and the day report. We follow them: company name, TIN, VAT number, branch, *Fiscal tax invoice*, lines with HS code, VAT per rate, device and day numbers, QR picture and its code as text. Our own anti-forgery stamp steps aside on these documents, so there is one QR code and no doubt which one counts.

## 15.8 Selling without internet (decision D20)

**ZIMRA unreachable, our server reachable:** solved, see §15.5.

**The till cannot reach our server** (Phase 14, offline till): the secret key and the counter are on the server, so this till cannot seal a receipt.

| Way | For | Against |
|---|---|---|
| **A. Each offline till is its own fiscal device**, with its own key on that PC | A true fiscal receipt, always | More work; one ZIMRA registration for each such till; a broken PC with unsent receipts is a problem |
| B. A slip marked *not a fiscal receipt*, and the fiscal one when the line is back | Simple | ZIMRA fines a sale without a fiscal receipt (USD 1,000, Public Notice 101 of 2024). Only if ZIMRA agrees in writing |
| C. The in-shop edition, server in the shop | Works today with §15.5 | A PC to look after |

**Advice:** A for shops with bad internet, C as the fallback. Until A is built, a fiscalised shop cannot use the offline till, and we say so before it signs up. This departs from "the till must keep selling", so it is the owner's decision.

## 15.9 Questions for ZIMRA

1. Does one approval cover our software for all shops, or is each shop approved separately?
2. What do we register as product name, version and serial number for a hosted system?
3. One device per branch with several tills behind it: allowed? (Public Notice 101 speaks of a fine *per POS*.)
4. Offline tills: is way A or B of §15.8 acceptable?
5. Is v7.2 the version in force, and how are changes announced?
6. What must a shop do that is not registered for VAT?
7. The worked examples of chapter 13: credit note 1 and debit note 1 match only with a space before the taxes; invoices 1 and 2, debit note 2 and the day do not match the printed text. Which is right?
8. The web address of each message, and where the answer to a receipt has its validation errors (both are not in the specification).
9. After a change of the VAT rate: does a return use the tax number of the sale, although that tax has ended? We built it so.

10. Which HS code (or none) does labour of a workshop get?

Test environment: `fdmsapitest.zimra.co.zw`. Live: `fdmsapi.zimra.co.zw`.

## 15.10 Sources (read 2026-12-22)

- [ZIMRA Fiscal Device Gateway API Specification v7.2](https://www.zimra.co.zw/downloads/9-domestic-taxes?download=3807%3Afiscalisation-api-documentation)
- [Public Notice 26 of 2024](https://www.zimra.co.zw/public-notices?download=3847%3Apublic-notice-26-of-2024-zimra-virtual-fiscalisation-and-api-fdms): software may connect directly
- [Public Notice 101 of 2024](https://www.zimra.co.zw/public-notices?download=4179%3Apublic-notice-101-of-2024-virtual-fiscalisation-compliance): duties and fines
- [ZIMRA: how to come on board](https://www.zimra.co.zw/news/2307-compliance-with-the-zimra-fiscalisation-data-management-system-fdms): test, samples, approval, live
