# F7 administrator authentication and authorization

F7 adds restricted administrator provisioning, a dedicated login and a protected
entry page. Full platform management is reserved for F8. The feature branch is
`feature/admin-auth`, based on `develop` at `327359f`, after merged F6 PR #8.
Review targets `develop`; merge is a separate action.

## Identity and database

All three roles share the existing `users` table, Eloquent provider and Laravel
`web` session guard. Existing customer/provider values remain unchanged. The actual
MariaDB 10.4.32 schema already supports `admin` through the applied
`2026_11_30_000000_allow_admin_account_type` migration. F7 adds no migration and
does not modify existing records or hashes. The earlier enum migration deliberately
has a non-narrowing rollback to preserve administrators. Never reset the working
database to install this feature. Existing migrations remain unchanged.

`User::isCustomer()`, `isProvider()` and `isAdmin()` expose concise role checks.
No default admin or automatically run admin seeder is introduced. Public
registration continues to accept only customer/provider. Profile persistence
uses validated attribute allowlists; submitted role flags cannot grant privileges.

## Provisioning an administrator

From a trusted interactive terminal in the application directory, run:

```sh
php artisan minimates:admin-create
```

The command asks for administrator name, email, phone, password and confirmation.
Phone is required because the existing users schema requires it. Email is trimmed,
lowercased and validated against the unique database index. A duplicate email
fails without modifying the existing customer, provider or admin. Concurrent inserts
are also protected by the unique index.

Passwords require at least 12 characters, upper/lowercase letters, a number and a
symbol, with at most 72 bytes and no null bytes. On Windows, a PowerShell secure
prompt shows stars and returns the exact password through a private pipe. This
avoids Symfony's Windows hidden-input executable, which added an extra character
in a real terminal test. Password spaces are preserved and echo fallback is prohibited.
Other platforms retain Symfony's hidden prompt. The command fails if secure input is unavailable,
and rejects `--no-interaction`. There are no password command-line options, default
credentials or password-bearing success messages. Laravel `Hash::make` and the
existing hashed model cast store one password hash.

Use a terminal supporting hidden input; provision production accounts only through
operators with trusted OS and deployment access. Protect CLI/database credentials.
No real administrator was created in the working database during implementation;
the demonstration administrator exists only in the isolated QA database.

If an old password prompt is still running, cancel it with Ctrl+C and rerun the
command after updating the code. Windows password entry now displays stars.

## Authentication and routes

