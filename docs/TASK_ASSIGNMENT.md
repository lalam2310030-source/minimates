# F5 task assignment and provider work management

F4 creates the winning `task_assignments` record. F5 lets the selected provider
review it and acknowledge receipt, and lets the owning customer inspect the
saved state. Direct service bookings remain a separate workflow.

## Lifecycle and data

`status` is authoritative: `selected` becomes `acknowledged` when the assigned
provider submits the confirmation form. `acknowledged_at` is the first receipt
timestamp. Both fields are saved in one transaction. Acknowledgement does not
start work, submit completion, capture payment or create earnings.

The additive migration
`2026_12_01_000001_extend_task_assignments_for_acknowledgement.php` adds a nullable
timestamp and `(provider_id, status, selected_at)` index. F4's unique post/bid
constraints and composite bid/task/provider foreign key remain intact. Existing
selections retain their IDs and timestamps, with a null receipt. No enum changes
or replacement assignment tables are needed. Rollback refuses to discard receipts.

Relationships reused: `User::selections()`, `User::biddingPosts()`,
`BiddingPost::selection()`, `TaskAssignment::post()`, `acceptedBid()` and
`provider()`. `Bid::selectedAssignment()` adds the reverse selected-bid relation.
List/detail and recent activity queries eager-load the relationships they use.

## Routes and authorization

| Method/path | Route name | Access |
| --- | --- | --- |
| GET `/provider/assignments` | `provider.assignments.index` | Provider; query scoped to their ID |
| GET `/provider/assignments/{assignment}` | `provider.assignments.show` | Assigned provider |
| POST `/provider/assignments/{assignment}/acknowledge` | `provider.assignments.acknowledge` | Assigned provider, CSRF, accepted confirmation |
| GET `/customer/assignments/{assignment}` | `customer.assignments.show` | Customer owning the related task |

All routes require authentication and the existing role middleware. Laravel
discovers `TaskAssignmentPolicy` using its standard naming convention.
Nonowners receive 403; unknown/non-numeric assignment IDs receive 404. Guest
browser requests redirect to login. Private responses inherit no-store headers.
Only display names and work information are rendered; contact credentials and
unnecessary personal details are omitted. Blade escapes task/proposal content.

The request validates confirmation. The service ignores browser-supplied IDs,
status and timestamps, then locks task, accepted bid, provider and assignment in
that order, matching F3/F4. It rechecks provider ownership/role, customer role,
closed post, submitted bid, matching winner identities and eligible state.
Cancelled, inconsistent or future lifecycle states are rejected. An already
acknowledged valid record returns its original timestamp without a write.
Transactions retry deadlocks up to three times; exhausted lock conflicts return
validation feedback. F5 never inserts an assignment during acknowledgement.

## Interface

Provider navigation includes My Assignments, with real summary counts, title
search, category/state filters, newest-first pagination and empty states.
Details contain the complete task, budget, accepted proposal, customer name,
selection history and receipt form. The required confirmation checkbox works
without JavaScript. JavaScript adds submit feedback and repeat-submit protection.
Shared navigation supplies the mobile menu.

The provider dashboard displays recent assignments and receipt actions while
retaining discovery and bid metrics. Customer dashboard/task/F4 selection pages
link to assignment details and show acknowledgement after reload. No notifications
or real-time updates are claimed. Unselected customer tasks show an empty state.

Feature Blade, CSS and JavaScript live under `features/task-assignment` and use
the existing frontend asset registry and dark provider/proposal theme. Focus
outlines, reduced-motion handling and responsive layouts are included.

## Installation and automated tests

Back up the configured working database before applying the additive migration:

```sh
php tools/backup-database.php
php artisan migrate
php artisan route:list --path=assignments
php artisan migrate:status
php artisan test --filter=TaskAssignment
composer check
node --check public/assets/js/features/task-assignment/task-assignment.js
node --check tests/Browser/task-assignment.cjs
```

PHPUnit forces isolated in-memory SQLite. Never change it to use the working
database. F5 tests cover winner reuse, both parties' visibility, ownership/role
denial, invalid states, trusted inputs, idempotency, rollback, historical records,
search/filter/pagination, dashboard counts, escaping and additive migration
preservation. Existing F1-F4, authentication and task posting tests remain active.

## Isolated MariaDB and browser QA

```sh
php tools/task-assignment-qa.php init
php tools/task-assignment-qa.php prepare-extra
php tools/task-assignment-qa.php race-check
php tools/task-assignment-qa.php serve
```

`init` creates a uniquely named `minimates_f5_qa_<12 hex digits>` database and
migrates only that database. It refuses to overwrite an existing QA context.
It creates Customer A, Customer B, Provider A and Provider B. `race-check`
starts two independent PHP workers contending for the same assignment and
asserts one row, acknowledged state and identical original timestamps.

Keep the isolated server on port 8095 running. Start Chrome with remote debugging
on port 9345 and a dedicated profile in ignored private storage. Then run:

