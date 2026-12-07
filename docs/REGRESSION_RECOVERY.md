# MiniMates recovery verification — December 7, 2026

## Diagnosis and repair

The public navigation lacked explicit member role choices. The repaired native
disclosure contains exactly Customer Login and Provider Login, using the existing
`login` route with presentation-only role parameters. Authentication continues to
read the trusted database role. The separate `admin.login` GET and
`admin.login.submit` POST routes and their authorization remain unchanged.
Escape returns focus to the disclosure; outside click/focus dismisses it.
The redesigned layout and existing business logic are preserved.

Baseline: `e8ce7aa`, already on `fix/restore-role-login-and-feature-integrity`.
Existing uncommitted recovery edits were preserved and reviewed. The branch is
stacked on the immersive redesign, open PR #18, above `develop` (`16811c6`).
A PR to develop therefore includes the redesign dependency; review #18 together
with this recovery. No branch was reset or replaced.

## Working database evidence

The reported pending migration was **already applied** when this inspection
started: `2026_12_03_000006_create_provider_commission_settlement`, batch 14.
It was not reapplied or rolled back. All four commission tables exist:
`provider_commission_obligations`, `provider_commission_payments`,
`commission_obligation_history`, and `commission_settlements` (currently empty).

Reviewed migration and live index/foreign-key metadata confirm assignment/payment
identity constraints, restricted deletes, unique assignment/payment/reference and
idempotency keys, generated unique pending/successful obligation keys, history
indexes, and the settlement-attempt composite foreign key. The migration also
enforces financial checks and refuses destructive rollback. Eloquent assignment,
obligation, provider/customer, payment, attempts and history relationships match
the schema. Independent MariaDB migration/finance tests exercise these constraints.

A fresh private full SQL backup was created before considering schema changes:
`storage/app/private/database-backups/before-f4-20261207-173314.sql`, 72,919 bytes,
SHA-256 `e4f7d23f9428117ade33547ae21d572021354efbd7d8598e95aaed2a25807e63`.
No working schema modification was needed or performed. Backup contents and
credentials are excluded from Git. Restore testing of this backup was not done.

HTTP-kernel requests with existing database users and array sessions returned
**200** for `/customer/dashboard`, `/provider/dashboard`, and `/admin`.
These checks established authenticated sessions internally; they did not change
passwords or submit existing-user credentials in a browser. Credential-based
authentication, redirects, session rotation, suspension, CSRF, and role isolation
are covered using isolated test accounts in the automated suite.

## Separate database diagnostic error

The server is MariaDB 10.4.32, configured through Laravel's `mysql` connection.
`php artisan db:show` reproduces SQLSTATE 42S02 for
`performance_schema.session_status`: Laravel's MySQL thread-count diagnostic
queries that MySQL-specific table. The existing `mariadb` connection uses
`information_schema.global_status` instead. Switching the diagnostic exposed a
second independent issue: PHP CLI does not enable `intl` by default.

Verified successful command:

```powershell
php -d extension=intl artisan db:show --database=mariadb
```

No vendor files, system tables, working connection defaults or PHP configuration
were modified. The plain command retains its diagnostic limitation. The diagnostic
lists other schemas accessible to the local database user; application table
verification used the configured application database directly.

## Regression results

| Scope | Actual result |
| --- | --- |
| Full Laravel suite, SQLite `:memory:` forced by phpunit.xml | 417 passed, 4,008 assertions; 51.33 seconds |
| F1 booking/catalog/customer dashboard | Passed in full suite |
| F2 provider dashboard/profile | Passed in full suite |
| F3 bids; F4 bid acceptance; F5 assignment | Passed in full suite |
| F6 progress/completion; F7 admin auth; F8 dashboard | Passed in full suite |
| F8.1 moderation/reports/verification/suspension | Passed in full suite; merged PR #12 |
| F8.2 disputes/evidence/authorization | Passed in full suite; merged PR #14 |
| F8.3 payments/refunds/payouts/ledger | Passed in full suite; merged PR #15 |
| F8.3.1 MiniPay/four methods/cash | Passed in full suite; merged PR #16 |
| F8.3.2 commission/financial closure | Passed in full suite; merged PR #17 |
| `commission-qa.php init` with dedicated recovery run | Isolated MariaDB upgrade and legacy preservation passed |
| `commission-qa.php race` | Initiation/idempotency/double collection/dispute/refund races passed |
| `commission-qa.php verify-working` | Original values in all 27 monitored working tables unchanged |
| `npm run test:browser` | Six viewport widths, 16 catalog links, exact two-option role menu, mobile/Escape, reduced motion, no-JS, original auth form fields passed |
| Browser JS/asset errors | None reported |
| Composer strict validation, project check, Pint, Blade compilation | Passed |
| Production build; public JavaScript syntax; diff whitespace | Passed |

The new landing tests cover role entry URLs, separate admin form, malformed role
input and forged privilege fields. No authentication engine, migration, controller,
middleware, password or account role was replaced. Screenshots of the final member
menu are in `docs/screenshots/role-login/`.

Browser checks exercised public pages and forms, not complete credential-based
customer/provider/admin marketplace journeys. Working dashboards were checked
through Laravel's HTTP kernel. Full production MySQL workflow testing, physical
mobile/assistive technology testing and hosted CI are separate from local results.
The isolated MariaDB QA database and private evidence are retained for inspection.

## Delivery

Verified origin: `https://github.com/lalam2310030-source/minimates.git`.
GitHub connectivity initially failed DNS resolution, then recovered. Open PR #18
is the redesign dependency. Recovery delivery status is reported in the final
response and its PR; neither `main` nor `develop` is directly pushed.
Merge requires successful CI and required reviews without bypassing protection.
