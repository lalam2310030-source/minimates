# MiniMates

Laravel 12 application for exploring sample services, customer service requests,
profile management and recorded booking activity. PHP 8.2 or newer is required.

Local preview: <http://localhost:8080/minimates/>

## Start here

1. Run `composer install`.
2. Run `php tools/prepare-environment.php` to create a local environment without replacing an existing key.
3. Set database credentials in `.env`, then run `php artisan migrate`.
4. Run Apache/MySQL in XAMPP, or use `php artisan serve`.

See [local setup](docs/LOCAL_SETUP.md) for the Apache public directory and URL configuration.

## Immersive public website

The public landing page uses the red, black and off-white design system, original
metallic SVG illustrations and a continuous scroll-driven ribbon. Login,
registration and public service discovery share the visual tokens. Dashboards
and financial workflows retain their existing interfaces.

Built frontend assets are committed for XAMPP, so Node is only needed when
changing the animation source or upgrading dependencies:

```sh
npm ci
npm run build
```

See [redesign implementation and verification](docs/IMMERSIVE_REDESIGN.md) for
the component map, browser checks, screenshots, measured results and limitations.

## Shared dashboard theme

Customer, provider and administrator workspaces use a shared mint, lavender-gray
and white visual system. At mobile widths, customer and provider navigation opens
as a keyboard-dismissible off-canvas panel; administrator navigation retains its
existing menu behavior. The theme changes presentation only and does not change
role access or dashboard data. Public pages and authentication screens keep their
existing styles. See [dashboard theme notes](docs/DASHBOARD_THEME.md).

## Feature ownership

| Feature | Backend | Views | Assets | Tests |
| --- | --- | --- | --- | --- |
| Home presentation | `app/Features/Catalog/CatalogController.php` | `resources/views/features/home` | `public/assets/{css,js}/features/home` | `tests/Feature/Home` |
| Login | `app/Features/Login` | `resources/views/features/login` | `public/assets/{css,js}/features/login` | `tests/Feature/Login` |
| Registration | `app/Features/Registration` | `resources/views/features/registration` | `public/assets/{css,js}/features/registration` | `tests/Feature/Registration` |
| Shared authentication | `app/Features/Auth` | `resources/views/layouts/auth.blade.php` | `public/assets/{css,js}/shared/auth.*` | `tests/Feature/Auth` |
| Service catalog | `app/Features/Catalog` | `resources/views/features/catalog` | `public/assets/{css,js}/features/catalog` | `tests/Feature/Catalog` |
| Booking requests | `app/Features/Booking` | `resources/views/features/booking` | `public/assets/{css,js}/features/booking` | `tests/Feature/Booking` |
| Customer dashboard | `app/Features/Dashboard` | `resources/views/features/dashboard` | `public/assets/{css,js}/features/dashboard` | `tests/Feature/Dashboard` |
| Customer profile | `app/Features/Profile` | `resources/views/features/profile` | `public/assets/css/features/profile` | `tests/Feature/Profile` |
| Bidding posts | `app/Features/BiddingPosts` | `resources/views/features/bidding-posts` | `public/assets/css/features/bidding-posts` | `tests/Feature/BiddingPosts` |
| F4 bid acceptance | `app/Features/BidAcceptance` | `resources/views/features/bid-acceptance` | `public/assets/{css,js}/features/bid-acceptance` | `tests/Feature/BidAcceptance` |

F4 lets task owners compare proposals and select one provider. See
[bid acceptance](docs/BID_ACCEPTANCE.md) for the deadline policy, backup/migration
steps, concurrency checks, browser QA and review evidence. Task progress belongs to F5.

Shared code is explicit: models in `app/Models`, identity validation in `app/Rules`,
view helpers in `app/Support`, reusable templates in `resources/views/components`,
and shared frontend assets in `public/assets/{css,js}/shared`.

## Acknowledgements

thanks, Lakib

## Checks

```sh
composer check
```

This runs PHP syntax/asset checks, isolated feature tests, Blade compilation and
Laravel Pint. GitHub Actions also checks JavaScript syntax. Tests use an in-memory
SQLite database and fake upload storage, leaving local customer records untouched.

## Working on a feature

