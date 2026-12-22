# F6 task progress and completion

F6 extends the F4/F5 bidding assignment. Direct-service bookings remain independent.
The feature branch is `feature/task-progress`, based on `develop` after merged F5
PR #5 (`da4c505`). Review targets `develop`; merging remains a separate review action.

## Lifecycle and rules

| State | Action | Authorized actor | Result |
| --- | --- | --- | --- |
| selected | Acknowledge (F5) | Assigned provider | acknowledged |
| acknowledged | Start Work | Assigned provider | in_progress |
| in_progress | Add progress | Assigned provider | in_progress |
| in_progress | Submit completion | Assigned provider | completion_submitted |
| completion_submitted | Request correction | Task owner | in_progress |
| completion_submitted | Confirm completion | Task owner | completed |

The original assignment, winning bid, provider and agreed price never change.
Notes/reasons require 10–5,000 characters and must contain non-whitespace content.
Progress author and activity actor come from authenticated, persisted identities.
`started_at` records the first start; correction retains it. Submission time clears
on correction, but its note and timestamp remain in history. Only customer
confirmation sets `completed_at`. Completed/cancelled/disputed/ineligible states
reject regular mutations. Views escape notes and keep completed activity readable.

Each mutation requires the rendered `version`. Under row locks the service checks
the current state/version, eligibility, role and ownership, then commits the
assignment, optional progress record and history together. Successful writes
increment `progress_version`. Replayed/stale writes return validation errors and
create no duplicate events. Refresh to act on the current state. This also prevents
an old review form from confirming a newer submission after correction.

`TaskAssignment::progressUpdates()` and `statusHistory()` expose ordered records.
Activity events refer to progress updates; the UI uses one activity timeline.
New F5 acknowledgements write history. Legacy acknowledgements display the real
receipt timestamp without fabricating an actor/event. History has no ordinary
update/delete routes and restrictive foreign keys preserve its references.

## Routes and interface

All routes use the web middleware stack (CSRF), authentication and role middleware.
Names below have prefix `provider.task-progress.` or `customer.task-progress.`.

| Role | Method | URL suffix after `/{role}/assignments/{assignment}` | Name suffix |
| --- | --- | --- | --- |
| Provider | GET | /progress | show |
| Provider | POST | /start | start |
| Provider | POST | /progress | update |
| Provider | POST | /completion | completion |
| Customer | GET | /progress | show |
| Customer | POST | /confirm-completion | confirm |
| Customer | POST | /request-revision | revision |

Assignment pages, lists and both dashboards link to progress. Provider dashboard
counts distinguish awaiting acknowledgement, in progress, awaiting confirmation
and completed. Customer assignment cards display the current state separately
from direct-booking statistics. Provider list filters include every normal state.

The feature uses the existing Blade layouts and frontend asset registry. Forms
work with JavaScript disabled. JavaScript adds a labelled modal confirmation with
Cancel/Escape/focus restoration and shares existing submission loading states.
Scoped navy styles provide readable notes, focus rings, touch targets and reduced
motion support. UI timestamps use the application's Asia/Dhaka timezone.

## Installation and checks

Back up the working database, then apply additive migrations:

```sh
php tools/backup-database.php
php artisan migrate
php artisan route:list
php artisan migrate:status
php artisan test --filter=TaskProgress
composer check
node --check public/assets/js/features/task-progress/task-progress.js
node --check tests/Browser/task-progress.cjs
```

PHPUnit uses forced in-memory SQLite in `phpunit.xml`; do not change it to the
working database. The new migration preserves existing selection/receipt data and
refuses rollback that would discard progress/history. Backup files stay ignored.

### MariaDB concurrency and browser demonstration

```sh
php tools/task-progress-qa.php init
php tools/task-progress-qa.php race-check
php tools/task-progress-qa.php serve
```

The helper creates a random `minimates_f6_qa_<12 hex>` database and verifies its
name differs from the working database before switching. It never resets the
working database. Context and screenshots stay in ignored
`storage/app/private/task-progress-qa`. Archive the context before initializing a
new run; retain the isolated database for review. Credentials are local test fixtures.

Start a dedicated headless Chrome with remote debugging port 9346 and an isolated
profile (on Windows use `Start-Process -WindowStyle Hidden`). With the QA server
running on 8096 and Node 22+, run:

```sh
node tests/Browser/task-progress.cjs
php tools/task-progress-qa.php verify-browser
```

The browser logs in as Customer A, Provider A, Provider B and another customer.
It creates a task, submits/accepts a bid, acknowledges it, starts work, saves a
note, submits completion, requests correction, saves another note, resubmits and
confirms. It checks persistence after reload, stale confirmation rejection, both
dashboards, read-only completion, unrelated-user/guest denial, JS/asset errors and
overflow at 1440/1024/768/390/320px. Start/progress/initial completion also run with
JavaScript disabled. Screenshots are saved at representative desktop/mobile widths.

Independent PHP workers test duplicate starts/submissions/confirmations,
confirmation versus correction, and submission versus a progress write. Exactly
one operation using the same version may commit. An injected MariaDB trigger
failure verifies transactional rollback. These are real database transactions,
separate from the SQLite feature tests.

## Recorded verification — 2 December 2026

- F5 merge confirmed by Git ancestry and GitHub PR #5 API: merged into `develop`.
- Before F6: route list/migration status successful; 175 tests, 1,384 assertions passed.
- After F6: `composer check` passed (201 tests, 1,656 assertions; strict Composer validation, PHP/project checks, Blade cache and Pint).
- Focused F6 run: 26 tests, 272 assertions passed.
- Five independent-process MariaDB race scenarios and injected history-failure rollback passed.
- Chrome browser lifecycle passed, including correction/resubmission, stale confirmation denial, no-JS forms, confirmation cancel/focus, both dashboards, privacy checks and all five specified widths. No JS/asset errors or horizontal overflow.
- MariaDB verification confirmed two persisted notes, two completion submissions, one correction, final confirmation and one unchanged winning assignment/price.
- JavaScript syntax and Git whitespace checks passed. Desktop and mobile screenshots were visually inspected; artifacts remain in ignored private storage.
- Working database was backed up with the existing helper and additive migration applied successfully as batch 8. No destructive test ran against it.

These are executed automated feature, database and browser demonstrations; they
do not represent a separate human acceptance test.

## Limits

No attachments, messaging, real-time refresh, payments, earnings, ratings, bookings,
disputes or admin arbitration are added. Users refresh to see concurrent activity;
stale forms show validation feedback. History is application-controlled, not a
cryptographically tamper-proof audit log. Deployment must apply the additive
migration before serving F6 code. GitHub review/merge remains pending after push.
