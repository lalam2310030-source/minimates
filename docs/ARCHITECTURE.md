# Engineering boundaries

## F4 selection boundary

`BidAcceptanceService` locks the owned post, then its bid, then the provider in
one retried transaction. It rechecks ownership, open state, current service date,
absence of a selection, submitted bid and provider account type before inserting
`task_assignments` and closing the post. F3 submit/withdraw and customer changes
also lock the post first. Database unique keys prevent multiple selections and a
composite foreign key enforces bid/post/provider identity. Submitted/withdrawn bid
states remain unchanged; the selection relationship is authoritative.

`BiddingPost::selection()` and `User::selections()` expose the assignment record;
`TaskAssignment` belongs to its post, accepted bid and provider. Selection is
allowed after the bidding deadline while the post is open and the preferred date
has not passed in Asia/Dhaka. Selected posts cannot receive bids, be edited,
cancelled or reopened through customer CRUD. Selected bids cannot be withdrawn.
No booking, earnings, payment, progress or completion is created by F4.

Customer routes use `auth` and `role:customer`, owner-scoped lookups, numeric route
parameters, CSRF and an explicit confirmation. Provider details remain scoped to
the bid owner. See [F4 verification](BID_ACCEPTANCE.md).

## Request flow

`routes/web.php → role middleware → feature FormRequest → controller → action/model → Blade view`

Controllers select response data. FormRequests enforce server-side input and role
rules. Actions own multi-step writes. Models describe relationships and state
eligibility. Templates render the result and submit ordinary CSRF-protected forms.
Client-side validation improves feedback; it never replaces server checks.

## Feature boundaries

- Home copy/media live in `config/home.php`; sample services/prices live in `config/catalog.php`.
- `config/frontend.php` declares scripts and style dependencies. `components/assets.blade.php` loads them in a consistent order.
- Feature CSS is independent from shared typography, controls and navigation. Dashboard explicitly loads catalog card styles.
- Shared interface JavaScript handles menus, validation announcements, motion preferences and form progress. Gallery, dashboard filtering, authentication and cinematic effects stay in their feature scripts.
- Database migrations keep their original timestamps because Laravel records those filenames as migration identities.

## Data integrity and security

1. Authentication uses Laravel sessions and password hashing. Login/signup are rate-limited; login/logout rotate session state.
2. Customer routes require authentication and the customer role. Customer IDs are derived from the session, never accepted as ownership input.
3. Bidding writes acquire the parent post row inside a transaction before checking eligibility. Provider submission/withdrawal and customer acceptance lock that same row before changing proposals or selection.
4. Profile writes lock the customer. Email/password changes require the current hash. Shared rules enforce phone formatting and bcrypt byte limits.
5. Photo uploads use MIME/image/size/dimension checks and random filenames. New files are removed if the database write fails; superseded files are removed after commit.
6. Escaped output, whitelisted inputs, CSRF tokens and parameterized Eloquent queries remain in place. Passwords are not flashed back to forms.

## Quality gates and their limits

`composer check` checks syntax, configured media and asset existence, feature
regressions, Blade compilation and formatting. CI additionally checks JavaScript
syntax. SQLite tests cover normal flows and rejected ownership/state transitions.
They do not simulate MySQL row-lock races, external providers or production load.

The initial migration adopts existing tables and intentionally does not delete
them on rollback. The car-category rollback rejects rows that would lose their
category. Production changes still require backups and environment-specific review.

No claim of complete security certification, accessibility certification or
universal compliance is implied by these automated checks. User testing and a
production deployment review remain necessary.

## Cleanup policy

The authoritative schema is the Laravel migration history. Superseded SQL setup
copies, default example tests, the unused base controller, prior homepage styles,
the old service-wheel script, and temporary browser/reference artifacts were removed.
Laravel framework configuration, dependencies, storage scaffolding, credentials,
customer records and uploads are retained where required for the application.

## Login and registration separation

`app/Features/Login` and `app/Features/Registration` own their controllers and
FormRequests, with matching Blade, CSS, JavaScript and test folders. Requests do
not choose their validation rules by route name. Existing route names, URLs and
throttles remain in `routes/web.php`.

