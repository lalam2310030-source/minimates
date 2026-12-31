# MiniMates F8.4.1 — Security and API Readiness Audit

**Review:** Read-only source and dependency inspection, 2026-12-22. No application code, migrations, environment files, database records, or Git history were changed. No tests or recovery checks were rerun. Browser/responsive verification remains blocked.

## Executive findings

The existing web app separates Customer, Provider, and Admin routes, applies role and owner checks, throttles login and sensitive writes, and keeps payments in simulated service flows. Upload inputs are constrained and dispute/provider evidence is private. This static audit did not establish a critical exploitable defect.

There is no API route file or token authentication layer. The lockfile contains Laravel Framework `v12.74.0`, but Sanctum appears in neither Composer package list. API exposure is therefore a readiness gap, not a currently exposed API. Before adding `auth:sanctum`, adapt suspended-account enforcement: `EnsureActiveAccount` searches for the literal middleware name `auth`, so it will not recognize `auth:sanctum` as currently written.

## Evidence and controls

### Authentication and roles

- [`bootstrap/app.php`](../bootstrap/app.php#L13) registers web and console routes plus `/up`; it does not register an API route file. Its web stack appends `EnsureActiveAccount` and aliases `role` and `admin` ([lines 18–28](../bootstrap/app.php#L18)).
- [`routes/web.php`](../routes/web.php#L68) has separate public Customer/Provider and Admin login pages. Login POSTs use six-per-minute throttles; registration uses ten per minute; logout is an authenticated POST ([lines 68–78](../routes/web.php#L68)). Admin routes are grouped behind `auth` and `admin` ([line 172](../routes/web.php#L172)).
- [`RoleMiddleware`](../app/Http/Middleware/RoleMiddleware.php#L11) denies role mismatch with 403 and marks protected responses private/no-store. [`EnsureAdmin`](../app/Http/Middleware/EnsureAdmin.php#L11) checks `isAdmin()`. [`EnsureActiveAccount`](../app/Http/Middleware/EnsureActiveAccount.php#L11) rereads account status and invalidates suspended non-Admin sessions, but recognizes only a literal `auth` entry (line 13).
- [`LoginSession`](../app/Features/Auth/LoginSession.php#L12) constrains Admin login when required, rejects inactive non-Admin accounts and regenerates the session on login. [`LogoutController`](../app/Features/Auth/LogoutController.php#L11) invalidates the session and rotates its CSRF token.
- [`RegistrationRequest`](../app/Features/Registration/RegistrationRequest.php#L20) limits public roles to Customer and Provider. `User::$fillable` includes `account_type` ([`User.php:22`](../app/Models/User.php#L22)), but registration passes validated values only ([`RegistrationController.php:20`](../app/Features/Registration/RegistrationController.php#L20)). Password and remember token are hidden in model serialization ([`User.php:24`](../app/Models/User.php#L24)); hashing is provided by the password cast/trait.

### Authorization, ownership, and financial flows

- [`TaskAssignmentPolicy`](../app/Policies/TaskAssignmentPolicy.php#L40) checks active role and assignment ownership. Task services repeat policy checks while holding database locks ([`TaskAssignmentService.php:19`](../app/Features/TaskAssignment/TaskAssignmentService.php#L19), [`TaskProgressService.php:28`](../app/Features/TaskProgress/TaskProgressService.php#L28)).
- [`PaymentPolicy`](../app/Policies/PaymentPolicy.php#L10) restricts payment actions to the owning active Customer; read access has an explicit Admin exception. Provider commission, payout, refund, and dispute policies enforce their corresponding role/owner rules (`app/Policies/*Policy.php`). Controllers and FormRequests call `Gate`/`can` for these operations.
- [`AppServiceProvider`](../app/Providers/AppServiceProvider.php#L32) defines `manage-platform` for Admin and named per-user hourly financial limiters ([line 34](../app/Providers/AppServiceProvider.php#L34)). Route-level throttles cover login, registration, dispute writes, verification uploads, and finance writes ([`routes/web.php:70-123`](../routes/web.php#L70)).
- Payment and commission requests validate method, confirmation, and UUID idempotency keys. Services perform ownership checks and transactional/row-lock operations (`app/Features/Payments/PaymentService.php`, `app/Features/ProviderCommission/CommissionPaymentService.php`). The payment path records simulated mode; future API routes should call these services instead of duplicating calculations or settlement rules.

### Validation, mass assignment, CSRF, files, and errors

- Registration, profile, booking, bidding, payment, commission, dispute, and task workflows use FormRequests or explicit validation. Profile updates select only name/email/phone, require the current password for email/password changes, and hash new passwords (`app/Features/Profile/UpdateProfile.php`). Financial/audit models guard attributes, including all attributes on append-only records (`app/Models/AppendOnlyFinancialRecord.php`).
- Existing routes are web routes and receive Laravel’s standard web CSRF middleware. Login rotates the session; logout invalidates it. Session config defaults HttpOnly and SameSite=Lax, with Secure enabled in production (`config/session.php:176-206`).
- Profile images are limited to JPG/PNG/WebP, 2 MB and 4096×4096, stored with random names on the public disk (`app/Features/Profile/UpdateProfileRequest.php:40`, `UpdateProfile.php:34-42`). Profile images are intentionally public. Dispute and provider-verification evidence are type/size-limited and stored privately (`app/Features/Disputes/DisputeContributionRequest.php:14-18`, `app/Features/ProviderVerification/StoreVerificationRequest.php:14-18`, `config/filesystems.php:36-45`). Evidence downloads check authorization and set private/no-store and nosniff headers. No malware scanning/quarantine code was located.
- `bootstrap/app.php:28-30` has no custom exception renderer. Laravel defaults apply. API errors should be normalized to safe JSON without stack traces, SQL, paths, or secrets.
- `config/app.php:46` defaults debug off, while `.env.example:6` sets `APP_DEBUG=true` for local use. Production must explicitly keep debug off. Active `.env` values were not inspected.

## Risks by severity

### High — API is not implemented

No API routes, token guard, token lifecycle, or API resources exist. This is a release-readiness gap, not evidence of an exposed unauthenticated API. Keep API traffic disabled until authentication, role/account status, ownership, JSON errors, and token lifecycle are implemented and tested.

### Medium — active-account enforcement needs API integration

`EnsureActiveAccount` checks for middleware exactly equal to `auth` ([line 13](../app/Http/Middleware/EnsureActiveAccount.php#L13)). A future `auth:sanctum` route will not satisfy that check. Add a Sanctum-aware status gate and test suspended tokens before enabling API routes.

### Medium — debug example may be copied into deployment

`.env.example` enables debug; config defaults it off. Deployment documentation/release checks should require `APP_DEBUG=false` and safe production logging.

### Low/Medium — uploads lack malware scanning

Validation, private storage, authorization, and safe download headers are present. No scanning/quarantine stage was found. Keep uploaded evidence private and untrusted; consider scanning before reviewer access if upload workflows expand.

### Low — future mass-assignment boundary

`account_type` is fillable for trusted internal creation paths. Public registration currently allowlists Customer/Provider. New API input must never set role, owner IDs, payment state, amounts, commission, audit fields, or server timestamps.

## API readiness and endpoint plan

Laravel’s [Sanctum 12.x documentation](https://laravel.com/php/docs/12.x/sanctum) supports bearer tokens, abilities, revocation and configurable expiration. Sanctum tokens do not expire by default, so choose a finite lifetime deliberately if adopted. Sanctum is not currently installed/configured; adding it belongs to a later implementation phase.

| Proposed method and endpoint | Access | Reuse |
|---|---|---|
| `POST /api/v1/tokens` | Public, throttled; active Customer/Provider only; never Admin | Existing credential validation and role checks |
| `DELETE /api/v1/tokens/current` | Authenticated token owner | Revoke current token only |
| `GET /api/v1/me` | Customer/Provider token | Safe User fields |
| `GET /api/v1/customer/dashboard` | Customer | Customer-scoped DashboardController queries |
| `GET /api/v1/customer/bookings[/{booking}]` | Customer, owner-scoped | Booking query/service and ownership check |
| `GET/POST /api/v1/customer/bidding-posts` | Customer | Existing request and bidding service |
| `GET /api/v1/provider/dashboard` | Provider | Existing ProviderDashboardController queries |
| `GET /api/v1/provider/tasks` and `/provider/bids` | Provider | Existing discovery/bid services |
| `POST /api/v1/provider/bids` | Provider; owner derived from token | `StoreBidRequest` and `BidService` |
| `GET /api/v1/provider/assignments/{assignment}` and `POST .../acknowledge` | Owning Provider only | `TaskAssignmentPolicy` and `TaskAssignmentService` |

Begin read-only apart from token issuance/revocation. Add writes only when the current FormRequest, policy, service, and transactional invariant can be reused. Exclude payment, refund, commission, payout, dispute, and Admin API endpoints from this first scope. Return Resources/DTOs, not whole Eloquent models.

### API security requirements

- Require HTTPS outside local development. Put bearer tokens only in Authorization headers; never URLs, logs, Postman exports, or source control.
- Apply active-account and role checks to every route. Token abilities are an additional ceiling; policies must still check current account status and ownership.
- Throttle token issuance by source and account identity; use generic credential failures. Choose finite expiry before release (for example, 60 minutes), revoke current/all tokens on demand, and prune expired tokens.
- Scope list queries to the caller before pagination. Return consistent 404 for hidden foreign resource IDs to reduce enumeration while testing policy denial separately.
- Validate allowlisted fields, bounds, enum values, idempotency UUIDs, and upload type/size. Ignore or reject client-supplied roles, owner IDs, states, amounts, and audit fields.
- Return safe JSON: 401 missing/invalid/expired/revoked token; 403 wrong role/ability; 404 absent/hidden resources; 422 validation errors; 429 throttles with retry metadata. Never expose stack traces, SQL, paths, credentials, or private data.
- Keep web CSRF enabled. Use bearer auth for API clients; if a first-party cookie SPA is selected later, use Sanctum’s stateful CSRF flow.
- No Admin API in the initial plan. Any future Admin API needs explicit justification and separate authentication/MFA and audit review.

## Postman test plan

Use synthetic disposable Customer and Provider identities. Keep tokens in a private local Postman environment; do not export them or use real user passwords.

1. Token issue: valid Customer/Provider succeed; invalid credentials are generic; Admin cannot obtain a role token; suspended users are denied; repeated attempts return 429.
2. Authentication: absent, malformed, revoked, and expired tokens return 401 JSON. Current-token DELETE revokes it; replay returns 401. Abilities cannot exceed role.
3. Roles: Customer→Provider and Provider→Customer return 403. Admin paths remain absent from v1.
4. Ownership: user A cannot access user B’s booking, bid, assignment, dispute, payment, or evidence; lists contain only caller-owned records.
5. Validation/overposting: malformed/oversized/unsupported input returns safe 422; role, owner, status, totals, commission, and audit fields cannot be client-controlled.
6. Throttling: token issuance and sensitive writes return 429 at limits with no partial write.
7. CSRF: bearer API calls do not depend on cookies; web unsafe requests still reject missing/invalid CSRF tokens.
8. Errors: assert stable JSON and no SQL, paths, secrets, stack traces, or unrelated personal data.
9. Finance boundary: v1 exposes no finance mutation. Any later finance API uses disposable records and existing simulation/idempotency/locking services.

## Proposed implementation order

1. **F8.4.2 — API foundation:** confirm requirements, add API route registration and Sanctum, define token expiry/revocation, active-account enforcement, JSON errors and throttles; no Admin routes.
2. **F8.4.3 — Read-only identity/dashboards:** `/me`, Customer/Provider dashboards and owner-scoped reads; Resources and role/ownership tests.
3. **F8.4.4 — Customer requests:** booking and bidding-post writes through existing FormRequests/services; validation and duplicate tests.
4. **F8.4.5 — Provider actions:** bid submission and assignment acknowledgement through existing services/policies; ownership, suspension and concurrency tests.
5. **F8.4.6 — Hardening/release review:** expiry/revocation, throttles, upload/error review, Postman collection and client verification. Keep Finance/Admin APIs separate future scope.

## Limitations and disposition

This is static source/dependency review only; no production probes or tests were run. Active secret values were not read. Browser/responsive verification is **BLOCKED**: no Chrome CDP endpoint or compatible automation setup was found. Firefox exists, but Selenium/Playwright/geckodriver do not. No UI result is claimed as passed.

F8.3.2 is already merged and unchanged. No source code changed, and F8.4.2/F9 were not started. F8.4.1 audit findings are documented; API implementation readiness is conditional on the controls above and separate browser verification.
