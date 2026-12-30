# 1. Market and benchmark

> Part of the [product plan](README.md). Status: proposed.
> Sources: general knowledge of parts-trade and workshop software up to mid-2026. Not a paid market study. Check the named products' current features before quoting them to a customer.

## 1.1 Who buys this

| Segment | Typical business | People | What they have now | What they will pay for |
|---------|------------------|-------:|--------------------|------------------------|
| **Small** | One spares shop, sometimes with one or two mechanics | 2–8 | Paper invoice books, Excel, or a generic till | Not losing money: debtors, stock that disappears, knowing what to order |
| **Medium** | 2–10 branches, a workshop, account customers, delivery bakkie | 10–80 | A general accounting package plus a separate workshop or stock tool | One system, branch visibility, credit control, workshop throughput |
| **Large** | Wholesaler or franchise group, distribution centre, 10–100+ outlets, fleets as customers | 100+ | An ERP with heavy customisation, or an old trade-specific system | Control and scale: head-office view, central buying, integrations, audit |

The same product must feel small to the small shop. That is why feature switches (Phase 10) come before new features.

## 1.2 Families of competing systems

| Family | Examples (verify before quoting) | Strength | Weakness we can use |
|--------|----------------------------------|----------|---------------------|
| Trade-specific parts systems | Epicor parts-trade products, MAM Autopart, Karmak | Deep parts features: catalogue, supersession, lost sales, cores | Expensive, long set-up, dated screens, built for other countries |
| Workshop management | Tekmetric, Shopmonkey, AutoLeap, Workshop Software, MAM Autowork | Bookings, digital inspections, customer approval by phone | Weak stock and no real books; needs a second system for spares |
| General accounting with stock | Sage Pastel/Evolution, Xero + add-ons, QuickBooks | Accountants know them | No fitment, no supersession, no job cards; staff find them hard |
| Catalogue data | TecDoc (TecAlliance), wholesaler price files | Accurate vehicle-to-part data | Paid, and covers aftermarket brands better than local stock |
| Paper and Excel | — | Free, familiar | Everything else |

**Our position:** the only one of these that is spares + workshop + real books in one, in plain words, able to keep selling when the internet drops (Phase 14), priced for a small shop and able to grow to a group.

## 1.3 What the best systems have — and where we stand

Legend: ✅ have · ◐ partly · ✗ missing. "Phase" says where the gap is closed.

### Finding and selling parts
| Capability | Us | Note | Phase |
|-----------|:--:|------|:-----:|
| Find parts by car (make/model/year/engine) | ✅ | Fitment lookup, misspelling-tolerant search | — |
| Matching and replaced part numbers | ✅ | Cross-references, supersession chains | — |
| Scan the car's licence disc or type the VIN to fill in the car | ✗ | SA licence discs carry a 2D barcode with plate, VIN, make and model | 16 |
| Fast till with barcode, split payment, hold/recall | ✅ | | — |
| Price levels per customer group; cost-plus pricing | ✅ | | — |
| Price rules by part type, margin floor, rounding | ◐ | Below-cost block exists; no rules table | 17 |
| Kits and bundles | ✗ | | 15 |
| Exchange (core) charges, scrap battery deposits | ✗ | | 15 |
| Sell from bulk (oil by the litre from a drum) | ✗ | | 15 |
| Lost sales ("customer asked, we did not have it") | ✗ | Drives buying decisions | 15 |
| Special orders with deposit, tell customer on arrival | ◐ | Customer orders exist; no link to a supplier order | 15 |
| Quotes with follow-up and win rate | ◐ | Quotes exist; no follow-up list | 17 |
| Lay-bys, promotions, loyalty, deliveries | ✅ | Basic | — |
| Online ordering for trade customers | ✗ | | 17 |
| WhatsApp/email documents to customers | ◐ | Email base exists | 13 |

