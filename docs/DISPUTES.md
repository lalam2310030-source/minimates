# F8.2 Complaints, Disputes & Resolution Management

F8.2 adds service case handling to the existing MiniMates workspace. It preserves
F1–F8.1 and uses the existing authentication, active-account enforcement, shared
forms/filtering/pagination and transactional F8.1 audit infrastructure.

## Base and Reports integration

Branch `feature/dispute-management` starts at merged F8.1 `develop` commit
`a6364e1fead53e72e8d01943a97ec26b7b1dc55a` (PR #12). The working tree was clean.
The verified remote is `https://github.com/lalam2310030-source/minimates.git`.
Tracking: [F8.2 Issue #13](https://github.com/lalam2310030-source/minimates/issues/13).

The database/code audit found the existing F8.1 `reports` and audit tables and no
dispute equivalents. This implements the specification's integration option B:
service cases remain distinct from account/task reports and appear alongside
Reports in the same navigation. Reports, their eligibility and review flow are
reused unchanged; no duplicate report is created when a dispute is submitted.
Both report interfaces explain the distinction and link to Disputes.

## Eligibility and parties

- A booking owner may open a platform service complaint. Catalog provider names
  never identify an authenticated respondent; booking cases have a null respondent.
- An assignment's actual task customer or selected provider may open a case.
  The other party is derived from the accepted assignment, never browser-supplied IDs.
- Supported assignment states: selected, acknowledged, in_progress,
  completion_submitted and completed. The original lifecycle remains unchanged.
- New cases must be opened within 180 days of booking creation, assignment selection
  or its recorded completion (completion is authoritative when present).
- One open case per booking/assignment is enforced under locks and by generated
  unique database keys, including opposing-party submissions. Both parties can
  access that case. A later separate complaint may be opened after closure within
  the eligibility window; prior cases are never reopened or overwritten.
- Case submission: five attempts/hour per authenticated account. Responses:
  twenty/hour; evidence uploads: ten/hour. All use server-side validation.
- F8.1 suspension blocks protected access, including sessions established earlier.
  There is no dispute exception that bypasses suspension or customer/provider roles.

## Lifecycle and concurrency

| Action | Allowed source | Result |
| --- | --- | --- |
| Review | submitted, awaiting_response, escalated, decision_pending | under_review |
| Request response | under_review | awaiting_response |
| Requested participant responds | awaiting_response | under_review |
| Decision pending | under_review | decision_pending |
| Resolve | decision_pending | resolved |
| Dismiss | decision_pending | dismissed |
| Escalate | under_review | escalated |

Other participant responses remain in the current state. Returning a pending
decision to review is explicit and audited, allowing additional investigation.
Terminal cases cannot accept responses, evidence, notes or state changes.
They remain readable to authorized parties. Reopening is not implemented.

Member responses/evidence are permitted in submitted, under_review,
awaiting_response and escalated states. Decision_pending freezes contributions;
an administrator must return the case to review to receive more information.
Every message, upload, note or transition increments `version`. All contributions
and admin actions require the current version, checked again under the case lock.
This blocks stale final decisions after new activity and duplicate/racing actions.
The assigned administrator is the latest admin handling a state transition;
another authorized admin can explicitly take over through a valid action.

Final decisions require a reason, confirmation and an allowlisted outcome:
explanation, correction recommended, agreement recorded, insufficient evidence,
policy violation or referral for manual financial review. Priorities are normal,
high and urgent, set only by admins during a transition. These are documented
outcomes, never executed refunds, transfers, compensation or work changes.

## Privacy, evidence and history

`DisputePolicy` authorizes listing, creation, case access, responses, evidence and
investigation/final decisions. Participant queries are scoped to complainant or
respondent. Admin case access uses the existing auth/admin route group and explicit
policy/service authorization. Author, respondent, admin, visibility and initial
status/priority are derived on the server. All writes are POST with CSRF.

Responses are form-based shared statements, not unrestricted real-time chat.
Admin investigation notes are stored as internal messages. Participant queries
exclude internal messages and internal-note history events entirely. The public
audit reason for a note is generic; internal contents are not copied into it.

Evidence accepts PDF/JPEG/PNG up to 4 MB, with MIME validation and a maximum of
ten files/case. Files use random names on a private, non-served disk. Original
names are sanitized display metadata, not trusted paths. Authenticated nested
downloads verify both case access and evidence/case association. They use a
server-generated attachment name, no-store/private, nosniff and sandbox headers.
No endpoint accepts a file path or allows replacements/deletions.

Physical uploads occur once outside retryable SQL callbacks. Failed transactions
remove newly uploaded files; metadata/version/history roll back together. Existing
evidence is retained after resolution. The UI discourages collection of identity,
financial and authentication documents. Files/backups/fixture credentials are
never committed. Participants are told evidence is shared with their counterparty
and administrators; there is no private-to-admin participant evidence mode.

Initial submission, participant responses, uploads and all admin actions produce
status-history events with actual actor and timestamp. Sensitive admin actions
also append the existing `admin_audit_logs` in the same transaction. An audit or
history failure rolls back the decision. SQL errors produce safe validation errors
through the existing management transaction helper without exposing SQL bindings.
Audit filtering now accepts the explicit `dispute` target type.

## Database and rollback

Migration `2026_12_03_000003_create_dispute_management.php` only adds:

- `disputes`: unique reference, actual parties, exactly one booking/assignment FK,
  category/subject/description, state/priority/version, assigned admin/requested
  participant, submission/final timestamps and documented resolution.
- `dispute_messages`: case, author, message, shared/internal visibility and timestamps.
- `dispute_evidence`: case, uploader, sanitized name, private path, MIME, size and time.
- `dispute_status_history`: case, actor, action, prior/next state, note and time.

Foreign keys match existing signed user/booking IDs and unsigned assignment IDs,
and restrict deletion. Participant, queue and per-case stream indexes support
bounded queries. Generated open-context keys enforce one active case per service.
MariaDB uses an exactly-one-context CHECK; SQLite uses equivalent insert/update
triggers. All models are guarded; private paths are hidden from serialization.
Dispute relations connect parties, admin, requested participant, booking,
assignment, messages, evidence and history. Booking/TaskAssignment expose disputes.

The migration passed isolated MariaDB setup before working application. A complete
private mysqldump backup was saved under `storage/app/private/disputes-qa/`.
It was applied as batch 11; all eleven pre-existing tables retained their original
values, including Reports, verification and audit records. No working test users,
cases or messages were seeded. Rollback refuses when any dispute data exists;
export/review cases and evidence before rollback. Historical migrations are unchanged.

For another installation, back up the database, review the migration, run
`php artisan migrate` and `php artisan view:clear`, and preserve private evidence
storage. Never reset the working database.

## Routes and implementation map

| Method / URL | Name / role |
| --- | --- |
| GET /disputes | disputes.index · active member |
| GET /disputes/create | disputes.create · eligible member context |
| POST /disputes | disputes.store · eligible member |
| GET /disputes/{dispute} | disputes.show · case participant |
| POST /disputes/{dispute}/responses | disputes.responses.store · permitted participant |
| POST /disputes/{dispute}/evidence | disputes.evidence.store · permitted participant |
| GET /disputes/{dispute}/evidence/{evidence} | disputes.evidence.show · participant or admin |
| GET /admin/disputes | admin.disputes.index · admin |
| GET /admin/disputes/{dispute} | admin.disputes.show · admin |
| POST /admin/disputes/{dispute}/{action} | admin.disputes.{action} · admin |

Admin actions are review, request-response, decision-pending, resolve, dismiss,
escalate and note. Numeric binding and authorization apply to nested records.
The complete application route listing contains 104 routes after integration.

`app/Features/Disputes/` contains context eligibility, creation/contribution
FormRequests, service transactions, participant controllers, private evidence and
shared case presentation queries. `app/Features/AdminDisputes/` contains the
filtered queue/controller, validated decisions and investigation/resolution service.
Four new models and `app/Policies/DisputePolicy.php` encapsulate the case boundary.

Matching Blade folders reuse existing layouts, forms, pagination, messages and
cream/green styling. A scoped disputes stylesheet loads through the existing
member feature loader and admin layout style stack. No new JS dependency is needed;
all actions have native confirmation forms and work with JS disabled.
Booking/assignment detail pages link eligible users to case creation. Customer,
provider and admin dashboards show bounded recent cases; admin KPIs use SQL counts.
Queue filters validate text, status, priority, date bounds and ordering, with
pagination and eager loading. Messages/history have independent pages; evidence
retrieval is bounded by the ten-file cap. Original F6 investigation is directly linked.

## Verification

Baseline: `route:list`, migration status and full tests passed with 281 tests /
2,615 assertions. Initial implementation passed full `composer check` with 312
tests / 2,998 assertions, followed by additional upload-rollback and decision-input
coverage. Final `composer check` passed: **313 tests / 3,008 assertions**,
Composer validation, project PHP/assets checks, Blade compilation and Pint.
Dispute-focused tests passed: **32 tests / 366 assertions**. All feature JavaScript
and the browser harness passed Node syntax checks. Final route/migration checks passed.

Coverage includes both parties in all five assignment states, platform booking
complaints, forged IDs/states, old/unrelated records, duplicate/rate limits,
guest/role/CSRF protection, private notes, escaped responses, MIME/size/file-count
limits, cross-case/path attacks, stale/terminal contributions and decisions,
audit/history rollback, pagination, dashboards, and original-work preservation.

Real Chrome/MariaDB QA passed:

- Provider acknowledgment, work start/progress, customer assignment complaint with PDF.
- Participant responses, requested-party return to review, and second evidence upload.
- Other customer/provider/guest denial and internal-note confidentiality.
- Admin investigation of original F6 history, escalation, decision pending and
  final correction recommendation using a confirmation form with JS disabled.
- Both parties read the outcome; the original assignment stays in_progress.
- A booking-owner platform complaint, requested explanation and dismissal with
  null respondent; original booking remains pending.
- Queue filters, member/admin dashboard outcomes and unchanged F8.1 Reports.
- Desktop/tablet/mobile widths 1440/1024/768/390/320, with no page overflow or asset/JS errors.
- Simultaneous MariaDB resolve/dismiss workers: one final decision/audit and one stale rejection.

Reproduce with `php tools/disputes-qa.php init`, `race`, then `serve` separately;
start Chrome CDP on 9350, run `node tests/Browser/disputes.cjs` and the helper's
`verify` mode. Existing QA contexts block accidental reinitialization; archive
them before another disposable run. `schema` inspects relevant working tables;
`verify-working` checks preserved data. Screenshots live in ignored private
`storage/app/private/disputes-qa/f82-*.png` and use fictional QA accounts.

No notification subsystem exists, so case updates are visible through authenticated
pages and dashboard activity. Real refunds/payments/payouts, automatic sanctions,
reassignment, task-state overrides, case reopening and real-time chat remain outside
F8.2. Any warranted suspension/moderation uses separate explicit F8.1 operations.

## Source change manifest

Created files:

- app/Features/AdminDisputes/AdminDisputeController.php
- app/Features/AdminDisputes/AdminDisputeService.php
- app/Features/AdminDisputes/ResolveDisputeRequest.php
- app/Features/Disputes/DisputeContext.php
- app/Features/Disputes/DisputeContributionRequest.php
- app/Features/Disputes/DisputeController.php
- app/Features/Disputes/DisputeEvidenceController.php
- app/Features/Disputes/DisputeResponseController.php
- app/Features/Disputes/DisputeService.php
- app/Features/Disputes/DisputeView.php
- app/Features/Disputes/StoreDisputeRequest.php
- app/Models/Dispute.php
- app/Models/DisputeEvidence.php
- app/Models/DisputeMessage.php
- app/Models/DisputeStatusHistory.php
- app/Policies/DisputePolicy.php
- database/migrations/2026_12_03_000003_create_dispute_management.php
- docs/DISPUTES.md
- public/assets/css/features/disputes/disputes.css
- resources/views/features/admin-disputes/action.blade.php
- resources/views/features/admin-disputes/index.blade.php
- resources/views/features/admin-disputes/show.blade.php
- resources/views/features/disputes/case.blade.php
- resources/views/features/disputes/create.blade.php
- resources/views/features/disputes/index.blade.php
- resources/views/features/disputes/recent.blade.php
- resources/views/features/disputes/show.blade.php
- tests/Browser/disputes.cjs
- tests/Feature/AdminDisputes/AdminDisputeTest.php
- tests/Feature/Disputes/DisputeCreationTest.php
- tests/Feature/Disputes/DisputeEvidenceTest.php
- tests/Feature/Disputes/DisputeFixtures.php
- tests/Feature/Disputes/DisputeMigrationTest.php
- tests/Feature/Disputes/DisputePrivacyTest.php
- tools/disputes-qa.php

Modified existing files:

- README.md
- app/Features/AdminDashboard/AdminAuditController.php
- app/Features/AdminDashboard/AdminDashboardController.php
- app/Features/Dashboard/DashboardController.php
- app/Features/Provider/ProviderDashboardController.php
- app/Models/Booking.php
- app/Models/TaskAssignment.php
- config/filesystems.php
- config/frontend.php
- docs/ARCHITECTURE.md
- docs/DATABASE_DESIGN.md
- docs/FEATURE_ROADMAP.md
- docs/FILE_GUIDE.md
- docs/GITHUB_BRANCHING_PLAN.md
- resources/views/components/sidebar.blade.php
- resources/views/features/admin-dashboard/audit.blade.php
- resources/views/features/admin-dashboard/filters.blade.php
- resources/views/features/admin-dashboard/index.blade.php
- resources/views/features/admin-reports/index.blade.php
- resources/views/features/booking/show.blade.php
- resources/views/features/dashboard/index.blade.php
- resources/views/features/provider/dashboard.blade.php
- resources/views/features/reports/index.blade.php
- resources/views/features/task-assignment/customer-show.blade.php
- resources/views/features/task-assignment/provider-show.blade.php
- resources/views/layouts/admin.blade.php
- resources/views/layouts/provider.blade.php
- routes/web.php
- tests/Feature/AdminDashboard/AdminDashboardTest.php
