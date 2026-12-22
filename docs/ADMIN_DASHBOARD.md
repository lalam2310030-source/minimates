# F8 Admin Dashboard & Platform Management

F8 replaces the F7 placeholder at `/admin` with database-backed platform monitoring.
The existing session guard, login/logout, CLI provisioning, `EnsureAdmin` middleware
and customer/provider ownership policies remain authoritative.

## Functionality and boundaries

- Nine live KPI counts and a bounded recent-record feed.
- Customer/provider lists, name/email search, registration sorting, details and history.
- Professional profiles, submitted bid counts, assignments and real completions.
- Booking lists/details with status and customer/service search.
- Task lists/details with category, status, creation-date and text filters.
- Global bids, proposals, amounts, original statuses and authoritative selection links.
- Assignments with customer/provider search, selection-date filters and lifecycle states.
- Independently paginated F6 progress, corrections and history with actors/timestamps.
- Six accessible HTML meter charts from aggregate SQL, with empty states.
- Protected paginated audit viewer and an additive audit-table foundation.

Management is **read-only**. Suspension, reactivation, deletion, role changes,
bid acceptance and admin progress/completion overrides are deferred. Suspension
requires a future policy, mandatory reason, transactional auditing and enforcement
across protected operations and existing sessions. F8 generates no mutation
events; ordinary page views are not logged. Audit metadata is not rendered as an
arbitrary request/body dump. Verification, earnings and ratings are not fabricated.

## Controllers, models and components

| Created path | Responsibility |
| --- | --- |
| `app/Features/AdminDashboard/AdminDashboardController.php` | SQL KPI counts and bounded recent records. |
| `app/Features/AdminDashboard/AdminFilters.php` | Validated GET input, literal wildcard search, allowlisted sorting/date bounds. |
| `app/Features/AdminDashboard/AdminAuditController.php` | Read-only audit pagination. |
| `app/Features/AdminUsers/AdminUserController.php` | Role-scoped account lists/details and histories. |
| `app/Features/AdminBookings/AdminBookingController.php` | Booking filters/details. |
| `app/Features/AdminTasks/AdminTaskController.php` | Task filters/details and paginated offers. |
| `app/Features/AdminTasks/AdminBidController.php` | Global offer monitoring. |
| `app/Features/AdminAssignments/AdminAssignmentController.php` | Assignments, lifecycle timestamps and paginated F6 streams. |
| `app/Features/AdminAnalytics/AdminAnalyticsController.php` | Six aggregate chart datasets. |
| `app/Models/AdminAuditLog.php` | Guarded audit model; new `admin()` belongs-to User relationship. |
| `resources/views/layouts/admin.blade.php` | Navigation, identity, CSRF logout, skip link and error display. |
| `resources/views/features/admin-dashboard/{index,filters,pagination,audit}.blade.php` | Overview/shared components. |
| `resources/views/features/admin-users/{index,show}.blade.php` | Account management views. |
| `resources/views/features/admin-bookings/{index,show}.blade.php` | Booking monitoring. |
| `resources/views/features/admin-tasks/{index,show,bids,bid-table}.blade.php` | Task/offer monitoring. |
| `resources/views/features/admin-assignments/{index,show}.blade.php` | Assignment/progress/history views. |
| `resources/views/features/admin-analytics/index.blade.php` | Accessible charts. |
| `public/assets/css/features/admin-dashboard/admin-dashboard.css` | Shared admin styles using MiniMates tokens. |
| `public/assets/js/features/admin-dashboard/admin-dashboard.js` | Optional mobile navigation with ARIA/Escape handling. |
| `tests/Feature/AdminDashboard/AdminDashboardTest.php` | Authorization, counts, privacy, filters, integrity, performance and rollback tests. |
| `tests/Browser/admin-dashboard.cjs` | Real browser/HTTP workflow verification. |
| `tools/admin-dashboard-qa.php` | Isolated MariaDB QA and working DB backup/migration verification. |

Modified existing files: `routes/web.php`, `config/frontend.php`, the F7 feature
tests/browser placeholder expectation, README and architecture/database/file-guide/
roadmap/branching documentation. The existing asset loader loads admin assets
without new dependencies. Existing User, Booking, BiddingPost, Bid, ProviderProfile,
TaskAssignment, TaskProgressUpdate and TaskStatusHistory relationships are reused.

## Routes and authorization

All routes below use existing `auth` + `admin` middleware and GET/HEAD only.
Login GET/POST routes, throttling and CSRF-protected logout remain intact.

| URL | Name |
| --- | --- |
| `/admin` | `admin.home` (F7 compatibility) |
| `/admin/dashboard` | `admin.dashboard` (same dashboard) |
| `/admin/customers` | `admin.customers.index` |
| `/admin/customers/{user}` | `admin.customers.show` |
| `/admin/providers` | `admin.providers.index` |
| `/admin/providers/{user}` | `admin.providers.show` |
| `/admin/bookings` | `admin.bookings.index` |
| `/admin/bookings/{booking}` | `admin.bookings.show` |
| `/admin/tasks` | `admin.tasks.index` |
| `/admin/tasks/{post}` | `admin.tasks.show` |
| `/admin/bids` | `admin.bids.index` |
| `/admin/assignments` | `admin.assignments.index` |
| `/admin/assignments/{assignment}` | `admin.assignments.show` |
| `/admin/analytics` | `admin.analytics.index` |
| `/admin/audit` | `admin.audit.index` |

