# Adding a MiniMates feature

Start from the integrated `development` branch once the team has established it.
Use an issue, a focused branch, tests and a reviewed pull request. Keep the existing
Laravel/Blade stack and check shared dependencies before moving code.

## Feature file template

For a hypothetical CustomerBooking feature, use this mapping only when implementing
the feature; do not create empty placeholders in advance.

| Responsibility | Location |
| --- | --- |
| Controller | `app/Features/CustomerBooking/CustomerBookingController.php` |
| Validation/authorization | `app/Features/CustomerBooking/CustomerBookingRequest.php` |
| Multi-step database writes, when needed | `app/Features/CustomerBooking/CreateCustomerBooking.php` |
| Blade view | `resources/views/features/customer-booking/index.blade.php` |
| Feature CSS | `public/assets/css/features/customer-booking/customer-booking.css` |
| Feature JavaScript, when needed | `public/assets/js/features/customer-booking/customer-booking.js` |
| HTTP routes | `routes/web.php` |
| Tests | `tests/Feature/CustomerBooking/CustomerBookingTest.php` |

Use PascalCase for PHP classes/backend directories and kebab-case for frontend
directories. Existing examples are Login and Registration. Shared models belong
in `app/Models`, validation rules in `app/Rules`, and frontend utilities in
`public/assets/{css,js}/shared`.

## Register the feature

1. Add the controller and FormRequest under the feature namespace. Keep validation
   in the request and derive ownership from the authenticated user. Use a separate
   action when writes require transactions or several coordinated steps.
2. Add routes to `routes/web.php` with the appropriate existing middleware. For a
   customer feature, add them inside the `auth`/`customer` group. Keep route names
   unique; preserve existing URLs and names when refactoring.
3. Add a matching entry to `config/frontend.php`, for example:

   ```php
   'customer-booking' => ['script' => true],
   ```

   Use `false` when no script is necessary. The shared asset component expects
   `<feature>/<feature>.css` and, when enabled, `<feature>/<feature>.js`.
   Declare `style_dependencies` only for styles actually reused by that page.
4. Render with `view('features.customer-booking.index', $data)` and load assets
   using `@include('components.assets', ['feature' => 'customer-booking'])`.
   Reuse the established customer header/sidebar components where appropriate.
   Login and Registration extend `layouts.auth`; their feature views define the
   `title`, `card-class`, `form` and `welcome` sections.
5. Use escaped Blade output, named routes and `@csrf`. Keep feature styling/scripts
   out of inline markup. Share real components instead of duplicating shells.
6. Test the successful flow, invalid input, authorization and any important state
   transitions. Tests use the configured in-memory SQLite database; never reset
   the working MySQL database to run a test.
7. Update `README.md`, `docs/FEATURES.md` and `docs/FILE_GUIDE.md` as appropriate.
   Add migrations only when functionality actually requires schema changes.

## Branch and pull request template

Example issue: `[FEATURE] Customer Booking`.

```sh
git switch development
git pull --ff-only
git switch -c feature/customer-booking
# Implement the feature and its actual shared dependencies.
composer check
git add <changed-feature-files-and-shared-dependencies>
git diff --cached
git commit -m "feat(booking): implement customer booking"
git push -u origin feature/customer-booking
```

Open a pull request into `development` using the repository template. Describe the
trigger, resulting behavior, shared dependencies and verification. Request review
before merging. `main` remains the stable project; do not force-push or rewrite
history. The repository was still awaiting its initial commit when auth separation
started; see `AUTH_SEPARATION.md` before making that first commit.

## Verification

Run `php artisan route:list`, `php artisan test` and `composer check`. Run
`node --check` on changed browser scripts. Inspect desktop/mobile layouts,
keyboard use, errors and success feedback in XAMPP. Never commit `.env`, uploaded
photos, dependencies, runtime files or browser screenshots.

The auth browser regression can be run with Node 22+ and a separate Chrome instance
exposing a debug endpoint, for example a headless instance with
`--remote-debugging-port=9338` and a dedicated temporary `--user-data-dir`:

```sh
node tests/Browser/auth-separation.cjs
```

The default site is `http://localhost:8080/minimates`. Override `AUTH_BASE_URL` and
`CHROME_DEBUG_URL` when needed. These browser checks submit invalid forms and do
not create accounts. Successful account creation/authentication is tested through
Laravel against SQLite. Screenshots go into ignored private storage. Run Chrome
as a background process with a dedicated profile so the checks do not affect a
personal browser session.