For the audited local XAMPP setup, open
[http://localhost:8080/minimates/admin/login](http://localhost:8080/minimates/admin/login).
Apache listens on port 8080 and the application is mounted at `/minimates`.
Omitting `:8080` reaches a different local server and may return 404. Other
deployments should use their own application base URL followed by `/admin/login`.

| Method | URL | Name | Protection |
| --- | --- | --- | --- |
| GET | /admin/login | admin.login | guest |
| POST | /admin/login | admin.login.submit | guest, CSRF, throttle:6,1 |
| GET | /admin | admin.home | auth, admin |
| GET | /admin/dashboard | admin.dashboard | auth, admin; compatibility entry alias |
| POST | /logout | logout | auth, CSRF; shared logout |

`AdminLoginRequest` reuses normal credential validation and email normalization.
`AdminLoginController` uses shared `LoginSession`, adding a server-controlled admin
constraint before `Auth::attempt`. Customers/providers cannot authenticate into
the portal using valid credentials. Wrong role, unknown email and incorrect
password produce the same generic error. Passwords are never flashed into old input.
Both login routes use Laravel's existing six-per-minute throttle, including a
shared guest IP bucket; persistent cache storage is required across requests.

Successful login regenerates the session ID and CSRF token. Standard login supports
all roles: customer -> Customer Dashboard, provider -> Provider Dashboard,
admin -> Admin Home. Intended redirects must resolve to local existing GET routes
with matching role middleware and authentication. External, cross-role, public,
unknown and guest-only destinations fall back to the correct workspace. This also
works when the application runs beneath an XAMPP URL subdirectory.

Admin guests are directed to `/admin/login`; authenticated users opening either
login page return to their own workspace. The `admin` middleware checks the real
authenticated User role and applies private/no-store response headers. It grants
no access to customer/provider workspaces or ownership policies. The existing
`admin.dashboard` URL remains protected and renders the same introductory home.

Shared POST logout removes authentication, invalidates session data and rotates
CSRF. Admins return to `/admin/login`; customer/provider behavior remains `/login`.
The default guard is shared: signing out ends the current session for this browser.

## Frontend and session configuration

The dedicated login reuses the shared auth layout, password-toggle behavior and
submission feedback. Scoped navy CSS supplies readable labels/errors, focus states,
touch targets and reduced-motion support without changing public login/register
styling. Forms function without JavaScript. No localStorage credentials are used.
Admin Home displays the escaped administrator name, protected logout and a clear
F8 introductory state, without fake metrics or unfinished management actions.

Session cookies remain HttpOnly and SameSite=Lax by default. Secure cookies default
on in production; deploy over HTTPS and set `SESSION_SECURE_COOKIE=true`. Local
HTTP development can keep secure cookies disabled. Use a persistent cache/session
backend in deployment, keep debug disabled in production, and retain CSRF middleware.

## Future permission boundaries

F7 permits entry into the administrator workspace only. It adds no user editing,
provider verification, booking management, category management or complaints actions.
F8 must authorize each operation with explicit policies/abilities, validate requests,
retain appropriate history and test both allowed and denied access. Place new
routes in the authenticated admin group; never add a global `Gate::before` bypass.
Existing customer/provider ownership remains authoritative.

## Automated verification

```sh
php artisan route:list
php artisan migrate:status
php artisan test --filter=Admin
php artisan test tests/Feature/AdminAuth
composer check
node --check public/assets/js/features/admin-auth/admin-auth.js
node --check tests/Browser/admin-auth.cjs
```

PHPUnit uses forced in-memory SQLite. Tests cover provisioning, hash verification,
duplicate/racing email protection, weak passwords, public role escalation, profile
role injection, all role redirects, intended destinations, generic errors, rate
limits, CSRF, session rotation/logout, escaped names and policy isolation.

### MariaDB and browser demonstration

```sh
php tools/admin-auth-qa.php init
php tools/admin-auth-qa.php verify
php tools/admin-auth-qa.php serve
```

The helper creates a random `minimates_f7_qa_<12 hex>` database, verifies its name
differs from the working database, and runs migrations there. It executes the real
provisioning command with scripted in-memory question answers and verifies that
password prompts are hidden, non-echoing and non-trimming. Generated random test
credentials stay in ignored `storage/app/private/admin-auth-qa/context.json`.
No passwords are passed as process arguments or printed. A digest verifies working
user records and hashes remain unchanged. Archive the existing QA context before
initializing another run.

The QA server uses port 8097, file sessions and persistent database cache inside
the isolated database. The helper's `reset-qa-cache` mode clears only that verified
database's cache between independent browser scenarios; the rate-limit scenario
itself verifies six failures followed by HTTP 429, without clearing between attempts.
No application security middleware is disabled.

Start an isolated Chrome with remote debugging port 9347 and its own profile.
On Windows launch it with `Start-Process -WindowStyle Hidden`. With Node 22+:

```sh
node tests/Browser/admin-auth.cjs
php tools/admin-auth-qa.php verify
```

The browser verifies dedicated/standard admin login, no-JS login/logout, password
visibility, generic errors, session-cookie attributes, customer/provider/guest
denial, registration tampering, rate limiting, both dashboards and F1-F6 task,
bid, assignment and progress pages. It checks 1440/1024/768/390/320px for horizontal
overflow and saves representative screenshots to ignored private storage.

## Recorded verification — 2 December 2026

- F6 ancestry confirmed in `origin/develop`; clean branch created after PR #8 merge.
- Baseline route list and migration status succeeded; 201 tests, 1,656 assertions passed.
- Final `composer check` passed: 242 tests, 2,078 assertions, strict Composer validation, 128 PHP/project checks, Blade compilation and Pint.
- F7 directory tests: 41 tests, 422 assertions passed, including provisioning, authentication, authorization and escalation protection.
- Real provisioning command ran against isolated MariaDB with scripted in-memory IO; admin role/hash verified. Working users, roles and password hashes remained unchanged.
- Chrome passed dedicated and standard admin login, no-JS login/logout, password visibility, generic errors, cookie attributes, role separation, public registration tampering and persistent HTTP rate limiting.
- Browser regression checks passed for both dashboards and F1-F6 booking, task, bid, selection, assignment and progress pages.
- No horizontal overflow at 1440/1024/768/390/320px, no JS/asset errors; representative desktop/mobile screenshots visually inspected.
- New JavaScript syntax and Git whitespace checks passed. No new migration or working database reset/write was required.
- Windows terminal follow-up: reproduced an extra character from the old reader, replaced it with secure masked input, and successfully provisioned through the real terminal. The saved hash matched the exact entered QA password; the temporary account was rolled back.

Logs, generated QA credentials and screenshots remain in ignored private storage.

## Known limits and review

The implementation was verified with automated feature tests, real MariaDB
provisioning, an actual Windows terminal provisioning run and browser demonstrations.
This does not represent separate human acceptance of deployment configuration.
No MFA, password-reset flow, admin role-editing interface, permission management
UI or full F8 dashboard is included. Provision an actual administrator through the
trusted command after deployment. GitHub review and merge remain separate steps.
