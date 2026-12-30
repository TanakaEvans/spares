# Tasks — Phase 9: SaaS foundation (many businesses, one application)

> Legend: `[ ]` todo · `[~]` in progress · `[x]` done — a task is only `[x]` when code is written, automated tests pass, AND the feature was functionally exercised per [testing-strategy.md](../testing-strategy.md).
>
> **Status: APPROVED 2026-12-22, software built and tested 2026-12-22; hosting, domain and the pilot move remain.** Spec: [product/10-saas-architecture.md](../product/10-saas-architecture.md). First because every later feature is cheaper to build on it than to move onto it. Business screens do not change in this phase.

---

## 9.0 Before starting
- [x] Owner approves Phase 9 and decisions D1, D6, D9, D11, D12 in [product/09-roadmap.md](../product/09-roadmap.md) — done 2026-12-22
- [x] Put the project under git (done by the owner; work happens in `main`) — done 2026-12-22
- [ ] Tag `v1.0-pilot` (owner)
- [x] Automatic test run on every push — done 2026-12-22
- [x] Full backup of the local `spares` database, restored into a separate database: 103 tables, 2,544 rows, all checksums equal — done 2026-12-22
- [ ] Same test on the pilot shop's own computer, if it runs on another machine
- [x] **Fixed:** `OperationsHealthTest` emptied the live `storage/app/backups` on every test run. Tests now use a throwaway storage folder (`tests/bootstrap.php`) — done 2026-12-22
- [x] Lock file held six Symfony libraries that need PHP 8.4 while the project promises 8.3; moved to their 7.4 versions — done 2026-12-22
- [x] Install library security updates (`composer audit` on 2026-12-22: 85 notices in 14 packages, including Laravel and Symfony); needed before anything is hosted — done 2026-12-22
- [ ] Choose the web domain

## 9.1 Trial (three days, thrown away afterwards)
- [x] Install the tenancy package (3.10.1, in `main`, not switched on); run two businesses side by side with the existing screens — done 2026-12-22
- [x] Prove: switching of database, cache, files, queue; login; till sale; PDF; import; public document check — done 2026-12-22
- [x] Measure: time to create a business, size of an empty one, time to migrate 50 — done 2026-12-22
- [x] Write the result into the spec; confirm or change the package and the database-per-business decision — done 2026-12-22

## 9.2 Central database and register
- [x] Central connection and migrations in their own folder: `businesses`, `business_domains`, `database_servers`, `platform_users`, `platform_audit_logs`, `releases`, `usage_snapshots` — done 2026-12-22
- [x] Central database also holds the queue and its own cache table (the background worker needs one) — done 2026-12-22
- [x] Business migrations separated from central ones; existing 40 files unchanged — done 2026-12-22
- [x] One database user per business, limited to its own database; passwords encrypted — done 2026-12-22
- [x] Register records server, status, version for every business — done 2026-12-22

## 9.3 Finding and switching the business
- [x] `IdentifyBusiness` middleware by web address, before session and login; unknown address → a friendly "we cannot find that shop" page (the package gives an error page) — done 2026-12-22
- [x] Host-only cookies; business id in every log line — done 2026-12-22
- [x] Public site address and business address in separate route groups (console: Phase 11) — done 2026-12-22
- [x] `TENANCY_ENABLED=false` keeps today's single-business mode on the same code — done 2026-12-22
- [x] Console commands: run for one business or for all — done 2026-12-22

## 9.4 Remove everything that would mix customers (spec §10.6)
- [x] `SettingsService` and `CurrencyService`: forget memory on switch; per-business cache prefix — done 2026-12-22
- [x] Own cache switcher: the package's needs cache tags, which the database cache does not have. Without it the trial showed Shop B using Shop A's name — done 2026-12-22
- [x] Permission-check and heartbeat cache keys — done 2026-12-22
- [x] Logos out of `public/uploads` into per-business storage, served by a checked route; existing logo moved — done 2026-12-22
- [x] Imports, price files, slips, exports and backups in per-business storage — done 2026-12-22
- [x] Technical log and server checks removed from business screens (correction: the Technical log lists only a shop's own posted entries, so it stays; the server checks and the Backups screen are hidden) — done 2026-12-22
- [x] Queue jobs, emails and notifications carry the business — done 2026-12-22
- [x] Scheduler runs per business, spread through the night — done 2026-12-22
- [x] Own document-signing key per business; pilot keeps the current key; business in the verify address; old QR links still open — done 2026-12-22
- [x] Remaining `env()` use in app code (`BackupService`) moved to config — done 2026-12-22
- [x] Debug bar never on a hosted server: the program switches it off whatever `.env` says — done 2026-12-22

## 9.5 Creating a business
- [x] `ProvisionBusiness`: register → database and user → tables → starting data → owner login; undo on failure; alert — done 2026-12-22
- [x] Pilot shop's name, logo, phones and address leave the seeders (`SuperuserSeeder` and any other); a new business starts blank — done 2026-12-22
- [x] No shared default password: the owner sets their own by a one-time link — done 2026-12-22
- [x] Template database per release, copied at creation; target under two minutes — done 2026-12-22

## 9.6 Updating all businesses
- [x] `businesses:update` in waves, with backup before each and stop on failure or red System check — done 2026-12-22
- [x] Permission keys, settings and reference data added without overwriting the owner's changes — done 2026-12-22
- [x] Written rule in `docs/coding-standards/database.md`: add first, remove later — done 2026-12-22

## 9.7 Backups per business
- [x] Nightly full per business; second location; encrypted — done 2026-12-22
- [ ] Continuous change logs (MySQL binary logs) on the real server
- [x] Restore one business to a backup without touching others — done 2026-12-22
- [ ] Restore to a chosen minute (needs the binary logs)
- [x] Monthly restore test, recorded — done 2026-12-22

## 9.8 Isolation tests
- [x] `TenancyIsolationTest` per spec §10.14, walking every named route with two businesses holding the same ids — done 2026-12-22
- [x] Existing suite passes with tenancy on and off — done 2026-12-22
- [x] Failure test: queue worker alternating between two businesses — done 2026-12-22

## 9.9 Hosting (waits for a server and a web domain)
- [ ] Test and live environments built by script; HTTPS for every business address
- [ ] Monitoring and alarms per spec §10.11
- [ ] Load test: many small businesses plus one big one; record the real number per server
- [x] Runbook `docs/operations/hosted.md`: deploy, restore, move a business, incident — done 2026-12-22

## 9.10 Move the pilot shop (only with the owner's sign-off)
- [x] `businesses:adopt` copies, compares to the cent and undoes itself on any difference; practised on the development database — done 2026-12-22
- [ ] Practise on a copy of the pilot's real database
- [ ] Register as business one; compare trial balance, stock value, debtors, creditors to the cent
- [ ] Old installation kept untouched until sign-off

## 9.11 Docs
- [x] `docs/architecture.md` (new top level: platform → business → branch), `deployment.md`, `backup-and-resilience.md`, `system-health.md`, `testing-strategy.md`, glossary — done 2026-12-22
- [x] AGENTS.md: tenancy rules for every new feature (no static memory, no shared paths, jobs carry the business) — done 2026-12-22

## 9.12 Found by the isolation walk
- [x] Daily cash-up print crashed (missing title) — done 2026-12-22
- [x] Three Sections addresses pointed at screens that do not exist; removed — done 2026-12-22
