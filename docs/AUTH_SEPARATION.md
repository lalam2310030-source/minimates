# Auth separation milestone

Branch: `refactor/auth-separation`.

Scope: split the combined Auth module into Login and Registration while preserving
routes, design, validation constraints, hashing, sessions and redirects. Other
features, migrations and the working database were not reorganized in this milestone.

## Baseline and audit

The repository started on unborn `main` with 128 staged source files and no initial
commit. The original staged baseline was saved before edits to:

```text
C:\Users\User\AppData\Local\Temp\minimates-auth-baseline-20261127-150827.patch
```

The branch was created without changing the staged baseline. Changes from this
milestone remain in the working tree; no commits or pushes were made. Keep the
patch until the baseline and refactor have been committed and reviewed.

The source inventory covered feature controllers/requests, HTTP middleware, models,
shared rules/helpers, Blade components/pages, public assets, routes, database
definitions, tests, documentation, CI and Composer configuration/lockfile. Dependency
searches identified the combined Auth controller/request, view, asset registration
and tests as the affected paths. Other feature routes use named login/register links,
which remain valid. User and Profile depend on the shared password-hashing concern.
The two existing migrations and empty seeder remain intact.

| Classification | Finding and action |
| --- | --- |
| KEEP | Models, hashing concern, shared phone/password rules, session/auth configuration, migrations, uploads, framework/storage scaffolding and other feature modules. |
| MOVE / REFACTOR | Combined Auth controller/request, combined Blade page, CSS/JS and mixed feature tests. Split them as described below. |
| GIT-IGNORE | Existing rules already exclude `.env`, `vendor/`, uploads/private storage, runtime logs/caches, PHPUnit output and local QA artifacts. No ignore changes were required. |
| REVIEW BEFORE DELETE | No unrelated deletion was proposed. Only the verified combined files superseded by this split were removed from the working tree. |

`git ls-files -ci --exclude-standard` found no tracked files requiring untracking.
Browser profiles, screenshots and the local Composer PHAR remain outside tracked
source. No customer uploads or database records were removed. No destructive
migrations, reset, seeding or database cleanup commands were run.

## Before and after

Before:

```text
app/Features/Auth/
  AuthController.php                 # login, registration and logout
  AuthRequest.php                    # route-dependent validation
  Concerns/HashesPasswords.php
resources/views/features/auth/index.blade.php
public/assets/css/features/auth/auth.css
public/assets/js/features/auth/auth.js
tests/Feature/Auth/
  AuthTest.php
  IdentityValidationTest.php
  PasswordHashingTest.php
```

After:

```text
app/Features/
  Login/{LoginController,LoginRequest}.php
  Registration/{RegistrationController,RegistrationRequest}.php
  Auth/
    LogoutController.php
    Concerns/{HashesPasswords,NormalizesEmail}.php
resources/views/
  layouts/auth.blade.php
  features/login/index.blade.php
  features/registration/index.blade.php
public/assets/
  css/shared/auth.css
  css/features/login/login.css
  css/features/registration/registration.css
  js/shared/auth.js
  js/features/login/login.js
  js/features/registration/registration.js
tests/
  Feature/Login/LoginTest.php
  Feature/Registration/RegistrationTest.php
  Feature/Auth/{AuthenticationFlowTest,LogoutTest,PasswordHashingTest}.php
  Feature/Profile/IdentityValidationTest.php
  Browser/auth-separation.cjs
```

## File inventory

This was a split/extraction rather than one-to-one file moves. All new paths in
the after tree were created except `HashesPasswords.php` and `PasswordHashingTest.php`,
which remain unchanged.

| Superseded file | Extracted replacements |
| --- | --- |
| `app/Features/Auth/AuthController.php` | LoginController, RegistrationController and the shared LogoutController. |
| `app/Features/Auth/AuthRequest.php` | LoginRequest, RegistrationRequest and the shared NormalizesEmail concern. |
| `resources/views/features/auth/index.blade.php` | Two feature pages extending the new auth layout. |
| `public/assets/css/features/auth/auth.css` | Shared auth CSS plus separate login/registration CSS. |
| `public/assets/js/features/auth/auth.js` | Shared navigation/visibility plus separate login/registration scripts. |
| `tests/Feature/Auth/AuthTest.php` | Renamed cross-feature coverage in AuthenticationFlowTest; individual checks split into feature tests. |
| `tests/Feature/Auth/IdentityValidationTest.php` | Registration phone check moved into RegistrationTest; profile password check moved into Profile/IdentityValidationTest. |

Additional created files are `tests/Feature/Auth/LogoutTest.php`, the browser
regression script, this milestone report and `docs/NEW_FEATURE_GUIDE.md`.
Updated integration files are `routes/web.php`, `config/frontend.php`, the shared
asset component and shared interface script. The interface change reinitializes
form progress/error behavior after a form switch and prevents duplicate listeners.
Updated documentation includes README, ARCHITECTURE, FEATURES, FILE_GUIDE and
PASSWORD_HASHING, plus the pull request template's feature choices.

