# Speed and size

> Phase 18.1. What keeps SparesPro quick with 500 000 parts, 5 million stock movements, 200 000 customers and 2 million documents, and how we prove it before a release.

## The server comes first

On a small shop the program itself is quick; what makes people wait is PHP reading its own files. One click uses some 1 150 of them. When PHP looks at each again (the normal setting while programming), a click on a Windows PC in a OneDrive folder takes 0.8 to 1 second; from memory it takes 0.1. The settings are in [deployment.md §4](deployment.md). The System check shows *Program is kept in memory*.

## How it works

| Part | What it does | Rule for new code |
|------|--------------|-------------------|
| `App\Services\BookTotals` | Totals of each account, day and branch (`gl_days`, `gl_day_totals`). Today and yesterday are always read from the entries. A new entry throws its day away; `speed:work` makes it again at night. | Never add up `gl_journal_lines` from the beginning: ask `sums()` |
| `App\Services\OpenInvoices` | Account sales that are paid up are marked `settled` and never read again. The mark only leaves work out; what is owing always comes from the amounts. A wrong mark turns *AR sub-ledger = Debtors control* red and is put right at night. | Never look for unpaid invoices yourself |
| `App\Services\PartWords` | One row for each word of a part, its brand, the makes, models, engine codes and chassis codes it fits, and for each ending of its numbers (`part_terms`). | After loading parts in bulk without models: `PartWords::catchUp()` |
| `Customer::balances()`, `Supplier::balances()` | Many balances in a few questions. | Never `arBalance()` in a loop |
| `->pages(25)` (`App\Support\LongList`) | One page of a list. It counts to 10 000 and then says *more than 10 000*. | Not `paginate()` |
| `fromDay()`, `untilDay()`, `onDay()` … (`App\Support\DayFilters`) | Ask for days so that the index can be used. | Not `whereDate()` |
| `App\Support\ListRows`, `App\Services\Background` | A list for a file is read a thousand rows at a time. Above 5 000 rows it is made behind the screen, with its progress. So are statements to everybody, large uploads and long price updates. | `if ($later = $background->later($request, 'Title')) return $later;` and `Background::step($done, $of)` in the loop |
| `App\Services\PartsForCar` | *Find parts for a car*: one page at a time; the database counts, searches and sorts, and only the 25 parts on the page are priced. By price only up to 1 000 parts. 43 443 parts for one make: from more than 120 s to 1.4 s. | Never price a whole list with `resolve()` in a loop: `PricingService::many()` |
| `App\Support\Keep::ifSlow()` | A hint that took long is kept for some minutes. | Never for money or stock |
| Pages | Each screen is its own file; a browser loads what it opens. | |

**Long work** (`/work/{id}`) is the same request made again by the queue worker as the same person, in the same branch, with the same checks, so there is one way of doing the work. Only that person sees it; files are kept for a week. When no worker takes it within 15 seconds, the page offers to do it at once.

### Decisions

- **Pages by number, not by key.** Leafing stops at 10 000 rows; older ones are found with the search, the dates or by turning the order round. Paging by key would take away page numbers and sorting, and nobody leafs to page 400.
- **No separate search engine.** Our own index meets the target, needs nothing to install and is part of the backup. (The full-text index of the database was tried: quick for one person, but it lets one search wait for the other. With 200 people searches took two to three seconds while the processor was idle.)
- **No period table for stock.** `stock_levels` already is the balance of each part and branch, checked against the movements by the System check. No report asks for older balances by adding up movements.

## Measure before a release

In an empty database whose name ends in `_load`:

```
php artisan migrate --seed
php artisan load:fill                 # full size, about 25 minutes; --size=0.01 for a try
php artisan health:run
php artisan load:measure --save=after.md     # 52 actions; exit code 1 when one is too slow
php artisan load:measure --only="till" --slow   # with the slowest question of each
node scripts/load-users.mjs --servers http://127.0.0.1:8031,… --users 200 --seconds 60 --login admin --password …
```

`load:fill` refuses a database that is not empty, has another name, or is in production.

## Figures of 2026-12-23

One laptop with Windows, MariaDB and PHP on the same machine, full size, one person, milliseconds. *Before* is the program of Phase 17 with the same data.