`app/Features/Auth` contains only genuinely shared backend work: logout, email
normalization and the existing password-hashing concern used by User. The auth
layout shares branding, the card shell, error rendering and the welcome container;
each feature owns its form and welcome copy. Shared auth CSS holds common layout
and controls, while feature CSS holds registration choices/grid and login feedback.

The shared auth navigator progressively enhances ordinary links. It fetches the
independent destination page, swaps its main content, loads its feature CSS/JS,
and preserves browser history and entered form state. Failed loading falls back
to ordinary navigation. Shared form initialization also runs after a switch,
with guards against duplicate submission/password listeners. No-JavaScript pages
still render and submit normally. Reduced-motion preferences retain immediate
heading focus; the existing normal-motion focus delay remains 740 milliseconds.

See [AUTH_SEPARATION.md](AUTH_SEPARATION.md) for the milestone inventory and
[NEW_FEATURE_GUIDE.md](NEW_FEATURE_GUIDE.md) for future feature conventions.

## F1 booking requests

`app/Features/Booking` owns its controller, request validation and snapshot/idempotency
service. Its views extend the shared `layouts.customer` shell and load only booking
assets through the existing registry. The requested dark/blue palette is scoped to
`.booking-page`; other feature styles and the shared shell behavior are preserved.

All four booking routes use the existing auth/customer group. History and details
query through the authenticated user's bookings relation. The service explicitly
maps validated fields and trusted catalog snapshots, with pending status and the
customer ID supplied by the relationship. Amounts are copied as decimal strings
into the existing DECIMAL column, without floating-point arithmetic in persistence.

The additive request-details migration leaves all new fields nullable for legacy
rows. `created_at` supplies request time. No service table, provider foreign key or
payment state is invented. Its rollback refuses to discard populated request fields.

Every form has a submission UUID. The stored SHA-256 key combines the current
customer ID with that UUID and has a database unique index. Eloquent firstOrCreate
handles insert races on that index; repeated valid submissions return the original
record rather than updating it. A new form permits a separate intentional request.
The button's loading state is convenience, not the persistence guarantee.

Preferred dates accept today or later in `config('app.timezone')` (Asia/Dhaka here).
The input minimum and Laravel rule use the same application date. Notes are limited
to 2,000 characters and addresses to 255. Views escape customer-entered text. Legacy
snapshots do not require a catalog entry to still exist.

See [SERVICE_BOOKING.md](SERVICE_BOOKING.md) for migration, verification and local QA.

## F5 assignment management

`app/Features/TaskAssignment` extends F4 rather than creating a second selection
system. Controllers query assignments through the existing `User::selections()`
and `BiddingPost::selection()` relationships. `Bid::selectedAssignment()` supplies
the reverse accepted-bid relationship. Lists paginate eager-loaded records;
provider/customer dashboards scope every assignment query to its owner.

Laravel discovers `TaskAssignmentPolicy` by its standard model/policy name.
Role middleware, policy checks and a FormRequest protect routes. The service
rechecks identity, winner integrity and eligibility inside a retryable transaction
with task -> bid -> provider -> assignment locks, matching F3/F4 lock order.
Status and receipt timestamp are written together. Repeats return the existing
receipt; they never insert assignments or update the original timestamp.
See [Task assignments](TASK_ASSIGNMENT.md) for the lifecycle and verification.

## F6 progress and completion

`app/Features/TaskProgress` keeps controllers small and writes through
`TaskProgressService`. Existing assignment policies authorize the provider or
task owner; the service rechecks persisted identities and selection eligibility
inside a transaction with task -> bid -> provider -> customer -> assignment locks.
An incrementing version rejects stale forms, including confirmations for an older
completion submission. Every successful mutation and its activity event commit
together. Retryable transactions handle deadlocks; invalid actions return validation errors.

The activity timeline uses `TaskStatusHistory`; progress events reference
`TaskProgressUpdate` instead of duplicating messages. F5 acknowledgement now writes
an event in the same transaction. Legacy selection/receipt timestamps appear in
the timeline without inventing historical actors. No ordinary edit/delete history
endpoints exist. See [F6 details](TASK_PROGRESS.md) for transitions and QA.

