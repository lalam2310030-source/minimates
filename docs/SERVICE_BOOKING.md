# F1: Customer Service Booking System

Implemented on `feature/service-booking`, November 27, 2026.

A customer can open a sample service, request a preferred date and location,
submit the form, see a saved-request confirmation, browse private booking history,
and see the new pending request reflected in dashboard totals. This creates a
pending request; it does not assign or verify a provider, reserve availability,
confirm a quote, collect payment or change a booking's status.

## Repository baseline

The starting application already included the separated Login and Registration
features. Its baseline was 48 passing tests with 380 assertions and 25 registered
routes. The working tree still contained the previous auth milestone and the
original staged baseline, with no initial commit, `development` branch or configured
remote. The original staged contents were preserved and no commits, pushes, pull
requests or merges were performed.

Before implementation, current source files were backed up to:

```text
C:\Users\User\AppData\Local\Temp\minimates-before-booking-20261127-161153.zip
```

The file inventory below compares against that working-tree snapshot, so it does
not attribute the previous auth milestone's files to F1.

## Files created

- `app/Features/Booking/BookingController.php`
- `app/Features/Booking/BookingService.php`
- `app/Features/Booking/StoreBookingRequest.php`
- `database/migrations/2026_11_27_000000_add_request_details_to_bookings.php`
- `docs/SERVICE_BOOKING.md`
- `public/assets/css/features/booking/booking.css`
- `public/assets/js/features/booking/booking.js`
- `resources/views/features/booking/create.blade.php`
- `resources/views/features/booking/index.blade.php`
- `resources/views/features/booking/show.blade.php`
- `resources/views/layouts/customer.blade.php`
- `tests/Browser/service-booking.cjs`
- `tests/Feature/Booking/BookingTest.php`
- `tools/booking-browser-fixtures.php`

## Files modified

- `.github/pull_request_template.md`
- `README.md`
- `app/Models/Booking.php`
- `config/frontend.php`
- `config/home.php`
- `docs/ARCHITECTURE.md`
- `docs/FEATURES.md`
- `docs/FILE_GUIDE.md`
- `docs/LOCAL_SETUP.md`
- `public/assets/js/features/catalog/catalog.js`
- `resources/views/components/sidebar.blade.php`
- `resources/views/features/catalog/index.blade.php`
- `resources/views/features/catalog/show.blade.php`
- `resources/views/features/dashboard/index.blade.php`
- `resources/views/features/home/index.blade.php`
- `routes/web.php`

No source files were removed. CatalogController, DashboardController, User, the
authentication modules, shared styles and the original migrations are unchanged.
Homepage/catalog captions were corrected only where they still said booking
requests were unavailable. No `FEATURE_ROADMAP.md` existed, so none was overwritten.

## Database inspection, backup and migration

The configured database was inspected directly: MariaDB 10.4.32 through Laravel's
MySQL driver, with the original bookings columns/status enum and no services table.
Both existing migrations had already run. Existing row counts were one user and
one historical booking, with no bidding posts or bids.

A full logical database backup was made with the local mysqldump executable before
applying the new migration:

```text
storage/app/private/booking-qa/before-booking-20261127-162056.sql
```

The backup is 7,761 bytes; its SHA-256 is recorded in the ignored
`storage/app/private/booking-qa/backup.json`. Private storage and SQL files remain
ignored. A dry run showed only additive ALTER statements. The new migration was
then applied successfully as batch 3:

`2026_11_27_000000_add_request_details_to_bookings`.

| New column | Type | Reason |
| --- | --- | --- |
| `service_catalog_id` | nullable VARCHAR(100) | Saved string catalog identifier; no invented foreign table/key. |
| `service_address` | nullable VARCHAR(255) | Requested service location. |
| `customer_notes` | nullable TEXT | Optional service instructions. |
| `request_key` | nullable CHAR(64), unique | Customer-scoped idempotency for retries of the same form. |

All new columns are nullable to preserve historical records. `created_at` already
provides request time, so no redundant timestamp was added. Existing snapshot
columns, DECIMAL(10,2), relationships and pending/completed/cancelled statuses are
unchanged. Rollback refuses to discard populated request details. No table reset,
drop, truncate, reseed or working-database rollback was run.

After browser QA, only the newly created demo accounts and their owned demo
bookings were removed. Hash comparisons verified all original users, bookings,
bidding posts and bids unchanged, and their row counts returned to the baseline.
Auto-increment sequences naturally advanced during demo inserts and were not reset.

## Routes

All four routes use the existing `web`, `auth` and `customer` middleware. The create
route precedes the numeric record route. All 25 previous route contracts retain
their methods, paths, names, controller targets and middleware; there are now 29
registered routes.

| Method | URL | Name | Controller action |
| --- | --- | --- | --- |
| GET | `/customer/bookings` | `bookings.index` | `BookingController::index` |
| GET | `/customer/bookings/create?service=home-cleaning` | `bookings.create` | `BookingController::create` |
| POST | `/customer/bookings` | `bookings.store` | `BookingController::store` |
| GET | `/customer/bookings/{booking}` | `bookings.show` | `BookingController::show` |