```sh
node tests/Browser/task-assignment.cjs
php tools/task-assignment-qa.php verify-browser
```

`TASK_ASSIGNMENT_BASE_URL` and `CHROME_DEBUG_URL` override the browser defaults.
The browser creates a task and two proposals, selects Provider A through F4,
opens that exact assignment, submits the real receipt form with JavaScript
disabled, reloads, repeats receipt safely, checks the customer's refreshed state,
and rejects Provider B, Customer B and guest access. It also exercises F4
comparison, confirmation, duplicate rejection, withdrawal protections and dialog
Escape/focus. Screenshots and overflow assertions cover 1440, 1024, 768, 390 and
320 pixels. QA artifacts, profiles, account fixtures and backups stay ignored.
The helper never resets or drops the working database.

## Verification record and limits

Baseline: 156 tests, 1241 assertions passed. The existing F4 migration was already
applied, and F4 was confirmed merged into `origin/develop` (`b61d193`). The working
tree was clean before creating `feature/task-assignment`.

Verified on 1 December 2026:

- Isolated MariaDB migration and two-process acknowledgement contention passed.
- Browser end-to-end scenarios above passed at all five widths with zero
  JavaScript/asset errors; desktop and narrow screenshots were visually reviewed.
- Database inspection verified one winning row, Provider A's bid, BDT 950.25,
  two intact proposals, closed post and persisted acknowledgement.
- Working database backup verified at 11,400 bytes, SHA256
  `4470adcb6aee210bfffd9e790e91c73c73bd2f12d13d6efd65d3e2515991871c`.
  The existing helper names backups `before-f4-*`; this backup was taken before F5.
- The additive working-database migration ran successfully as batch 7.
- All four assignment routes resolve to explicit controller methods.
- `composer check` passed: 106 PHP syntax/asset checks, 175 tests with 1,384
  assertions, Blade compilation and Pint formatting. The 19 F5 tests contribute
  143 assertions. Both JavaScript syntax checks passed.

The browser suite executes the requested manual demonstration scenarios using
real browser forms; no separate human manual test is claimed. F1 regression is
covered by the existing feature suite; its browser suite was not rerun for F5.
QA databases and ignored screenshots are retained for inspection. F6 progress,
completion, payments, earnings, reviews and messaging are outside this feature.

F6 should extend this same authoritative assignment, define guarded transitions
from acknowledgement and add work-event history/customer confirmation. No F6
controls or transitions are exposed by F5.

## Changed file inventory

Created:

- `app/Features/TaskAssignment/AcknowledgeAssignmentRequest.php`
- `app/Features/TaskAssignment/CustomerAssignmentController.php`
- `app/Features/TaskAssignment/ProviderAssignmentController.php`
- `app/Features/TaskAssignment/TaskAssignmentService.php`
- `app/Policies/TaskAssignmentPolicy.php`
- `database/migrations/2026_12_01_000001_extend_task_assignments_for_acknowledgement.php`
- `docs/TASK_ASSIGNMENT.md`
- `public/assets/css/features/task-assignment/task-assignment.css`
- `public/assets/js/features/task-assignment/task-assignment.js`
- `resources/views/features/task-assignment/acknowledge.blade.php`
- `resources/views/features/task-assignment/customer-show.blade.php`
- `resources/views/features/task-assignment/provider-index.blade.php`
- `resources/views/features/task-assignment/provider-show.blade.php`
- `resources/views/features/task-assignment/task.blade.php`
- `resources/views/features/task-assignment/timeline.blade.php`
- `tests/Browser/task-assignment.cjs`
- `tests/Feature/TaskAssignment/AssignmentFixtures.php`
- `tests/Feature/TaskAssignment/TaskAssignmentAuthorizationTest.php`
- `tests/Feature/TaskAssignment/TaskAssignmentTest.php`
- `tools/task-assignment-qa.php`

Modified:

- `README.md`
- `app/Features/BiddingPosts/BiddingPostController.php`
- `app/Features/Dashboard/DashboardController.php`
- `app/Features/Provider/ProviderDashboardController.php`
- `app/Models/Bid.php`
- `app/Models/TaskAssignment.php`
- `config/frontend.php`
- `docs/ARCHITECTURE.md`
- `docs/DATABASE_DESIGN.md`
- `docs/FEATURE_ROADMAP.md`
- `docs/FILE_GUIDE.md`
- `public/assets/css/features/dashboard/dashboard.css`
- `resources/views/features/bid-acceptance/show.blade.php`
- `resources/views/features/bidding-posts/show.blade.php`
- `resources/views/features/dashboard/index.blade.php`
- `resources/views/features/provider-bidding/show.blade.php`
- `resources/views/features/provider/dashboard.blade.php`
- `resources/views/layouts/provider.blade.php`
- `routes/web.php`
- `tests/Feature/Provider/ProviderDashboardTest.php`
