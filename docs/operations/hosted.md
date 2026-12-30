# Running SparesPro for many businesses

> For us, not for shops. Design: [product/10-saas-architecture.md](../product/10-saas-architecture.md). A shop that runs its own PC uses [deployment.md](deployment.md) with `TENANCY_ENABLED=false`; nothing here applies to it.

## Set up a server

1. Install as in [deployment.md](deployment.md) (code, PHP 8.3+, MySQL, queue worker, scheduler, HTTPS). Do **not** run `migrate --seed`.
2. Point the web domain **and** `*.domain` at the server, with a wildcard HTTPS certificate.
3. `.env`:

| Key | Meaning |
|-----|---------|
| `TENANCY_ENABLED=true` | Many businesses |
| `TENANCY_BASE_DOMAIN` | Our domain, e.g. `example.co.za`. Shops are `shop.example.co.za`, our console is `console.example.co.za` |
| `APP_URL` | `https://` + the domain |
| `APP_ENV=production`, `APP_DEBUG=false`, `DEBUGBAR_ENABLED=false` | Always |
| `CENTRAL_DB_DATABASE` | The register. Its own database |
| `CENTRAL_DB_USERNAME` | Must be allowed to create databases and users. Shops never use it |
| `TENANCY_DB_PREFIX` | Start of every business database name, e.g. `sp_` |
| `SESSION_DOMAIN` | **Leave empty.** Setting it would share sign-ins between shops |
| `APP_RELEASE` | Version number; change it with every release |
| `PLATFORM_ALERT_EMAIL` | Who hears about faults |
| `PLATFORM_BACKUP_DIR`, `PLATFORM_BACKUP_KEY` | Second location and its key (`platform:backup-key`). **Keep the key somewhere else too** |

4. `php artisan platform:install`, then `php artisan businesses:create "Name" address "Owner" owner@email`.
5. Turn on MySQL binary logs, so a shop can be brought back to a chosen minute.

## Every day

| Task | Command |
|------|---------|
| See all businesses | `businesses:list` |
| Run something in one shop | `businesses:run "health:run" --business=address` |
| Night work now | `businesses:nightly --all` |
| Prove a backup | `businesses:check-backup --business=address` |

Plain `migrate`, `db:seed` and `backup:run` are refused: they do not say which business.

## New release

1. `platform:install` (central database), deploy the code, set `APP_RELEASE`, restart PHP-FPM and `queue:restart` ([speed-and-size.md](speed-and-size.md)).
2. `businesses:update --wave=0` (ours), look, then `--wave=1` (volunteers), `2` (first tenth), `3` (everyone).
3. A shop is shut for the seconds its own update takes (page 503; tills set up for it sell offline). A wave stops at the first fault. That shop is put back from the backup taken a moment before and stays on its old data; read the message in `releases`.

Database changes: **add first, remove one release later** ([database.md](../coding-standards/database.md)).

## Something went wrong

| Trouble | Do |
|---------|----|
| One shop lost data | `businesses:restore address /full/path/backup.sql.gz`. The state just before is kept. For a chosen minute, load the backup into a spare database and replay the binary log |
| Server lost | New server, same `.env`, restore the central database, then each shop from the second location (`.enc` files are accepted; photos and signatures that are missing come back with it) |
| One shop slows the others | Find it in the slow-query log; give it its own server ([large-setup.md](large-setup.md)) |
| A shop may have seen another's data | Take the site down, keep the logs, call the lawyer. POPIA has reporting duties |

## Moving the shop that runs today

`businesses:adopt {old database} "Name" address "Owner" email --logo=/old/public`. It only reads the old database, compares every account balance, stock value, debtors, creditors and row counts, and removes the copy if one cent differs. The old signing key goes with it, so printed QR codes stay valid at the new address. Practise first; keep the old installation until its owner signs off.

## Practice shops

Each shop can have one, made with one press under *Ask for help* (about 3 seconds). It is a business with `practice_of` set: no plan, no bill, no backup, no email, hidden in the console list, updated with the others, and removed together with its shop. It counts as a database for `max_businesses`.

## Several servers, watching, large customers

[large-setup.md](large-setup.md) and [support-terms.md](support-terms.md).

## Not done yet

A real server, wildcard certificate, monitoring, binary-log restore, and a load test on that server. Do not take paying customers before these.

## Our console, plans and billing (Phase 11)

- Our own people sign in at `console.{base domain}`. The first one: `php artisan platform:staff you@example.com "Your Name"` prints a one-time link; choose a password and scan the code with a phone. Lost phone: run it again. Everybody after that is added in the console under *Our staff*.
- Have **two** people with the role Owner: putting back a backup and deleting a shop need a second person.
- `platform:daily` runs at 05:30: invoices, reminders, card attempts and statuses. Safe to run again.
- Fill in *Rules › Our own details* first: they print on every invoice. An empty VAT number means we charge no VAT. Sign-up stays closed until the terms and the privacy notice are filled in.
- Bank transfers: *Money › Load* a CSV with the columns Date, Description and Amount. Lines loaded before are skipped. Nothing is booked until somebody presses *Book it*.
- A shop without a plan (*No plan*) is a private agreement: everything is allowed and nothing is invoiced.
- Card payments: write a class that implements `App\Platform\Billing\PaymentGateway` and name it in `PLATFORM_PAYMENT_GATEWAY`. The provider sends its messages to `/payments/event` on the base domain.
- `php artisan serve` drops most environment settings; when trying this on one computer add `--no-reload`.

## Somebody lost the phone they sign in with

The owner or manager of the shop presses *Phone lost* on the person's page. Only when the **only owner** lost both the phone and the recovery codes do we help, and first we make sure who is asking (call the number in the register, not the number they give):

```bash
php artisan businesses:run "people:two-step-off <username>" --business=<id or address>
```

It is written in the shop's own list of changes. A shop that moves to another server starts with the password only, because the phone keys were locked with the key of the old server.