No additional files were excluded from Git and no unrelated files are recommended
for deletion. The superseded source paths above are already removed from the
working tree after replacement; their original contents remain in the staged baseline.

## Feature mapping and shared responsibilities

| Responsibility | Login | Registration |
| --- | --- | --- |
| Backend | `app/Features/Login/` | `app/Features/Registration/` |
| View | `resources/views/features/login/index.blade.php` | `resources/views/features/registration/index.blade.php` |
| CSS | `public/assets/css/features/login/login.css` | `public/assets/css/features/registration/registration.css` |
| JavaScript | `public/assets/js/features/login/login.js` | `public/assets/js/features/registration/registration.js` |
| Tests | `tests/Feature/Login/` | `tests/Feature/Registration/` |

Each feature owns its form and welcome copy. The auth layout owns branding, the
card/welcome containers, shared errors and footer. Common CSS preserves the
existing photographic design and responsive geometry. Only the active feature's
form, stylesheet and script render initially. The shared navigator loads the other
feature on demand, preserving in-place switching, Back/Forward, retained input,
heading focus timing and ordinary-link fallback. Registration alone validates
password confirmation. Accessible Show/Hide buttons share one implementation.

Both requests share email normalization without route-dependent rules. Registration
still accepts only customer/provider roles, requires accepted terms and confirmed
passwords, checks unique email and catches unique-index insert conflicts. User's
existing hashed cast remains the only password-storage policy. Login still calls
`Auth::attempt`, regenerates the session and honors an intended URL before its
role fallback. Logout remains one shared action that invalidates session state
and rotates the CSRF token.

## Routes

Only controller targets changed. URLs, names, methods and middleware remain:

| Method / URL | Name | Target | Existing middleware |
| --- | --- | --- | --- |
| GET `/login` | `login` | LoginController::index | web |
| POST `/login` | `login.store` | LoginController::login | web, throttle:6,1 |
| GET `/register` | `register` | RegistrationController::index | web |
| POST `/register` | `register.store` | RegistrationController::register | web, throttle:10,1 |
| POST `/logout` | `logout` | LogoutController::__invoke | web, auth |

Legacy `/login.php` and `/register.php` redirects remain. Customer fallback is
`dashboard`; provider fallback is `home`. Intended destinations retain precedence.
All 25 registered routes retain their method, URL, name and middleware contracts;
only the five authentication controller targets changed. No feature route files
were introduced for this small change.

## Verification and limits

- Baseline: 24 tests passed, 225 assertions.
- Final Laravel suite: 48 tests passed, 380 assertions, including both public roles,
  hashing, rejected admin registration, duplicate/invalid data, password-byte rules,
  preserved safe input, role/intended redirects, session rotation, logout and throttles.
- Existing catalog, dashboard, profile/upload and bidding-post regressions pass.
- `composer check` passed: Composer validation, PHP/asset checks, full test suite,
  Blade compilation and Pint. The local PHP executable and ignored Composer PHAR
  were used because PHP/Composer are not on the default shell PATH.
- All public JavaScript and the browser regression script pass `node --check`.
- Chrome against XAMPP passed at 1440, 768, 390 and 320 pixels with no horizontal
  overflow, missing responses or JavaScript exceptions. Checked direct page loading,
  active-feature assets, in-place switching, retained values, Back/Forward, visibility,
  confirmation feedback, reduced-motion focus, failed-navigation fallback, server
  error recovery and no-JavaScript rendering.
- Desktop login and mobile registration screenshots were visually inspected.
  Screenshots are in ignored `storage/app/private/design-qa/auth-separation/`.

Successful account creation/login/logout use isolated SQLite feature tests. Browser
checks exercise XAMPP rendering and invalid submissions without creating accounts
in the working database. MySQL concurrency and successful browser authentication
using real existing accounts were not exercised. No known test failures remain.

## Suggested commits and next work

Because the repository had no initial commit, first review and commit the already
staged original baseline without adding the refactor working-tree changes. Then
the refactor can be reviewed as changes against that baseline. Suggested grouping:

1. Existing staged baseline: `chore: establish existing MiniMates baseline`.
2. Backend/routes, Blade/assets and regressions together:
   `refactor(auth): separate login and registration features`.
3. Guide/report updates: `docs: document auth separation and feature workflow`.

Keep dependent frontend and backend changes in the same functional commit. Establish
the team's `main`/`development` branches from the intended baseline, review a pull
request and merge into `development`; do not push directly to `main`.

Stop at this milestone. For the next feature, follow
[NEW_FEATURE_GUIDE.md](NEW_FEATURE_GUIDE.md). Broader cleanup, other feature moves
and future functionality remain outside this change.
