# Glossary

> One vocabulary for docs, UI, code and conversation. If a term is used differently anywhere, this file wins — fix the other place.

| Term | Meaning in SparesPro |
|------|---------------------|
| **AVCO** | Average cost method — stock valued at rolling weighted-average purchase cost. The v1 cost method |
| **Back-order** | A confirmed sales-order line for stock not yet on hand; fulfilled when a GRN arrives |
| **Bin / bin location** | A physical shelf address (`A-1-C-04`) inside a branch's warehouse |
| **Branch** | A physical trading location; every transaction, stock level and setting can be branch-scoped |
| **Comeback** | A vehicle returning within 30 days for the same fault — quality flag on the original job/technician |
| **Control account** | GL account whose balance must equal a sub-ledger total (Debtors, Creditors, Inventory); no direct posting |
| **Counter-document** | The correcting document for a posted one (credit note ↔ invoice, reversal ↔ journal, return ↔ GRN) |
| **Cross-reference** | Another catalogue's number for the same part (OEM ↔ aftermarket ↔ competitor ↔ EAN) |
| **Document identity block** | The shared company/branch header (logo, VAT no, banking) composed onto every printed/emailed document |
| **Fitment** | A record stating a part fits a vehicle make/model/variant/year(/engine) |
| **Flat rate** | Book labour time charged regardless of actual time taken |
| **Gapless sequence** | Document numbering with no missing numbers (legal requirement for tax invoices) |
| **Golden flow** | One of the nine end-to-end automated tests in [testing-strategy.md](testing-strategy.md) |
| **GRN** | Goods Received Note — the receiving document that brings supplier stock on hand |
| **Grey import** | JDM (Japanese domestic market) vehicle imported second-hand; differs from local-spec models |
| **Health check** | A registered integrity/operations assertion shown on [System Health](operations/system-health.md) |
| **Job card** | The workshop document for one vehicle visit: fault, labour, parts, costing |
| **Landed cost** | Product cost + freight + insurance + duty + clearing, allocated into unit cost on import GRNs |
| **Lay-by** | Deposit-based purchase; goods released only at full payment |
| **OEM number** | The vehicle manufacturer's own part number |
| **On hold** | Customer blocked from new credit sales (manual or auto at overdue/limit breach) |
| **Operational screen** | The keyboard-first page archetype (POS, GRN, stock-take count) |
| **Page guide** | The collapsible `F1` help block on every page ([spec](design/page-guide.md)) |
| **Posting / posted** | Writing a document irreversibly to the ledgers (stock and/or GL). Posted = immutable |
| **Price list** | A named pricing tier (retail/trade/wholesale/VIP/custom) assigned to customers |
| **Quarantine bin** | Non-sellable holding location for rejected/defective/returned-pending items |
| **Reorder point** | Stock level that triggers replenishment for a part at a branch |
| **RMA** | Return Merchandise Authorisation — the supplier's permission number for a return |
| **Seed pack** | A versioned CSV of reference data loaded by idempotent seeders ([local-data-seeding.md](integrations/local-data-seeding.md)) |
| **Settings registry** | Code-declared, DB-valued configuration with branch overrides ([configuration-centre.md](configuration-centre.md)) |
| **Stock ledger** | The append-only record of every stock movement; stock levels are its cached sums |
| **Sub-ledger** | Detail records behind a control account (AR invoices/receipts, AP invoices/payments, stock ledger) |
| **Supersession** | A part number replaced by a newer number; searches auto-follow the chain |
| **Suspend/recall** | Parking an in-progress POS sale and resuming it later |
| **3-way match** | PO qty/price ↔ GRN qty ↔ supplier invoice amount agreement before AP approval |
| **Variance** | Counted minus system quantity in a stock take (or cost difference in matching) |
| **X-read / Z-read** | Mid-shift till summary / end-of-day till close-out |
| **ZWG** | Zimbabwe Gold — Zimbabwean currency alongside USD ([multi-currency.md](operations/multi-currency.md)) |

## What the screens call it

Screens use plain words. Docs, code and printed tax documents keep the formal term.

| Formal term | On screen |
|---|---|
| Purchase order (PO) | Order to a supplier |
| GRN | Receive goods / goods received |
| Return to supplier (RMA) | Send goods back |
| Sales order | Customer order |
| Credit note | Return or refund |
| Receipt (AR) | Money received |
| Stock adjustment | Correct a quantity |
| Stock take | Count stock |
| Stock transfer | Move between branches |
| Bin | Shelf |
| Reorder report | What to order |
| Technician | Mechanic |
| Vehicle, registration | Car, number plate |
| Supersession | Replaced part number |
| Cross-reference | Matching part number |
| Post | Save |
| Suspend / recall | Hold / held sales |

## Money

| Term | Meaning |
|------|---------|
| Bill | An expense not paid yet. It counts in what we owe |
| Kind of expense | Rent, wages, fuel. An account of the books with a plain name |
| Promise to pay | What a late customer said they will pay, and when |
| Owner's money | Drawings (taken out) and loan (put in, or paid from their own pocket) |
| Petty cash | The small tin for small things |
| Takings | Cash in the till that goes to the bank |

## Kits and trade basics

| Term | Meaning |
|------|---------|
| Service kit | Parts sold together under one name |
| Packed kit | A kit put in a box beforehand, with its own part number |
| Exchange deposit | Money held until the customer brings the old unit. In the trade: core charge |
| Ordered for a customer (special order) | A part we do not have, ordered in with a deposit |
| Asked for (lost sale) | What a customer wanted and we could not sell |
| Buying unit | How the supplier sells it: drum, box. Stock is kept in the selling unit |

## Many businesses

| Term | Meaning |
|------|---------|
| Platform | SparesPro as we run it for all customers |
| Business (tenant) | One customer of ours, with its own web address, database and files |
| Branch | A shop or store of one business |
| Console | Our own screens for managing businesses |
| Central database | The register of businesses. Never holds a shop's data |
| Wave | The group in which a business gets a new release |
| Type of business | Spares shop, spares shop and workshop, or workshop. Decides which switches start on |
| Switch (feature switch) | One line on *What we do*. Off = its screens are hidden, nothing is deleted |