## F7 administrator authentication

`AdminAuth` shares the `users` provider and `web` session guard with customer and
provider login. `LoginSession` centralizes Laravel credential verification, session
rotation and redirect selection. Admin portal attempts add the server-controlled
admin role to the credentials before authentication; wrong roles receive the same
generic error as invalid credentials. Both login routes retain the six-per-minute
Laravel throttle. `AccountDestination` resolves intended local GET routes and
checks their role middleware, preventing cross-role, external and login-loop redirects.

The `admin` alias maps to `EnsureAdmin`; every admin entry route is inside an
`auth` + `admin` group. No global policy override exists. Shared logout invalidates
the session and rotates CSRF, returning admins to their portal and other roles to
standard login. `User` provides `isCustomer()`, `isProvider()` and `isAdmin()` helpers.

`minimates:admin-create` is an interactive CLI-only provisioning command with hidden
password input, validation and unique-email enforcement; it always inserts a new
admin and never promotes an existing user. F8 operations must add explicit policies
and tests inside the admin route group. See [Admin authentication](ADMIN_AUTH.md).

## F8 admin monitoring

The existing F7 `auth` + `admin` group routes to controllers under AdminDashboard,
AdminUsers, AdminBookings, AdminTasks, AdminAssignments and AdminAnalytics.
AdminFilters validates bounded GET searches, dates and allowlisted filters.
`layouts/admin.blade.php` and shared feature assets provide responsive views.
F1–F6 models remain authoritative. There is no global policy bypass or admin
business mutation. SQL aggregates, bounded feeds, eager loading and pagination
control query size. Audit foundation has no HTTP write endpoint or view logging.
See [F8 controllers, query semantics and verification](ADMIN_DASHBOARD.md).

## F8.1 management and moderation

New AdminManagement, ProviderVerification, AdminVerification, Reports and
AdminReports feature modules extend F8. Central active-account middleware revokes
suspended member sessions on protected requests; login and F6 policies reinforce
the restriction. Services lock business records and append existing AdminAuditLog
events in the same transaction. Verification uses a unique generated pending key
and private authenticated evidence downloads. Task moderation is independent of
lifecycle state. Report targets use concrete allowlisted FKs and relationship
eligibility; report decisions never punish targets automatically.
See [F8.1 architecture and operational rules](ADMIN_MANAGEMENT.md).

## F8.2 service disputes

Disputes are distinct service cases beside F8.1 Reports, reusing existing role/
account middleware, confirmation/filter/pagination components and audit helper.
`DisputePolicy` and server-derived booking/assignment parties define the privacy
boundary. Disputes services lock/version cases; admin actions, history and audit
commit atomically. Internal notes are filtered from participant messages/history.
Private evidence uses per-case authorized downloads and rollback file cleanup.
Original booking/task/assignment/F6 records are read-only to case decisions.
See [F8.2 lifecycle and query architecture](DISPUTES.md).

## F8.3 simulated financial workflows

Payments/Refunds and role-specific finance features reuse session authentication,
account enforcement, policies, shared confirmation and transactional admin audit.
Authoritative completed assignments supply customer/provider/accepted-bid identity
and price. A pure mock processor records explicit attempts; money uses integer
cents and DECIMAL persistence. Parent row locks and current locking reads serialize
refund reservations, collections, open-case holds and payout exposure. Journal
legs and audit commit with the operation. Approval and execution remain separate.
Feature Blade/CSS extends the current member/admin layouts without a gateway.
See [F8.3 architecture, ledger and route permissions](PAYMENTS.md).

## F8.3.1 methods, offers and commission

PaymentMethods handles cash statements/reconciliation/settlement; PaymentOffers
validates current quotes/redemptions; AdminCommission versions future proposal
terms and audits offer configuration; ProviderEarnings is owner-scoped. F3 discloses
and snapshots policy, F4 preserves it, and checkout uses the agreement. SettlementMath
allocates discounted refunds cumulatively without floats or overflow. Existing
payment/refund/payout services and ledger remain shared. See [F8.3.1](MINIPAY.md).