Read [CONTRIBUTING.md](CONTRIBUTING.md) for the initial GitHub upload and the
branch → pull request → merge workflow. Shared dependencies belong in the same
pull request when a feature needs them; copying one feature folder alone is not
a complete Laravel installation.

Read [feature flows](docs/FEATURES.md), [engineering decisions](docs/ARCHITECTURE.md)
and the [eight golden rules review](docs/UI_REVIEW.md) before making changes.
The [file feature guide](docs/FILE_GUIDE.md) explains each source file. Follow the
[password hashing walkthrough](docs/PASSWORD_HASHING.md) to see exactly where
registration and profile passwords become hashes.

## Current scope

Implemented: customer/provider registration and login, sample catalog search,
pending booking requests with private history/details, customer dashboard,
contact/password/photo updates, customer-owned bidding posts, provider discovery
and bidding, and atomic customer bid acceptance with provider selection indicators.

Task progress and customer-confirmed completion are implemented for bidding assignments.
Confirmed appointments, payments and notifications remain future work. Booking requests save trusted sample listing
snapshots with pending status; they do not assign a provider or confirm availability. Personal-care categories can be
selected for requests even when the sample catalog has no matching listing.

Never upload `.env`, uploaded photos, database exports, runtime caches or `vendor/`.
The project `.gitignore` excludes those local files. Commit `composer.lock` so
another checkout installs the same dependencies.

Follow [the new feature guide](docs/NEW_FEATURE_GUIDE.md) for file placement and review.
The [auth separation milestone](docs/AUTH_SEPARATION.md) records the changes and verification.
See the [F1 booking report and local test guide](docs/SERVICE_BOOKING.md) for database
changes, the end-to-end flow, browser QA, and a ready-to-review PR description.

## F5 task assignments

F4 selections now appear under **My Assignments** for the selected provider.
Providers confirm receipt using a protected form; customers see the saved state
on their task, selection, assignment details and dashboard after reload.
The existing `task_assignments` row remains the single winning record.

Back up with `php tools/backup-database.php`, then run `php artisan migrate`.
Only a nullable receipt timestamp and a provider/state index are added.
Run `php artisan test --filter=TaskAssignment` and `composer check`.
See [F5 implementation and QA](docs/TASK_ASSIGNMENT.md) for routes, security,
MariaDB concurrency checks and browser instructions. F6 work progress is separate.

## F6 task progress and completion

Assigned providers can start acknowledged work, post saved progress notes and
submit completion. The task owner reviews the submission, confirms completion,
or requests a correction. Corrections reopen work while preserving prior submissions.
Both dashboards link to progress; completed assignments retain read-only history.

Back up with `php tools/backup-database.php`, then run `php artisan migrate`.
F6 adds lifecycle timestamps/version and two history tables, reusing the F4/F5 row.
Run `php artisan test --filter=TaskProgress` and `composer check`.
See [F6 architecture, routes and verification](docs/TASK_PROGRESS.md).

## F7 administrator access

