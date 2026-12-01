# Engineering boundaries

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
3. Bidding writes acquire the owned parent row inside a transaction before checking edit/reopen eligibility. A future provider endpoint must lock that same row before accepting offers.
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