The existing `/services/details?service=home-cleaning` URL and PHP bookmark
redirects remain valid. Request Booking uses a named route and the selected ID;
guest login retains that intended URL.

## Persistence, validation and privacy

`StoreBookingRequest` validates a current catalog ID, an ISO calendar date, a
trimmed nonempty address up to 255 characters, optional notes up to 2,000 characters,
and a submission UUID. Today and future dates are allowed according to
`config('app.timezone')`, which is Asia/Dhaka here. The date input and Laravel rule
share that application date; a UTC-boundary regression covers this choice.

The controller delegates persistence to `BookingService`, which resolves the
catalog entry again. It stores service/provider names and price from that trusted
listing, not submitted financial or display fields. The amount is copied as a
decimal string into the existing DECIMAL column without floating-point arithmetic.
The authenticated user's relationship supplies customer ownership; status is
always pending. Service/name/price snapshots remain readable even if the catalog
entry is later changed or removed.

Normal POST/Redirect/GET avoids refresh resubmission. A second protection hashes
the authenticated customer's ID and form UUID into the unique request key.
Eloquent firstOrCreate returns the same owned record on retries and handles a
competing insert through the unique index. Retrying does not modify the original
request, even if its submitted instructions changed. A newly opened form has a new
UUID and can intentionally create another request. This is per-form deduplication,
not a rule forbidding two legitimate requests for the same service/date.

History uses the customer's bookings relationship, newest first with an ID
tiebreaker, ten records per page. Details use the same relationship and return 404
for both nonexistent and unowned references. Providers receive 403 and guests
are redirected to login. Forms include CSRF protection, customer text is escaped,
and internal request keys are hidden from model serialization. No cancellation,
status-update or payment endpoint was added.

## Interface and integrations

The three dedicated Blade views extend a new shared customer shell that reuses
the existing asset, sidebar and header components. Booking's black/blue colors are
scoped to `.booking-page`; the existing neutral auth/catalog/dashboard themes are
preserved. Feature styles cover the two-column form/summary, stacked mobile
layout, readable controls, focus outlines, reduced motion, status indicators,
confirmation, private history and historical-field fallbacks. No design framework
was added and no provider ratings or guarantees are invented.

Booking JavaScript only supplies calendar-date feedback and a notes counter. The
existing shared interface handles loading labels and rapid repeat clicks, including
the submit button associated through its HTML `form` attribute. The form works
without JavaScript. Shared navigation links to the new My Bookings page, catalog
details link to Request Booking, and recent dashboard references link to details.
The dashboard's existing customer-scoped aggregate/recent queries are reused.

## Executed verification

| Check | Actual result |
| --- | --- |
| Baseline `php artisan test` | 48 passed, 380 assertions. |
| `php artisan test --filter=BookingTest` | 34 passed, 230 assertions. |
| Full `php artisan test` | 82 passed, 610 assertions. |
| `composer check` | Passed Composer validation, 65 PHP syntax/asset checks, full tests, Blade compilation and Pint. |
| JavaScript syntax | Public scripts and both browser regressions pass `node --check`. |
| Route comparison | Existing 25 contracts preserved; four booking routes added. |
| `php artisan migrate:status` | All three migrations ran, including the additive booking migration. |
| XAMPP booking browser QA | Passed normal POST, validation recovery, loading state, retry, confirmation, history, dashboard and a successful no-JavaScript POST. |
| XAMPP authorization/CSRF | Cross-customer details returned 404; provider GET/POST returned 403; stale/missing CSRF returned 419. |
| Responsive Chrome checks | Form at 1440/1024/768/390/320 pixels; details/history at 1440/390/320; no horizontal overflow or failed assets/JavaScript exceptions. |
| Auth browser regression | Passed four widths, independent assets, switching, history, retained input, visibility, confirmation, reduced motion, navigation fallback and error recovery. |
| Original data verification | Original row fingerprints and row counts unchanged after guarded demo cleanup. |

The isolated SQLite suite includes all nine catalog services, forged ownership/
amount/provider/status inputs, invalid dates and input types, safe input recovery,
idempotent retries, pagination, legacy rows, catalog-independent snapshots, escaping,
CSRF, private access, dashboard counts and guarded rollback. Existing Login,
Registration, Profile/upload, Catalog, Dashboard and BiddingPosts regressions pass.

The real-browser MariaDB demo recorded a Deep Home Cleaning request at BDT 1,500.00
and a no-JavaScript Car Wash request at BDT 600.00, both pending. The first customer's
dashboard changed from Total=0/Pending=0 to Total=1/Pending=1. Replaying the first
form returned its existing details URL without another record. Those demo entries
were inspected directly through Eloquent/SQL before cleanup. Screenshots were
visually inspected for desktop/mobile form, details and history; artifacts are in
ignored `storage/app/private/booking-qa/screenshots/`.

