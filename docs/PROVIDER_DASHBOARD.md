# F2 — Provider dashboard and task discovery

Implemented on `feature/provider-dashboard` using the existing Laravel web guard and `User.account_type`. Login and Registration remain separate modules. Existing customer functionality and local staged/unstaged work were retained.

## Routes

All routes below require both `auth` and `provider` middleware. Guests go to login; authenticated customers receive HTTP 403.

| Method | URL | Route name |
| --- | --- | --- |
| GET | `/provider/dashboard` | `provider.dashboard` |
| GET | `/provider/tasks` | `provider.tasks.index` |
| GET | `/provider/tasks/{task}` | `provider.tasks.show` |
| GET | `/provider/profile` | `provider.profile.edit` |
| PUT | `/provider/profile` | `provider.profile.update` |
| GET | `/provider/bids` | `provider.bids.index` |

Login sends providers to their dashboard and preserves valid intended destinations. Intended URLs for another account role or an external origin are discarded. Customer login still defaults to the customer dashboard.

## Behavior

- Available tasks have status `open`, a bidding deadline strictly after the current application time, a preferred date today or later, and a customer owner. This rule is shared by discovery and dashboard totals.
- Search matches literal substrings in title/description; location matches a literal substring. SQL parameters bind all search values; `%`, `_` and the escape character are escaped. Category, budget and sort values are validated. Budget filtering uses overlapping ranges. Sort options are newest, closing soon, highest budget and lowest budget. Lists paginate at 12 records with stable ID ordering and retain filters.
- Task details show the customer's name and posted task information, without exposing account email/phone. Unavailable tasks return 404 unless the current provider has a recorded bid on that task. This exception preserves the provider's own bid history.
- Dashboard statistics count available tasks and the signed-in provider's total, submitted and withdrawn bids. Recent tasks and recent bid activity come from the database. No earnings or assignment figures are fabricated.
- Professional profiles contain headline, biography, service categories, service area, years of experience and an optional hourly rate. Name and phone update the shared identity. Email, password, role, ownership and verification fields cannot be changed through this form. The current provider is determined by the session. A transaction and user-row lock protect initial creation and updates.
- Bid history reads the existing `bids` table, scoped to the authenticated provider, with submitted/withdrawn filtering. No bid submission, withdrawal, acceptance, task assignment, task transitions, payments or verification approval is implemented.
- The provider layout reuses shared tokens, assets, header and accessible vanilla JavaScript menu/error interactions. Forms include CSRF protection; user text is escaped by Blade. Pages work without JavaScript for navigation, discovery and profile saves.

## Schema and preservation

The read-only baseline audit found MariaDB/MySQL with 1 user, 2 bookings, 0 bidding posts, 0 bids and 0 provider accounts. Existing registration tests confirmed provider registration works without creating a live demo provider.

`2026_11_28_000000_create_provider_profiles_table.php` adds one profile table with a unique, signed integer `user_id` foreign key matching the existing users table. It does not alter existing tables or records. The migration was applied locally; counts in all four original tables stayed unchanged. Rollback refuses to drop populated profiles.

The actual task category enum already includes `car-wash`, `car-repair` and `car-painting` in addition to the original six categories. `config/tasks.php` retains all nine as a separate task taxonomy. Customer task validation and category labels now share this configuration, independently of service catalog entries.

Read-only audit command:

```powershell
C:\xampp\php\php.exe tools/inspect-provider-schema.php
```

Local baseline evidence is stored in `storage/logs/provider-baseline-routes.json` and `storage/logs/provider-baseline-schema.txt`; the post-migration schema is in `storage/logs/provider-after-schema.txt`. These local artifacts contain schema/counts, not user details.

For another installation, run normal additive migrations, never a fresh/reset migration:

```powershell
C:\xampp\php\php.exe artisan migrate
```

## Source map

- `app/Features/Provider/`: dashboard, discovery, bid history, professional profile controllers and validation.
- `app/Http/Middleware/EnsureProvider.php`, `bootstrap/app.php`, `routes/web.php`: provider route protection and wiring.
- `app/Models/ProviderProfile.php`, `User.php`, `BiddingPost.php`: profile/bid relationships and reusable availability scope. Existing `Bid` and `Booking` models are reused without F2 modifications.
- `app/Features/Login/LoginController.php`: account-aware redirect behavior only.
- `config/tasks.php`, customer BiddingPosts controller/request: independent task taxonomy.
- `resources/views/layouts/provider.blade.php`, `resources/views/features/provider/`, `public/assets/css/features/provider/provider.css`, `config/frontend.php`: presentation and feature asset loading.
- Shared header and home links: provider profile/dashboard destinations.
- `tests/Feature/Provider/ProviderDashboardTest.php`: integration, authorization, validation, privacy and security coverage. Existing login expectations updated for provider dashboard redirects.

## Verification

Baseline: **82 tests, 610 assertions passed** before implementation, including provider registration. Final regression suite: **95 tests, 774 assertions passed** using isolated in-memory SQLite. Project PHP/asset checks, scoped Pint formatting, and Blade compilation also passed. Live MariaDB migration succeeded.

```powershell
C:\xampp\php\php.exe artisan test
C:\xampp\php\php.exe tools/check-project.php
C:\xampp\php\php.exe artisan view:cache
```

Browser QA uses a separate SQLite database, never live application records:

1. Run `C:\xampp\php\php.exe tools/provider-browser-fixtures.php` once. It refuses to overwrite an existing QA database.
2. Start a separate Laravel server with `DB_CONNECTION=sqlite`, `DB_DATABASE` pointing to `storage/app/private/provider-qa/browser.sqlite`, `DB_URL` empty, `APP_URL=http://127.0.0.1:8092`, `SESSION_DRIVER=file`, and `CACHE_STORE=array`.
3. Start a dedicated headless Chrome instance with its own user-data directory and remote debugging port 9342.
4. Run `node tests/Browser/provider-dashboard.cjs`. Optional overrides: `PROVIDER_BASE_URL` and `CHROME_DEBUG_URL`.

Browser checks passed for login, all five provider pages at widths 1440/1024/768/390/320, no horizontal overflow, task filters, bid status filtering, mobile menu, Escape event handling, profile save and dashboard refresh, with no HTTP/JavaScript errors. Escape handling is exercised through a DOM keyboard event. Screenshots are under `storage/app/private/provider-qa/screenshots/`. QA accounts and known test credentials exist only in the isolated QA database.