Open `/admin/login` for the Administration Portal. Provision a new administrator
from a trusted interactive terminal with `php artisan minimates:admin-create`.
For this XAMPP setup, use [Admin Portal](http://localhost:8080/minimates/admin/login).
Apache listens on port **8080**; omitting the port opens a different local server.
The command asks for name, email, phone and a hidden, confirmed strong password;
it never promotes an existing account. No default administrator is seeded.
Windows password prompts show stars while typing. If an older prompt is still
running, press Ctrl+C and rerun the command to use the corrected secure reader.

The existing users table and Laravel session guard are shared by all three roles.
The applied role migration already supports admin, so F7 needs no new migration.
Admins reach `/admin`; customer/provider routes keep their existing restrictions.
Admin Home now opens the F8 monitoring dashboard described below.
See [F7 setup, security, routes and verification](docs/ADMIN_AUTH.md).

## F8 admin dashboard and platform monitoring

Open [the dashboard](http://localhost:8080/minimates/admin) after F7 login.
Administrators can inspect live statistics, customers, providers, bookings, posts,
bids, assignments, F6 progress/corrections, analytics and audit logs. Search,
filters and pagination run on the server. Management is read-only; suspension,
deletion, role changes and administrative completion overrides were deferred in F8.
F8.1 adds the audited management controls described below.

F8 adds an audit foundation and monitoring indexes through two additive migrations.
Back up before `php artisan migrate`. Run `php artisan test --filter=Admin` and
`composer check`. See [F8 files, routes, migrations and verified scenarios](docs/ADMIN_DASHBOARD.md)
and [branch integration](docs/GITHUB_BRANCHING_PLAN.md).

## F8.1 admin management and moderation

Admin account details now support confirmed suspension/reactivation with reasons
and history. Suspended members cannot log in or continue using existing sessions.
Providers can submit professional verification with optional private evidence;
admins approve/reject requests. Admins can hide/restore task visibility without
changing task lifecycle or assigned work. Eligible members can report related
accounts/tasks, and admins review/resolve/dismiss reports with explanations.
Every admin decision is transactional and audited.

Back up the database, review the additive F8.1 migration, then run `php artisan migrate`.
Keep private evidence and backups outside Git. Run `composer check` and the admin tests.
See [F8.1 implementation, routes, security and QA](docs/ADMIN_MANAGEMENT.md).

## F8.2 complaints and dispute resolution

Customers and assigned providers can open private service cases from booking or
assignment details. Both parties can respond and submit private PDF/image evidence.
Administrators investigate, request responses, escalate and record justified final
decisions, with version checks, immutable history and transactional audit events.
Booking complaints without an assigned worker remain platform cases with no
invented respondent. F8.1 account/task Reports remain separate and fully available.

The existing light admin/member layouts now include My Disputes, the admin queue,
real case KPIs and recent outcomes. Decisions do not execute refunds or alter
original work. Back up before the additive four-table migration, then run
`php artisan migrate`. See [F8.2 rules, routes, evidence security and QA](docs/DISPUTES.md).

## F8.3 simulated payments, refunds and payouts

Completed, customer-confirmed assignments can generate a trusted BDT obligation
and simulated checkout. Customers view history and request refunds; administrators
review, approve and separately execute simulated refunds and eligible provider
payouts. Providers view their own payout records. The admin dashboard includes
financial queues, exact aggregate metrics, charts, balanced journals and audit history.

**Simulation Only:** no actual funds, credentials or payment gateways. Direct
pending bookings remain ineligible; the academic platform fee is zero. Refund/
payout exposure, idempotency and concurrent processing are guarded transactionally.
Back up before applying the additive six-table migration. See
[F8.3 rules, routes, schema, verification and source manifest](docs/PAYMENTS.md).

## F8.3.1 four payment methods and MiniPay

My Bidding Posts now leads from confirmed completion to **Pay Now**, then Cash,
Digital Payment, Card or MiniPay. Cash requires independent participant statements;
electronic methods are simulators. Admin manages platform-funded offers, versioned
future-proposal commission and separate simulated cash commission settlement.
Providers see agreed fees/net and settlement status. Refunds reconcile actual
customer payable, promotion cost and provider entitlement. Legacy agreements remain.
**Simulation Only:** no funds, credentials or stored wallet. Back up before the
additive migration. See [F8.3.1 report](docs/MINIPAY.md).

Cash confirmations are visible directly on the Provider Dashboard; admin finance
links Cash Payment Monitoring with conflicting-claim cases and decision history.
See [cash confirmation workflow](docs/CASH_CONFIRMATIONS.md).

## F8.3.2 mandatory provider commission settlement

Customer-confirmed work now has a separate commission obligation and financial
closure state. Cash leaves commission due; the assigned provider initiates Digital
Payment or Card simulation, then records a separate simulator result. Electronic
customer payments retain the agreed fee through withholding, so the provider is
never charged again. Final closure also checks customer payment, refunds, disputes
and any required provider payout. Original F6 completion timestamps remain intact.

Provider commissions/history and the admin simulated commission wallet expose
stored attempts, exact amounts, ledger entries and closure history. All balances
are **Simulation Only**. Customer Cash/Digital/Card/MiniPay remain available.
Back up before the additive migration, then run `php artisan migrate` and
`php artisan commissions:sync`. See [F8.3.2 policy, deployment and verification](docs/PROVIDER_COMMISSION.md).