No critical acceptance failures or known feature bugs remain. Automated tests and
the local browser demonstration do not constitute a load/concurrency stress test
or provider/payment integration test. Provider confirmation, availability,
verified quotes, payments and status changes are intentionally outside F1.

## Testing in VS Code and XAMPP

1. Open the project in VS Code. Start Apache and MySQL in XAMPP. Apache is configured
   for port 8080 and serves Laravel's `public/` directory through `/minimates`.
2. In the PowerShell terminal, add PHP to the current session if necessary:

   ```powershell
   $env:PATH = 'C:\xampp\php;' + $env:PATH
   php artisan migrate:status
   php artisan route:list --path=customer/bookings
   ```

   This workspace's migration is already applied. On another installation, inspect
   pending migrations and make a database backup before running `php artisan migrate`.
   Never use `migrate:fresh` or `db:wipe` on the working database.
3. Visit `http://localhost:8080/minimates/services/details?service=home-cleaning`.
   Click Request Booking. Sign in as a customer when prompted; the selected service
   should survive login. Providers must not be able to open the booking form.
4. Select today or a future date and enter an address. Optionally add notes, then
   click Request Booking. Verify the pending confirmation, stored details and links.
5. Open My Bookings and Customer Dashboard. Confirm the service appears and Total/
   Pending increased by one. Try invalid dates/blank addresses, and verify an
   unrelated customer's details cannot be opened by changing the booking reference.
6. Open `http://localhost:8080/phpmyadmin/`, select the database configured in `.env`,
   and browse `bookings`. Match the new booking reference/customer ID, catalog ID,
   date, address, notes, server price and pending status. Review the `migrations`
   table for the additive migration. Use Browse/read-only SELECT queries; no manual
   schema edits or destructive operations are needed.
7. Run the isolated checks:

   ```powershell
   php artisan test --filter=BookingTest
   composer check
   node --check public/assets/js/features/booking/booking.js
   ```

   Composer is not on this machine's default PATH. The existing local PHAR also works
   after setting PHP's PATH:

   ```powershell
   php storage/app/private/design-qa/composer.phar check
   ```

## Repeatable browser QA

Use a dedicated temporary Chrome profile; do not expose a personal browser session.
The following Node 22+ check uses real local database inserts under three explicitly
created demo accounts. Its cleanup removes only that run's demo accounts/bookings,
verifies original records unchanged and leaves application data intact.

```powershell
php tools/booking-browser-fixtures.php create
# Launch Chrome in the background/headless with a separate temporary user-data-dir
# and --remote-debugging-port=9339, then run:
node tests/Browser/service-booking.cjs
php tools/booking-browser-fixtures.php inspect
php tools/booking-browser-fixtures.php cleanup
```

The fixture tool requires APP_ENV=local and MySQL/MariaDB, refuses to overwrite an
existing fixture run, and stores random credentials only in ignored private storage.
If a check fails, inspect the results and run cleanup before creating a fresh run.
Override `BOOKING_BASE_URL`, `CHROME_DEBUG_URL` or `BOOKING_FIXTURES` when needed.
Screenshots/result metadata remain ignored. For the auth browser regression set
`CHROME_DEBUG_URL` to the same debug endpoint and run `node tests/Browser/auth-separation.cjs`.

## Commit recommendations

Review/commit the existing staged initial baseline and prior auth milestone
separately first; do not accidentally include unrelated staged work in F1.
Suggested subsequent coherent commits:

- `feat(booking): add pending requests, private history and dashboard integration`
  — migration, backend, views/assets, integrations and their tests together.
- `docs(booking): document migration, local QA and feature handoff`
  — documentation and review-template changes.

Once the intended `development` branch and remote exist and pushing is approved,
publish the feature branch and open a PR into `development`. No Git history was
rewritten and nothing was pushed or merged during this task.

## Ready-to-review pull request description

Title: `feat(booking): add customer service booking requests`

Customers selecting Request Booking on a service listing can now save a pending
request with a preferred date, address and optional instructions. The request has
a confirmation page, private paginated history/details and live dashboard totals.
Sample providers and starting prices are saved as server-derived snapshots;
provider acceptance, availability and payments remain unavailable.

The additive migration preserves legacy rows and adds a unique customer-scoped
request key to prevent duplicate inserts when one form is retried. Existing auth,
role checks and customer ownership scopes protect the new routes.

Validation: `composer check` passes with 82 tests/610 assertions. XAMPP/MariaDB
browser checks passed normal and no-JavaScript submissions, retries, validation,
privacy, provider restrictions, CSRF and responsive layouts. Existing auth browser
regressions pass. Demo accounts/bookings were removed and original data verified.

Deployment: back up the database, inspect pending changes and apply the additive
booking migration before accepting requests. Do not reset the existing database.
