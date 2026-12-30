# Running it large

> For us. One server for many shops: [hosted.md](hosted.md). This page: several servers, watching them, and what a large customer may ask for. Settings are in `config/ops.php` and `config/database.php`.

## What was really tried (2026-12-23, one laptop)

| Tried | Result |
|---|---|
| Move a shop with 109 MB and 313,000 rows to another MariaDB server while something kept writing | Shut for 26 seconds; 164 tables equal; nothing lost |
| The same with a program that ignores that the shop is shut | Noticed, put back, nothing lost |
| Two app servers on one database | Signed in on one, worked on the other |
| Reports from a reading copy (MariaDB replication) | Read there; till and lists stayed on the main one |
| The copy five minutes behind | Reports read from the main database by themselves |

**Not tried, because it needs real machines:** a server that burns down, a load balancer, shared network storage, certificates for a real domain. Practise the four drills below before promising anything.

## Two app servers

```
visitors → load balancer (HTTPS) → app 1, app 2 → main database → copy of the database
                                        ↘ shared folder: storage/ ↙
```

| Part | How |
|---|---|
| Load balancer | Asks `/up` of each app server every 10 seconds. No need to keep a visitor on one server |
| App servers | Same code, same `.env`, same `APP_KEY`. `SEVERAL_SERVERS=true`, `TRUSTED_PROXIES=` address of the balancer |
| Shared by all | `SESSION_DRIVER=database`, `CACHE_STORE=database` (or `redis`), `QUEUE_CONNECTION=database`. System check says so when one is not |
| Folder `storage/` | One network folder for all, with its own backup. Photos, signatures, logos and backups are in it. Keep `storage/framework/views` and `storage/logs` on the server itself |
| Scheduler | `schedule:run` on **both**. Each job runs on the first that gets there |
| Queue workers | At least one on each server |
| Main database | MySQL/MariaDB with binary log, `sync_binlog=1`, `innodb_flush_log_at_trx_commit=1` |
| Copy of the database | Replication, `read_only=1`. For heavy reports and to take over |

**An app server fails:** the balancer leaves it out. Nobody does anything.
**The main database fails:** this is done by hand, on purpose; a machine that decides wrongly makes two truths.
1. Be sure the old one is off and stays off.
2. On the copy: wait until it has done everything it received, `STOP SLAVE; RESET SLAVE ALL; SET GLOBAL read_only=0;`
3. Put its address in `DB_HOST` / `CENTRAL_DB_HOST` / `DB_{NAME}_HOST` on every app server, take `..._READ_HOST` out, `config:cache`, restart PHP and the workers.
4. Run `businesses:run "health:run"`. What was saved in the last second may be missing: tills that sold without internet send theirs by themselves.
5. Make a new copy the same day.

**Drills before the first such customer, and each half year:** switch off an app server during work; take over with the copy; put back a backup (`businesses:check-backup`); fill the disk of a test server and see that we are told.

## Watching

| Address | Says |
|---|---|
| `/up` | The program runs |
| `https://shop.../up/shop` | This shop answers with its own database |
| `/up/deep?key=` (`MONITOR_KEY`; better as `Authorization: Bearer`) | Database, database servers, scheduler, queue, disk, backups. 200 = all good, 503 = something is not |

Let a program **outside** our own network ask these every minute; we cannot see from inside that our line is down. Faults that the platform finds itself go to `PLATFORM_ALERT_EMAIL` and, as `{"text": "..."}`, to `ALERT_URL`.

## Own database server

1. `.env`: `DATABASE_SERVERS=big1` and `DB_BIG1_HOST`, `_PORT`, `_USERNAME`, `_PASSWORD` (a login that may create databases and users, and see and stop the work of others: `PROCESS`, `CONNECTION ADMIN` or `SUPER`). With a reading copy also `_READ_HOST`, `_READ_PORT`.
2. `config:cache`, restart PHP and workers, `platform:servers --add=big1` (`--most=20 --open` for a server that takes new shops).
3. Agree a time with the customer. `businesses:move address big1`.

What it does: an ordinary backup while everybody works; shuts the shop; copies; takes the login off the old database and stops whoever is still busy there; compares every table and the books; only then switches. Any difference: the shop goes on where it was. About a minute for each 200 to 300 MB on ordinary disks; try it with their test copy first.

After seven days: `businesses:move address --finish` removes the old database. The nightly backup covers the new one from the first night.

## Reading copy for heavy reports

`DB_READ_HOST` (one business or our main server) or `DB_{NAME}_READ_HOST`. Reports, financial reports and *Books* are then read there (`config/ops.php` › `read_copy`). `read-copy:beat` writes the time every minute; when the copy is more than `DB_READ_MAX_BEHIND` seconds behind (120) or does not answer, the main database is used and it is in the log (`read_copy.behind`). The login of the shop must exist on the copy: replication brings it along when the `mysql` database is copied too.

## Own web address

1. The customer makes a **CNAME** from `spares.example.co.za` to `address.ourdomain`.
2. Console › the business › *Add their own address*. It is refused until the address leads to us.
3. The certificate: let the web server ask for it by itself. Caddy:

```
{
    on_demand_tls {
        ask https://ourdomain/certificate-ok
    }
}
https:// {
    tls {
        on_demand
    }
    reverse_proxy 127.0.0.1:8080
}
```

4. *Make it the main one*. Links and emails use it from then on; the old address keeps working, so printed QR codes do too.
5. Tills that sell without internet belong to one address: send what they hold, then set them up again at the new one. A work account (Microsoft, Google) needs the new return address.

## Own test copy

Console › *Make a test copy*: their real data at `address-test.ourdomain`. No emails, no connections, no keys, fiscal receipts only to the test. People sign in as in the shop. It holds personal details, so it is made only when the customer asks, and removed afterwards.

**Trying a new release before it reaches the shop:** the test copy is in wave 1, so `businesses:update --wave=1` brings it along. When the customer must see it days earlier, put the new release in a second folder on the server (`/srv/next`, same `.env`, new `APP_RELEASE`), let the web server send `*-test.ourdomain` there, and run the update from that folder with `--business=address-test`.

## Chosen update time

Console › *Updates and service*: a day and an hour. `businesses:update --wave=` leaves these shops out; `businesses:update --due` (every quarter of an hour) does them within two hours from the chosen one, after our own and the volunteers. Until then the shop works with the new program on the old database, which is why database changes only add ([database.md](../coding-standards/database.md)). No longer than 14 days; for more, serve that shop from the folder of the old release.

A failed update is not tried again by itself: look, then `businesses:update --business=address`.

## Agreed service

Console › *Updates and service*: how many per cent available and an answer within how many hours. `platform:watch` then asks the shop every minute at its own address. Two bad minutes one after the other: we are told. On the first of the month the customer gets the report; *This month* shows it at any time.

- Shut by us for an update, a move or a backup put back: shown, not counted.
- A minute in which nobody measured counts **against** us: perhaps everything was down.
- 99.5% is 3 hours 39 minutes in a month, 99.9% is 44 minutes. **Do not promise more than 99.5% with one app server.**

What we promise: [support-terms.md](support-terms.md).