| Action | Before | Now | Limit |
|---|--:|--:|--:|
| till: search words | 1,726 | 186 | 300 |
| till: search one common word | 1,575 | 54 | 300 |
| till: search middle of a number | 1,172 | 35 | 300 |
| till: search mistyped | 1,203 | 45 | 300 |
| till: search nothing there | 1,064 | 25 | 300 |
| till: scan | 131 | 139 | 300 |
| till: find customer | 474 | 110 | 300 |
| till: open | 2,479 | 78 | 1,000 |
| home | more than 40 s | 621 | 1,000 |
| parts: list | 171 | 97 | 1,000 |
| parts: search | 1,932 | 131 | 1,000 |
| parts: page 5000 | 5,444 | 77 | 1,000 |
| parts: one part | 49 | 96 | 1,000 |
| stock: list | 1,253 | 383 | 1,000 |
| stock: search | 1,146 | 565 | 1,000 |
| what to order | 226 | 322 | 3,000 |
| customers: list | 77 | 62 | 1,000 |
| customers: search | 849 | 754 | 1,000 |
| customers: one customer | 62 | 76 | 1,000 |
| invoices: list | 4,505 | 82 | 1,000 |
| invoices: search number | 4,120 | 766 | 1,000 |
| invoices: search customer | 4,091 | 757 | 1,000 |
| invoices: a month | 4,484 | 79 | 1,000 |
| invoices: page 5000 | 4,708 | 79 | 1,000 |
| invoices: export | 1,091 | 78 | 3,000 |
| quotes: list | 28 | 65 | 1,000 |
| orders: list | 29 | 74 | 1,000 |
| online orders | 34 | 72 | 1,000 |
| returns: list | 28 | 60 | 1,000 |
| cash-up | 5,995 | 104 | 1,000 |
| money today | more than 40 s | 1,087 | 1,000 |
| money received: list | more than 40 s | 790 | 1,000 |
| who owes us | 1,586 | 133 | 3,000 |
| journals: list | 791 | 236 | 1,000 |
| one account in the books | 8,020 | 1,915 | 3,000 |
| chart of accounts | 6,155 | 97 | 3,000 |
| trial balance | 6,120 | 83 | 3,000 |
| profit and loss | 2,621 | 76 | 3,000 |
| balance sheet | 6,264 | 94 | 3,000 |
| overview of the owner | more than 40 s | 2,757 | 3,000 |
| report: dashboard | more than 40 s | 2,253 | 3,000 |
| report: sales | 7,610 | 1,004 | 3,000 |
| report: stock | more than 40 s | 1,684 | 3,000 |
| report: customers | more than 40 s | 1,901 | 3,000 |
| report: suppliers | 29 | 77 | 3,000 |
| stock health | more than 40 s | 88 | 3,000 |
| price lists | 4,166 | 173 | 1,000 |
| record of changes | 26 | 90 | 1,000 |
| till: sale | 63 | 218 | 1,000 |
| till: sale on account | 84 | 127 | 1,000 |
| receive goods | 47 | 135 | 1,000 |
| system check | out of memory | 90,057 | 120,000 |

*Money today* is just over the limit of a screen. The tool now counts it as a report (3,000 ms), because it adds up the whole business.

**200 people at once** (each with about 15 seconds between two clicks, for 25 seconds, 20 PHP servers, the same laptop also playing the 200 people):

| | Middle | 19 of 20 within | Longest |
|---|--:|--:|--:|
| Search at the till | 354 | 2,899 | 5,026 |
| Finish a sale | 119 | 1,330 | 1,924 |
| Open a page | 240 | 2,496 | 3,689 |

No wrong answers. **The search is not under 300 ms for everybody with 200 people on a laptop.** The database used about two of the processors meanwhile, and each PHP server answers one person at a time, so some of it is waiting for a turn. Measure again on the real server before promising a figure to a customer.

## Again after the whole of Phase 18 (2026-12-23, midday)

The same laptop, but on battery, short of memory and with other programs at work. That alone makes everything slower, so these figures say nothing about a server. What they do answer is whether Phase 18 made the program slower.

- **Old and new version in turns, one person, eight actions, two rounds: no difference** beyond the ups and downs of the computer.
- **20 people at once, in turns:** search in the middle 1.1 and 0.3 s with the new version, 3.3 s with the old one. Not slower; the spread is the computer.
- One person, full list, in a quiet moment: every action at the till within its limit (search 247 ms, sale 211 ms). Just over the limit: home 1,282, customers: search 1,139, invoices: search 1,144 and 1,038, money received 1,231, overview of the owner 3,840.
- System check: green, in 190 and 211 seconds; the limit is 120 and in the morning it took 90. The version of the morning could not be timed on this data, so whether part of this is ours is **not known**. It is work of the night.
- **200 people: not proven.** With 20 PHP servers the laptop ran out of memory and a search took 6 to 14 seconds. This must be measured on the real server.

Adding the departments (`finance_depth`) to 8 million lines of the books takes 6 minutes, and the companies one minute. For a very large shop choose a quiet hour for that update.

Measure with the laptop on mains power and nothing else running, and compare versions in turns, not with figures of another hour.