### Stock and buying
| Capability | Us | Note | Phase |
|-----------|:--:|------|:-----:|
| Multi-branch stock, transfers, counts, corrections | ◐ | Stock is per branch; selling and logins are not yet | 12 |
| What to order (reorder points) | ✅ | | — |
| Suggested order from sales history and season | ✗ | | 17 |
| Dead stock, ABC ranking, stock turn, return on stock | ◐ | Dormant report only | 17 |
| Order → receive → invoice match → pay | ✅ | | — |
| Supplier price-file import and price-change alerts | ◐ | Import exists; no alerts | 17 |
| Landed cost on imports | ◐ | Shipments tracked; cost not spread | 17 |
| Count and receive with a phone | ✗ | | 17 |
| Barcode labels | ✅ | Shelf labels still to do | — |
| Central buying and branch replenishment | ✗ | | 18 |

### Workshop
| Capability | Us | Note | Phase |
|-----------|:--:|------|:-----:|
| Job cards, labour, parts, costing, invoice | ✅ | | — |
| Bookings diary and capacity | ✗ | | 16 |
| Check-in sheet with photos and damage marks | ✗ | | 16 |
| Estimate, customer approval, extra-work approval | ✗ | | 16 |
| Mechanic clocking, efficiency | ✗ | Table exists, nothing writes to it | 16 |
| Storeroom queue of parts wanted by jobs | ✗ | | 16 |
| Car history and next service due | ◐ | History rows written at invoice | 16 |
| Service reminders and "work we advised but did not do" | ✗ | Direct repeat revenue | 16 |
| Warranty claims | ◐ | Basic | 16 |
| Sublet (outside) work on a job | ✗ | | 16 |
| Fleet and insurance billing | ✗ | | 17 |

### Money
| Capability | Us | Note | Phase |
|-----------|:--:|------|:-----:|
| Double-entry books, VAT, P&L, balance sheet, month close | ✅ | | — |
| Money at a glance | ✗ | | 13 |
| Who owes us, with reminders and promises | ◐ | Ageing report exists, read-only | 13 |
| Whom we owe, with due dates | ◐ | Ageing exists | 13 |
| Simple expense entry by kind; bills to pay later | ✗ | Journals only | 13 |
| Petty cash, banking the takings, owner's money | ✗ | | 13 |
| Cash forecast | ✗ | | 13 |
| Bank statement import and matching | ◐ | Manual entry | 17 |
| Export to the accountant's package | ✗ | | 17 |
| Budgets, cost centres, fixed assets | ✗ | | 18 |

### Platform
| Capability | Us | Note | Phase |
|-----------|:--:|------|:-----:|
| Roles and permissions per screen, audit trail | ✅ | | — |
| Backups, System check, runbook | ✅ | | — |
| Many customers on one hosted system (multi-tenant) | ✗ | One business per install today | 9 |
| Feature switches, plans | ✗ | | 10, 11 |
| Our own console: customers, plans, billing | ✗ | | 11 |
| Owner manages branches, people, rules, plan | ◐ | Screens exist, but the till always uses the main branch and logins have no branch | 12 |
| First-run set-up steps | ✗ | | 12 |
| Sell offline from the hosted system | ✗ | | 14 |
| Many companies in one system, head-office reports | ✗ | | 18 |
| API and webhooks | ✗ | | 18 |
| Two-step login | ✗ | | 12 |
| Single sign-on | ✗ | | 18 |

## 1.4 What we can do that others do not

1. **Plain words and a "Next:" bar.** Trade systems assume trained clerks. Ours can be used by someone new to computers. This is already built and is a real selling point.
2. **Proves its own books.** The System check shows stock equals the ledger. Sell it as "you can trust the numbers".
3. **Keeps selling when the internet is down.** True today because it runs in the shop; Phase 14 keeps it true for the hosted product. Do not claim it for hosted customers before then.
4. **Local trade habits built in:** licence-disc scan, scrap-battery deposits, oil from the drum, WhatsApp as the main way to reach customers, bakkie deliveries, cash-heavy trading with petty cash and owner's drawings.
5. **Wholesaler channel.** A wholesaler can give or resell SparesPro to its retail customers, with the wholesaler's catalogue preloaded and ordering sent straight to the wholesaler. No general system offers a wholesaler that. See [02-commercial-model.md](02-commercial-model.md) §2.6.