Account detail URLs enforce customer/provider type and reject admin accounts, role
mismatches and missing records with 404. Numeric constraints apply. Successful
admin responses are `no-store, private`; no global policy bypass exists. Blade
escapes user content. Password hashes, session/remember tokens, booking request
keys and arbitrary audit metadata are not rendered.

Search is capped at 100 characters and rejects arrays. Bound SQL treats `%`, `_`
and the escape character literally. Status/category/sort inputs are allowlisted.
Date bounds accept `Y-m-d`, work independently and include the entire final day.
Lists use 20 records/page, account histories/offers 15, and F6 streams 20 each.
Pagination retains filters; navigation/GET filters work without JavaScript.

## Statistics and query semantics

| KPI | Authoritative data |
| --- | --- |
| Total customers/providers | `users.account_type = customer/provider`. |
| Total/pending bookings | `bookings` count / `status = pending`. |
| Total task posts/open tasks | `bidding_posts` count / `status = open`. |
| Submitted bids | `bids.status = submitted`, including selected offers. |
| Selected / assigned tasks | All `task_assignments`, including completed work. |
| Completed tasks | `task_assignments.status = completed`. |

Open tasks mean stored status, including expired bidding windows not yet closed;
the count does not claim bid eligibility. Selection comes from F4 assignments and
`accepted_bid_id`, not an invented bid state. Bookings and posts remain separate.
Catalog provider names do not establish acceptance. Customer-confirmed completion
does not establish payment. Agreed amounts are not revenue.

Recent activity selects at most five records from each of six sources:
registrations, bookings, posts, bids, selections and completions (customer/provider
registrations share one source). The latest 15 are displayed. Completions use
`completed_at`, selections `selected_at`, others `created_at`. This recent-record
feed does not reconstruct every historical event.

Charts use SQL `COUNT(*) GROUP BY` for role/status distributions. Registrations
and currently submitted bids group by creation month over this month and the
previous eleven, zero-filled and bounded by next month. Administrator registrations
and withdrawn bids are excluded from their respective trends. MariaDB uses
`DATE_FORMAT`; isolated SQLite tests use `strftime`. Other charts are all-time.
No full dataset is hydrated for analytics. Lists eager load relationships and
use SQL relation counts; performance tests verify bounded query counts.

## Migrations, deployment and rollback

- `2026_12_03_000000_create_admin_audit_logs_table.php`: signed INT actor FK matching
  existing users, action, target identity, JSON metadata and creation timestamp.
  Actor deletion is restricted; creation/target indexes support review. Rollback
  refuses to discard populated audit history.
- `2026_12_03_000001_add_admin_monitoring_indexes.php`: account-type/registration
  and status/date indexes on users, bookings, posts, bids and assignments.
  Rollback removes only those indexes.

Both migrations passed new isolated MariaDB setup before working application.
A full mysqldump backup was saved under ignored private storage:
`storage/app/private/admin-dashboard-qa/before-f8-*.sql`. Both ran as batch 9.
Digests of all eight existing data tables matched before/after. No working records
were seeded/reset. Backups and QA credentials remain outside Git.

For another installation: run `php tools/backup-database.php`, review migrations,
then `php artisan migrate` and `php artisan view:clear`. Provision administrators
through the F7 trusted CLI. Review/export populated audit logs before rollback.

## Verification: 3 December 2026

Baseline: 242 tests / 2,078 assertions, clean tree, existing migrations applied.
Remote `develop` included F7 through merge `e87680d` before branch creation.
No pre-existing failures. Tests use isolated in-memory SQLite.

Final `composer check` passed: 255 tests / 2,344 assertions, Composer validation,
project PHP/assets checks, Blade compilation and Pint. Admin-filtered tests passed
55 tests / 692 assertions. All feature JavaScript and the new browser harness
passed Node syntax checks. Route listing and working migration status passed.
Additional tests cover standalone end-date filtering and populated-audit rollback.

Real Chrome/MariaDB QA passed:

- Admin login and backend guest/customer/provider denial.
- Customer booking via existing form, visible as pending in admin monitoring.
- F4-selected provider acknowledgment, start, progress, completion, customer
  correction, resubmission and confirmation via real HTTP requests.
- Correct provider, selected amount, correction, progress and completion in admin views.
- All 14 admin pages at 1440/1024/768/390/320px without document overflow.
- Search/pagination/profile, pending-booking filter, selected offer and analytics/audit.
- Keyboard menu, Escape focus return, no-JS navigation/filters and no JS/asset errors.
- Final DB check: one booking, completed assignment, no fake audit events and unchanged working data.

Screenshots and credentials/context remain in ignored private storage. Reproduce
using `php tools/admin-dashboard-qa.php init`, run `serve` separately, start headless
Chrome with CDP on 9348, then `node tests/Browser/admin-dashboard.cjs` and
`php tools/admin-dashboard-qa.php verify`. Archive an existing context before a
new disposable run. Throttle reset affects only the randomly named QA database.

Future work: suspension/session enforcement and atomic auditing, identity
verification, moderation, disputes, payments and revenue tracking need separate
business rules and operation-specific authorization. No automatic branch merge.
