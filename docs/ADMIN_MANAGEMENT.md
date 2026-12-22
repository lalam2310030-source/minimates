# F8.1 Admin Management & Moderation

F8.1 extends the existing cream/green F8 workspace. It reuses F7 authentication,
the users table, existing marketplace models and F8's `admin_audit_logs`; no parallel
dashboard, admin identity table, payment administration or automatic punishment.

## Branch and baseline

- Branch: `feature/admin-management`, already created cleanly from `develop` at
  `bd265f6c8bf8a2e9947309846fa396ade1eb8961` (merged F8 PR #10).
- Remote: `https://github.com/lalam2310030-source/minimates.git`.
- Tracking issue: [F8.1 #11](https://github.com/lalam2310030-source/minimates/issues/11).
- Baseline: 255 passing tests, 2,344 assertions; existing migrations applied.
- Actual schema and migrations had no suspension, verification or moderation fields,
  report table or notifications implementation. F8 already provided monitoring and
  audit infrastructure. No unrelated uncommitted changes were present.

## Account access

`users.account_status` is independent of role and defaults existing accounts to
`active`. Only administrators may suspend/reactivate customer/provider accounts;
admin targets, self-targets and role/URL mismatches are denied. Every action needs
a 10–1,000 character reason, explicit confirmation and the expected current state.
Repeats and stale decisions return validation errors rather than duplicate audit events.

`EnsureActiveAccount` runs on authenticated web routes. It re-reads persisted status
on every protected request, logs suspended members out, invalidates their session
and rotates CSRF. JSON clients receive 403; browser users return to login with a
clear message. Login also rejects suspended members. Public/guest routes are left
available. Administrator access is preserved. Reactivation allows fresh login;
cancelled, expired or completed marketplace records are never revived or reassigned.
F6 policies and locked service identities also enforce active actors. New bid
submission and provider selection check persisted active eligibility.

## Provider verification

Providers submit professional details (40–4,000 characters) and optionally a PDF,
JPEG or PNG up to 4 MB. The UI explicitly avoids national ID and financial data.
Evidence receives server-generated names on a private, non-served disk. Only the
owner or an administrator can download it through an authenticated route; it is
downloaded as an attachment with private/no-store and nosniff headers. Failed
submissions remove newly stored orphan evidence.

Pending requests may be approved/rejected by admins with confirmation and a reason.
Provider-row locking serializes submissions/reviews with account changes; request
locking protects the final decision. A generated unique pending-provider key also
enforces one pending request at the database layer in MariaDB and SQLite.
Rejection permits a new request. Approval prevents further submissions. Suspended
providers cannot submit or be reviewed. Approval does not override suspension.
Verification labels derive from saved decisions, with no duplicated profile flag.
Providers see review reasons/history; admins can inspect all prior requests.

## Task moderation

`bidding_posts.moderation_status` defaults to `visible`, separately from open,
closed/cancelled status. Hiding locks the post and records an audit event without
touching lifecycle status, deadlines, bids, assignments or F6 history.

- Discovery and its filters exclude hidden tasks and tasks owned by suspended accounts.
- New bids recheck visibility and eligibility under the same post lock used by moderation.
- Direct discovery detail for hidden tasks is unavailable to unrelated providers.
- Owners retain their own task records. Selected providers retain assignment/progress access.
- Prior bidders retain their own historical bid record; that does not permit new bids.
- Restoring changes only moderation state. An expired/closed/completed task stays so.
- Existing offer selection remains an owner workflow, never an admin moderation power.

## Reports and privacy

Supported targets are explicit account/task representations with concrete FKs,
not browser-supplied PHP classes. Exactly one target is enforced by a MariaDB CHECK
or SQLite triggers. Self-reporting, admin targets and unrelated private targets are denied.

Customers can report providers who bid on their tasks. Providers can report tasks
they can discover or have bid on, and customers associated with those tasks.
Report links appear on task, proposal and assignment interfaces. Other accounts
and other customers' private tasks are not enumerable report targets.

Five controlled reasons are supported: suspicious account, misleading information,
inappropriate content, harassment and other concern. Descriptions require 20–3,000
characters. Submission is limited to five attempts/hour and one open report per
reporter/target; a reporter-row lock serializes duplicate checks. Providers have a
separate five-attempt/hour verification submission limit. Report authors see only
their own reports and latest explanations; unrelated users cannot read them.

Admin report transitions are:

- `submitted -> under_review` or `submitted -> dismissed`.
- `under_review -> resolved` or `under_review -> dismissed`.
- Terminal reports cannot transition again. Direct `submitted -> resolved` is denied.

Each transition requires expected state, confirmation and an explanation. Latest
reviewer/time are stored; the full review history remains in audit events. Resolving
a report never suspends an account or hides a task automatically. Admins must take
those independent, separately audited actions when appropriate.

## Authorization, concurrency and audit

All admin routes retain `auth` + `admin`. Explicit `manage-platform` authorization
also protects services. Provider verification uses the existing provider role;
report routes use `role:member`, restricted to active customers/providers.
Every mutation uses POST/PATCH and Laravel CSRF. No GET action mutates state.
Views escape content; IDs, roles, states and reviewer identity are never accepted
as authorization from the browser.

Administrative changes and their audit inserts share one transaction. Audit
metadata contains only previous state, next state and the non-sensitive reason;
actor/time/target come from server identity and locked records. Failed audit writes
roll back changes. Database failures return a safe validation response and log only
the exception class, excluding SQL bindings and uploaded contents. Other unexpected
exceptions follow Laravel's normal production error handling.

Events: `customer_suspended`, `customer_reactivated`, `provider_suspended`,
`provider_reactivated`, `verification_approved`, `verification_rejected`,
`task_hidden`, `task_restored`, `report_under_review`, `report_resolved`,
`report_dismissed`. The existing audit viewer filters by admin ID, action,
date range, target type/ID and paginates. There are no audit-edit/delete endpoints.

## Database changes

One additive migration: `2026_12_03_000002_add_admin_management.php`.

- Adds `users.account_status` and account-status/role index.
- Adds `bidding_posts.moderation_status` and visibility/status/deadline index.
- Creates `provider_verification_requests`: provider FK, pending/approved/rejected
  state, unique generated pending key, professional details, private evidence path,
  submission time, reviewer FK/time/reason and timestamps/indexes.
- Creates `reports`: reporter FK, concrete nullable user/post FKs with exactly-one
  constraint, reason/description, state, reviewer FK/time, resolution note, timestamps/indexes.
- Adds an action/date index to the existing audit table.

All actor/target FKs match existing signed INT identities and restrict deletion.
Account/task status columns are excluded from public mass-assignment fields.
New review/report models are guarded; services explicitly assign trusted fields.
Relationships added: User verification requests, latest request and approved request;
verification provider/reviewer; report reporter, user/post targets and reviewer.
No historical migration was edited. Rollback refuses while reports, verification,
suspensions, hidden posts or audit records exist. Export/review first; never reset
the working database. Deployment requires a full backup, migration review,
`php artisan migrate` and `php artisan view:clear`.

## Routes and source map

- PATCH `/admin/{customers|providers}/{user}/{suspend|reactivate}`: account controls.
- GET `/admin/verification`, `/admin/verification/{verification}`; POST
  `/admin/verification/{verification}/{approve|reject}`: review workflow.
- GET/POST `/provider/verification`: owned submission/history.
- GET `/verification/{verification}/evidence`: authenticated, owner/admin-only download.
- POST `/admin/tasks/{post}/{hide|restore}`: moderation.
- GET `/reports`, `/reports/create`; POST `/reports`: eligible member reports.
- GET `/admin/reports`, `/admin/reports/{report}`; POST
  `/admin/reports/{report}/{review|resolve|dismiss}`: report review.
- Existing F8 routes remain available. Audit supports validated GET filters.

New source modules are `AdminManagement` (shared confirmation request, authorization,
transaction/audit helper, account and task controllers/services), `ProviderVerification`
(validated submission, private evidence and lifecycle service), `AdminVerification`
(review lists/details/actions), `Reports` (allowlisted eligibility, submission/private
history) and `AdminReports` (filtered queue and review service/controller).

New UI is under matching `resources/views/features/` folders, plus shared
`admin-management/action` and `history` components. Existing admin/customer/provider
layouts and F8 pages are extended. Shared cream/green controls load through the
existing feature asset loader. Native details/checkbox forms work without JS;
optional admin JS displays a saving state. Status badges and five live management
KPIs use real persisted data. Tables stay scrollable and paginated.

Tests are under `tests/Feature/AdminManagement`, `AdminVerification`,
`AdminModeration`, `AdminReports`; F8 tests now recognize the new KPIs/actions.
`tools/admin-management-qa.php` provisions/serves/verifies a random isolated MariaDB
database, checks concurrent review workers, and backs up/migrates the working DB.
`tests/Browser/admin-management.cjs` drives real Chrome and HTTP workflows.

## Verification and limitations

`composer check` passed with 281 tests / 2,615 assertions, including complete F1–F8
regressions, Composer validation, PHP/assets checks, Blade compilation and Pint.
JavaScript syntax checks passed. Admin-focused tests passed: 81 tests / 963 assertions.
The 26 new tests cover account/session access, validation and CSRF, evidence privacy,
verification/duplicate constraints, report eligibility/rate limits/transitions,
moderation integrity, audit rollback, safe database-failure responses and migration safety.

Fresh Chrome/MariaDB QA passed the booking and full F6 completion/correction flow;
verification rejection/resubmission/approval; report review/resolution/dismissal;
suspension of an existing provider session and reactivation; both customer access
actions; hidden discovery and restoration; no-JS confirmations; audit display;
and 11 affected admin pages at 1440/1024/768/390/320px without overflow or JS/asset errors.
Simultaneous approve/reject workers against MariaDB produced exactly one decision
and one audit event; the conflicting worker received a stale-state error.

The working database was fully backed up to ignored private storage before the
additive migration was applied as batch 10. All eight pre-existing data tables
retained their original values; existing accounts/tasks received active/visible
defaults. Route listing shows 88 routes with the new protected endpoints.
Tests use isolated SQLite; MariaDB QA uses a separately named database. No working
users/business records are seeded by QA. Private screenshots, fixture credentials
and backups are ignored by Git.

Reproduce with `php tools/admin-management-qa.php init`, then `prepare-browser`
and `concurrency`; run `serve` separately, start Chrome CDP on 9349, and execute
`node tests/Browser/admin-management.cjs` followed by the helper's `verify` mode.
Existing contexts intentionally prevent accidental reinitialization; archive them
before another disposable run. `verify-working` checks preserved working values.
The local `artisan db:table` formatting helper requires the unavailable `intl`
extension; schema inspection used Laravel Schema APIs instead. Application and
automated tests do not depend on that optional formatting command.

There are no email/in-app push notifications in this repository; decisions are
visible on authenticated account/request/report pages. Evidence review validates
professional information for this academic workflow; it is not national identity
verification. Payment/refund/payout processing, formal disputes, permanent deletion
and administrative acceptance/completion overrides remain outside F8.1.

## Source change manifest

New files:

- app/Features/AdminManagement/AccountManagementService.php
- app/Features/AdminManagement/AdminAccountController.php
- app/Features/AdminManagement/AdminModerationController.php
- app/Features/AdminManagement/ManagementRequest.php
- app/Features/AdminManagement/ManagementService.php
- app/Features/AdminManagement/TaskModerationService.php
- app/Features/AdminReports/AdminReportController.php
- app/Features/AdminReports/ReportReviewService.php
- app/Features/AdminVerification/AdminVerificationController.php
- app/Features/ProviderVerification/ProviderVerificationController.php
- app/Features/ProviderVerification/StoreVerificationRequest.php
- app/Features/ProviderVerification/VerificationService.php
- app/Features/Reports/ReportController.php
- app/Features/Reports/ReportTarget.php
- app/Features/Reports/StoreReportRequest.php
- app/Http/Middleware/EnsureActiveAccount.php
- app/Models/ProviderVerificationRequest.php
- app/Models/Report.php
- database/migrations/2026_12_03_000002_add_admin_management.php
- docs/ADMIN_MANAGEMENT.md
- public/assets/css/features/admin-management/admin-management.css
- resources/views/features/admin-management/action.blade.php
- resources/views/features/admin-management/history.blade.php
- resources/views/features/admin-reports/index.blade.php
- resources/views/features/admin-reports/show.blade.php
- resources/views/features/admin-verification/index.blade.php
- resources/views/features/admin-verification/show.blade.php
- resources/views/features/provider-verification/index.blade.php
- resources/views/features/provider-verification/status.blade.php
- resources/views/features/reports/create.blade.php
- resources/views/features/reports/index.blade.php
- tests/Browser/admin-management.cjs
- tests/Feature/AdminManagement/AccountManagementTest.php
- tests/Feature/AdminManagement/ManagementFixtures.php
- tests/Feature/AdminManagement/ManagementMigrationTest.php
- tests/Feature/AdminModeration/TaskModerationTest.php
- tests/Feature/AdminReports/ReportsTest.php
- tests/Feature/AdminVerification/ProviderVerificationTest.php
- tools/admin-management-qa.php

Modified existing files:

- README.md
- app/Features/AdminDashboard/AdminAuditController.php
- app/Features/AdminDashboard/AdminDashboardController.php
- app/Features/AdminTasks/AdminTaskController.php
- app/Features/AdminUsers/AdminUserController.php
- app/Features/Auth/AccountDestination.php
- app/Features/Auth/LoginSession.php
- app/Features/BidAcceptance/BidAcceptanceController.php
- app/Features/BidAcceptance/BidAcceptanceService.php
- app/Features/Provider/BidHistoryController.php
- app/Features/Provider/TaskDiscoveryController.php
- app/Features/ProviderBidding/BidService.php
- app/Features/ProviderBidding/ProviderBidController.php
- app/Http/Middleware/RoleMiddleware.php
- app/Models/AdminAuditLog.php
- app/Models/BiddingPost.php
- app/Models/User.php
- app/Policies/TaskAssignmentPolicy.php
- app/Providers/AppServiceProvider.php
- bootstrap/app.php
- config/filesystems.php
- config/frontend.php
- docs/ARCHITECTURE.md
- docs/DATABASE_DESIGN.md
- docs/FEATURE_ROADMAP.md
- docs/FILE_GUIDE.md
- docs/GITHUB_BRANCHING_PLAN.md
- public/assets/css/features/admin-dashboard/admin-dashboard.css
- public/assets/js/features/admin-dashboard/admin-dashboard.js
- resources/views/components/sidebar.blade.php
- resources/views/features/admin-dashboard/audit.blade.php
- resources/views/features/admin-dashboard/filters.blade.php
- resources/views/features/admin-tasks/index.blade.php
- resources/views/features/admin-tasks/show.blade.php
- resources/views/features/admin-users/index.blade.php
- resources/views/features/admin-users/show.blade.php
- resources/views/features/bid-acceptance/index.blade.php
- resources/views/features/provider/dashboard.blade.php
- resources/views/features/provider/profile.blade.php
- resources/views/features/provider/task.blade.php
- resources/views/features/task-assignment/customer-show.blade.php
- resources/views/features/task-assignment/provider-show.blade.php
- resources/views/layouts/admin.blade.php
- resources/views/layouts/provider.blade.php
- routes/web.php
- tests/Feature/AdminDashboard/AdminDashboardTest.php
