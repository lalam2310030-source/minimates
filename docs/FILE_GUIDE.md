# File feature guide

## F4 additions and integration points

| File | Purpose |
| --- | --- |
| `app/Features/BidAcceptance/AcceptBidRequest.php` | Customer authorization and explicit accepted confirmation. |
| `app/Features/BidAcceptance/BidAcceptanceController.php` | Owner-only comparison, confirmation and selection pages; POST acceptance. |
| `app/Features/BidAcceptance/BidAcceptanceService.php` | Atomic eligibility checks, row locks and one winning selection. |
| `app/Models/TaskAssignment.php` | Authoritative selection and post/bid/provider relationships. |
| `database/migrations/2026_12_01_000000_create_task_assignments_table.php` | Additive table, single-winner uniqueness, composite identity foreign key. |
| `resources/views/features/bid-acceptance/{index,confirm,show,provider}.blade.php` | Comparison, no-JS confirmation, accepted details and real provider profile summary. |
| `public/assets/css/features/bid-acceptance/bid-acceptance.css` | Responsive cards/dialog using existing provider theme. |
| `public/assets/js/features/bid-acceptance/bid-acceptance.js` | Native accessible modal enhancement and duplicate-click feedback. |
| `tests/Feature/BidAcceptance/BidAcceptanceTest.php` | Authorization, states, persistence, rollback, constraints and integration coverage. |
| `tests/Browser/bid-acceptance.cjs` | Isolated MariaDB/Chrome end-to-end flow and responsive checks. |
| `tools/backup-database.php` | Private mysqldump backup before migration; temporary credentials removed. |
| `tools/bid-acceptance-qa.php` | Isolated MariaDB setup, independent race workers and persistence verification. |

Modified integration files: `routes/web.php`, `config/frontend.php`, `Bid`,
`BiddingPost`, `User`, customer post controller/action/views, provider dashboard and
history controllers/views, provider bid detail controller/view and the dashboard
regression expectation. F1–F3 source integration is recorded in a separate
prerequisite commit; see `docs/BID_ACCEPTANCE.md` for the audit.

Each source file starts with its feature name and a short explanation. JSON and binary files are described here because embedded comments would break their format.

| File | Feature | How it works |
| --- | --- | --- |
| `.editorconfig` | Editor consistency | Sets common indentation and whitespace conventions for project contributors. |
| `.env.example` | Local environment template | Documents replaceable local settings without shipping an application key or real credentials. |
| `.gitattributes` | Cross-platform source control | Normalizes text line endings to LF and keeps raster image files binary. |
| `.github/workflows/tests.yml` | Continuous integration | Installs locked dependencies and runs project, feature, view, formatting and JavaScript syntax checks. |
| `.gitignore` | Repository hygiene | Excludes secrets, dependencies, uploads, generated output and database backups from Git. |
| `.htaccess` | Source protection | Denies direct repository-root access; Apache should serve the public directory instead. |
| `app/Features/Auth/Concerns/HashesPasswords.php` | Authentication / Password hashing | Enables Laravel's hashed cast on User.password; plaintext goes through Hash::make before storage. |
| `app/Features/BiddingPosts/BiddingPostController.php` | Bidding posts | Lists owned requests, restores form input and delegates writes to ManageBiddingPost with success feedback. |
| `app/Features/BiddingPosts/ManageBiddingPost.php` | Bidding posts / State changes | Locks the owned request in a transaction before create, edit, close, cancel or conditional reopen. |
| `app/Features/BiddingPosts/ManageBiddingPostRequest.php` | Bidding posts / Input validation | Authorizes customers and validates the action, budgets, category and service/deadline dates. |
| `app/Features/Catalog/CatalogController.php` | Home and service catalog | Loads homepage configuration, filters sample services and builds service detail galleries. |
| `app/Features/Dashboard/DashboardController.php` | Customer dashboard | Queries only the signed-in customer's booking totals and five newest booking records. |
| `app/Features/Profile/ProfileController.php` | Customer profile | Renders saved details, delegates verified updates and serves photos through validated filenames. |
| `app/Features/Profile/UpdateProfile.php` | Customer profile / Update | Locks the customer, verifies sensitive changes and commits profile data with upload cleanup on failure. |
| `app/Features/Profile/UpdateProfileRequest.php` | Customer profile / Input validation | Checks contact fields, password confirmation and photo MIME, size and dimensions before updates. |
| `app/Http/Middleware/EnsureCustomer.php` | Customer authorization | Rejects authenticated provider accounts from routes reserved for customers. |
| `app/Models/Bid.php` | Provider offers / Data model | Defines proposals, post/provider relationships, withdrawal eligibility and selection labels. |
| `app/Models/BiddingPost.php` | Bidding posts / Data model | Defines request fields, date/money casts, customer/offers relationships and edit/reopen eligibility. |
| `app/Models/Booking.php` | Booking history / Data model | Casts recorded booking dates/amounts, relates each record to its customer and hides the internal request key. |
| `app/Models/User.php` | Shared identity | Connects authentication, profile and customer relationships; HashesPasswords supplies automatic password hashing. |
| `app/Providers/AppServiceProvider.php` | Application services | Registers application-wide services and boot hooks; no custom bindings are required yet. |
| `app/Rules/PasswordBytes.php` | Shared password validation | Rejects null characters and passwords over bcrypt's 72-byte limit; hashing is handled separately. |
| `app/Rules/PhoneNumber.php` | Shared phone validation | Applies the same allowed characters and 7-to-15 digit limit during signup and profile changes. |
| `app/Support/view_helpers.php` | Shared view helpers | Escapes output, versions asset URLs and renders shared branding, icons and service cards. |
| `artisan` | Command-line entry point | Boots Laravel and dispatches terminal commands such as migrate, test and serve. |
| `bootstrap/app.php` | Application startup | Connects routes, customer middleware, guest redirects and sensitive-input flash protection. |
| `bootstrap/cache/.gitignore` | Runtime directory protection | Keeps generated or personal runtime files out of Git while retaining the directory scaffold. |
| `bootstrap/providers.php` | Application startup | Lists the service providers Laravel loads while booting MiniMates. |
| `config/app.php` | Application configuration | Reads environment values for app identity, URL, timezone, locale, encryption and maintenance settings. |
| `config/auth.php` | Authentication configuration | Selects session guards, the User provider and password-reset configuration used by Laravel. |
| `config/cache.php` | Cache configuration | Selects cache stores for framework services such as throttling and application caching. |
| `config/catalog.php` | Service catalog | Defines request categories and sample service descriptions, images, providers and BDT starting prices. |
| `config/database.php` | Database configuration | Reads environment connection settings and defines supported database and migration options. |
| `config/filesystems.php` | File storage configuration | Defines local/private/public disks and optional external storage used by uploads. |
| `config/frontend.php` | Feature assets | Declares feature scripts and CSS dependencies so each page loads its own presentation code. |
| `config/home.php` | Home presentation | Stores editable homepage text, media slots, featured service IDs and service-tab content. |
| `config/logging.php` | Logging configuration | Defines channels and levels for application diagnostics without exposing them through public routes. |
| `config/mail.php` | Mail configuration | Defines mail transports; the local environment logs mail instead of sending it. |
| `config/queue.php` | Queue configuration | Defines job backends; the current local setup runs jobs synchronously. |
| `config/services.php` | External service configuration | Provides Laravel's optional third-party credential slots; no integration is enabled by this file alone. |
| `config/session.php` | Session configuration | Controls session storage, lifetime and cookie behavior for authenticated browser requests. |
| `database/factories/UserFactory.php` | Test accounts | Builds synthetic customer records for isolated tests; it never creates production accounts by itself. |
| `database/migrations/2026_11_26_000000_create_minimates_schema.php` | Database schema / Legacy adoption | Creates missing tables and upgrades compatible legacy columns while preserving customer records. |
| `database/migrations/2026_11_26_000001_add_car_service_categories.php` | Car services / Schema upgrade | Adds car categories to bidding requests and blocks rollback if existing rows would lose their category. |
| `database/seeders/DatabaseSeeder.php` | Database seeding | Keeps seeding empty so normal setup does not insert sample accounts or personal data. |
| `deploy/apache-minimates.conf` | XAMPP hosting | Maps /minimates to Laravel's public directory and enables its protected front-controller routing. |
| `phpunit.xml` | Automated testing | Runs feature tests with an in-memory SQLite database, fake mail, array sessions and a test URL. |
| `public/.htaccess` | HTTP routing | Preserves request headers and rewrites non-file URLs to public/index.php for the XAMPP alias. |
| `public/assets/css/features/bidding-posts/bidding-posts.css` | Bidding posts styling | Styles request fields, budget/date inputs, state actions and saved-post metadata. |
| `public/assets/css/features/catalog/catalog.css` | Service catalog styling | Styles filters, service cards, detail galleries and their responsive layouts. |
| `public/assets/css/features/dashboard/dashboard.css` | Customer dashboard styling | Styles booking summaries, guidance, recent history and responsive service suggestions. |
| `public/assets/css/features/home/home.css` | Home styling | Builds the cinematic hero, service stories, tabs and responsive reduced-motion layouts. |
| `public/assets/css/features/profile/profile.css` | Customer profile styling | Styles contact/password fields, photo controls and responsive profile actions. |
| `public/assets/css/shared/application.css` | Shared page layout | Styles common controls, navigation, customer shells and responsive structural elements. |
| `public/assets/css/shared/theme.css` | Shared cinematic theme | Applies the limestone, forest and timber appearance consistently to all feature pages. |
| `public/assets/css/shared/tokens.css` | Shared design tokens | Defines reusable colors, typefaces, spacing, corner radii and motion settings. |
| `public/assets/images/car-painting.svg` | Car painting illustration | Draws the catalog car and spray-paint details as a local vector image. |
| `public/assets/images/car-repair.svg` | Car repair illustration | Draws the catalog car and repair-tool details as a local vector image. |
| `public/assets/images/car-wash.svg` | Car wash illustration | Draws the catalog car and wash details as a local vector image. |
| `public/assets/images/credits.txt` | Image sources | Records source URLs for the replacement photographs used by the cinematic theme. |
| `public/assets/js/features/catalog/catalog.js` | Service catalog interactions | Switches gallery photos; booking links use ordinary Laravel navigation. |
| `public/assets/js/features/dashboard/dashboard.js` | Customer dashboard interactions | Filters the rendered recent booking rows by status without fetching other account data. |
| `public/assets/js/features/home/home.js` | Home cinematic interactions | Maps scroll position to the hero composition and enables keyboard-controlled care tabs. |
| `public/assets/js/shared/interface.js` | Shared interface interactions | Handles reduced-motion reveals, confirmations, duplicate-submit protection, menus and error focus. |
| `public/index.php` | HTTP entry point | Loads Composer and Laravel, then passes the captured browser request to the application. |
| `public/robots.txt` | Crawler configuration | Defines the public crawler directives for this installation. |
| `resources/views/components/assets.blade.php` | Shared asset loading | Loads fonts, shared styles, active-feature styles and declared feature scripts in order. |
| `resources/views/components/fonts.blade.php` | Shared typography | Loads the display and body typefaces used consistently across the site. |
| `resources/views/components/form-errors.blade.php` | Shared form recovery | Announces server validation messages and marks their field names for accessible error associations. |
| `resources/views/components/header.blade.php` | Customer workspace header | Displays the active page label and the signed-in identity or account actions. |
| `resources/views/components/service-card.blade.php` | Service catalog / Shared card | Displays one escaped sample service, its image, starting price and real detail-page link. |
| `resources/views/components/sidebar.blade.php` | Customer navigation | Renders feature links and logout with an expandable keyboard-accessible mobile menu. |
| `resources/views/features/bidding-posts/index.blade.php` | Bidding posts / Forms and history | Renders create/edit fields, owned post history and eligible close/cancel/reopen controls. |
| `resources/views/features/catalog/index.blade.php` | Service catalog / Browse | Renders the selected filters and matching service cards supplied by CatalogController. |
| `resources/views/features/catalog/show.blade.php` | Service catalog / Details | Displays the selected service, photo gallery, sample price and pending booking entry point. |
| `resources/views/features/dashboard/index.blade.php` | Customer dashboard | Displays owned booking totals/history, status filtering and catalog suggestions. |
| `resources/views/features/home/index.blade.php` | Home presentation | Renders configured cinematic sections and links to working catalog, request and account routes. |
| `resources/views/features/profile/edit.blade.php` | Customer profile form | Renders editable contact details, verified password changes and photo upload/removal fields. |
| `routes/console.php` | Console routing | Registers the project's closure-based Artisan commands. |
| `routes/web.php` | Web routing | Maps public and customer-only URLs to feature controllers and preserves legacy bookmarks. |
| `storage/app/.gitignore` | Runtime directory protection | Keeps generated or personal runtime files out of Git while retaining the directory scaffold. |
| `storage/app/private/.gitignore` | Runtime directory protection | Keeps generated or personal runtime files out of Git while retaining the directory scaffold. |
| `storage/app/public/.gitignore` | Runtime directory protection | Keeps generated or personal runtime files out of Git while retaining the directory scaffold. |
| `storage/framework/.gitignore` | Runtime directory protection | Keeps generated or personal runtime files out of Git while retaining the directory scaffold. |
| `storage/framework/cache/.gitignore` | Runtime directory protection | Keeps generated or personal runtime files out of Git while retaining the directory scaffold. |
| `storage/framework/cache/data/.gitignore` | Runtime directory protection | Keeps generated or personal runtime files out of Git while retaining the directory scaffold. |
| `storage/framework/sessions/.gitignore` | Runtime directory protection | Keeps generated or personal runtime files out of Git while retaining the directory scaffold. |
| `storage/framework/testing/.gitignore` | Runtime directory protection | Keeps generated or personal runtime files out of Git while retaining the directory scaffold. |
| `storage/framework/views/.gitignore` | Runtime directory protection | Keeps generated or personal runtime files out of Git while retaining the directory scaffold. |
| `storage/logs/.gitignore` | Runtime directory protection | Keeps generated or personal runtime files out of Git while retaining the directory scaffold. |
| `tests/Feature/Auth/PasswordHashingTest.php` | Auth / Regression tests | Uses isolated Laravel requests and assertions to verify this feature's permitted and rejected workflows. |
| `tests/Feature/BiddingPosts/BiddingPostsTest.php` | BiddingPosts / Regression tests | Uses isolated Laravel requests and assertions to verify this feature's permitted and rejected workflows. |
| `tests/Feature/Catalog/CatalogTest.php` | Catalog / Regression tests | Uses isolated Laravel requests and assertions to verify this feature's permitted and rejected workflows. |
| `tests/Feature/Dashboard/DashboardTest.php` | Dashboard / Regression tests | Uses isolated Laravel requests and assertions to verify this feature's permitted and rejected workflows. |
| `tests/Feature/Home/HomePageTest.php` | Home / Regression tests | Uses isolated Laravel requests and assertions to verify this feature's permitted and rejected workflows. |
| `tests/Feature/Profile/ProfileTest.php` | Profile / Regression tests | Uses isolated Laravel requests and assertions to verify this feature's permitted and rejected workflows. |
| `tests/TestCase.php` | Shared test bootstrap | Extends Laravel's test case so feature tests can make HTTP requests and use application assertions. |
| `tools/check-project.php` | Project quality checks | Checks PHP syntax, feature asset paths and configured images before tests and compilation. |
| `tools/prepare-environment.php` | Local setup | Creates .env only when missing and generates a key only for an empty application-key setting. |
| `composer.json` | Dependencies and developer commands | Declares packages, autoload mappings and setup/test/check scripts; JSON does not allow comments. |
| `composer.lock` | Locked dependencies | Pins exact dependency versions for reproducible installs; Composer maintains this generated JSON. |
| `public/favicon.ico` | Browser icon | Binary icon requested by browsers; explanatory text belongs here rather than inside image bytes. |

Raster photographs in `public/assets/images/` are media, not executable source. Their selected filenames are configured by the home/catalog features; replacement-photo sources are listed in `credits.txt`.

## Auth separation milestone files

| File | Ownership and behavior |
| --- | --- |
| `app/Features/Login/LoginController.php` | Login form, credential verification, session regeneration and role/intended redirects. |
| `app/Features/Login/LoginRequest.php` | Login-only validation with shared email normalization. |
| `app/Features/Registration/RegistrationController.php` | Registration form, validated account creation and unique-insert error recovery. |
| `app/Features/Registration/RegistrationRequest.php` | Registration-only identity, password, terms and customer/provider role rules. |
| `app/Features/Auth/LogoutController.php` | Shared invokable logout with session invalidation and CSRF rotation. |
| `app/Features/Auth/Concerns/NormalizesEmail.php` | Shared email trim/lowercase behavior. |
| `resources/views/layouts/auth.blade.php` | Shared branding, assets, error display, card and footer. |
| `resources/views/features/login/index.blade.php` | Login-only form and welcome copy, extending the auth layout. |
| `resources/views/features/registration/index.blade.php` | Registration-only form and welcome copy, extending the auth layout. |
| `public/assets/css/shared/auth.css` | Common auth shell, controls, welcome panel and responsive styles. |
| `public/assets/css/features/login/login.css` | Login feedback styling. |
| `public/assets/css/features/registration/registration.css` | Registration grid, account choices and terms styling. |
| `public/assets/js/shared/auth.js` | Password visibility and progressive navigation with history/form-state preservation. |
| `public/assets/js/features/login/login.js` | Login interaction initialization. |
| `public/assets/js/features/registration/registration.js` | Registration interaction initialization and password confirmation. |
| `tests/Feature/Login/LoginTest.php` | Rendering, credentials, role/intended redirects, sessions and throttling. |
| `tests/Feature/Registration/RegistrationTest.php` | Rendering, both public account types, hashing, rejected input and throttling. |
| `tests/Feature/Auth/AuthenticationFlowTest.php` | Complete customer registration/login/logout and protected-route regression. |
| `tests/Feature/Auth/LogoutTest.php` | Logout method/auth constraints, session invalidation and CSRF rotation. |
| `tests/Feature/Profile/IdentityValidationTest.php` | Existing profile password-byte regression moved to its feature. |
| `tests/Browser/auth-separation.cjs` | Chrome checks for layout, dynamic switching, history, validation and visibility. |
| `docs/AUTH_SEPARATION.md` | Milestone audit, before/after inventory, routes and verification. |
| `docs/NEW_FEATURE_GUIDE.md` | Reusable feature implementation and review template. |

## F1 customer booking files

| File | Responsibility |
| --- | --- |
| `app/Features/Booking/BookingController.php` | Form, store redirect, owned paginated history and scoped details. |
| `app/Features/Booking/StoreBookingRequest.php` | Customer authorization, catalog/date/address/notes/token validation. |
| `app/Features/Booking/BookingService.php` | Trusted listing snapshots and database-backed same-form deduplication. |
| `database/migrations/2026_11_27_000000_add_request_details_to_bookings.php` | Nullable catalog reference, location, notes and unique request key on existing bookings. |
| `resources/views/layouts/customer.blade.php` | Shared customer shell using the existing sidebar/header/asset components. |
| `resources/views/features/booking/create.blade.php` | Working CSRF-protected request form, customer details and sample listing summary. |
| `resources/views/features/booking/index.blade.php` | Private paginated booking history and empty state. |
| `resources/views/features/booking/show.blade.php` | Saved request details, honest confirmation wording and legacy field fallbacks. |
| `public/assets/css/features/booking/booking.css` | Scoped dark/blue booking design, responsive cards, accessible controls and status colors. |
| `public/assets/js/features/booking/booking.js` | Friendly calendar-date feedback and notes character count; uses shared submission behavior. |
| `tests/Feature/Booking/BookingTest.php` | Persistence, validation, role/ownership, CSRF, retries, history and dashboard regressions. |
| `tests/Browser/service-booking.cjs` | XAMPP browser workflow, responsive layouts, retries and no-JavaScript insertion. |
| `tools/booking-browser-fixtures.php` | Explicit local-only demo account setup, inspection and guarded cleanup. |
| `docs/SERVICE_BOOKING.md` | Implementation report, database backup/migration evidence, tests, local walkthrough and PR description. |

## F5 task assignment files

- `app/Features/TaskAssignment/ProviderAssignmentController.php`: owned, filtered, paginated lists; provider detail and receipt actions.
- `CustomerAssignmentController.php` in that directory: customer assignment detail.
- `AcknowledgeAssignmentRequest.php`: policy authorization and receipt confirmation.
- `TaskAssignmentService.php`: locked, idempotent receipt transaction.
- `app/Policies/TaskAssignmentPolicy.php`: provider/customer ownership rules.
- `database/migrations/2026_12_01_000001_extend_task_assignments_for_acknowledgement.php`: additive receipt field/index.
- `resources/views/features/task-assignment/`: provider list/detail, customer detail, task, timeline and confirmation form partials.
- `public/assets/{css,js}/features/task-assignment/`: scoped responsive styles and submit feedback, registered in `config/frontend.php`.
- `tests/Feature/TaskAssignment/`: isolated SQLite integration and authorization tests with shared fixtures.
- `tests/Browser/task-assignment.cjs`, `tools/task-assignment-qa.php`: isolated MariaDB and Chrome end-to-end/concurrency checks.
- `docs/TASK_ASSIGNMENT.md`: installation, route map, lifecycle and QA procedure.

Existing provider/customer dashboards, provider navigation, bidding-post details,
F4 selection summary and accepted proposal views link to this workflow.

## F6 task progress

- `app/Features/TaskProgress/`: provider/customer controllers, validated action request and transactional service.
- `app/Models/TaskProgressUpdate.php`, `TaskStatusHistory.php`: progress and activity relationships.
- `app/Policies/TaskAssignmentPolicy.php`: shared F5/F6 participant authorization.
- `database/migrations/2026_12_02_000000_add_task_progress_tracking.php`: additive lifecycle/history schema.
- `resources/views/features/task-progress/show.blade.php`: shared participant view with role-specific forms.
- `public/assets/{css,js}/features/task-progress/`: scoped responsive styles and accessible confirmation enhancement; registered in `config/frontend.php`.
- `tests/Feature/TaskProgress/`: lifecycle, authorization, completion and integrity tests.
- `tests/Browser/task-progress.cjs`, `tools/task-progress-qa.php`: real-browser and isolated MariaDB concurrency verification.
- `docs/TASK_PROGRESS.md`: transitions, route map, setup and QA instructions.

## F7 admin authentication

- `app/Console/Commands/CreateAdminUser.php`: trusted interactive provisioning with hidden passwords and no account promotion.
- `app/Features/AdminAuth/WindowsConsolePassword.php`, `tools/read-console-password.ps1`: Windows masked terminal input using a private password pipe.
- `app/Features/AdminAuth/`: dedicated login request/controller and protected entry controller.
- `app/Features/Auth/LoginSession.php`: shared Laravel credential verification and session rotation.
- `app/Features/Auth/AccountDestination.php`: role-specific fallback and authorized local intended redirects.
- `app/Http/Middleware/EnsureAdmin.php`, `bootstrap/app.php`: admin middleware and guest routing.
- `resources/views/features/admin-auth/`: login using the shared auth layout, plus introductory Admin Home.
- `public/assets/{css,js}/features/admin-auth/`, `config/frontend.php`: scoped dark styles and shared password-toggle initialization.
- `tests/Feature/AdminAuth/`: authentication, authorization, provisioning and privilege-escalation tests.
- `tests/Browser/admin-auth.cjs`, `tools/admin-auth-qa.php`: isolated MariaDB provisioning and real-browser regression/security checks.
- `docs/ADMIN_AUTH.md`: installation, route map, role boundaries, verification and F8 scope.

## F8 admin dashboard

- `app/Features/Admin{Dashboard,Users,Bookings,Tasks,Assignments,Analytics}/`: controllers/filters.
- `app/Models/AdminAuditLog.php`: guarded audit model and actor relationship.
- `resources/views/layouts/admin.blade.php`, `resources/views/features/admin-*/`: responsive views/components.
- `public/assets/{css,js}/features/admin-dashboard/`: shared styles/mobile navigation.
- `database/migrations/2026_12_03_*`: audit table/monitoring indexes.
- `tests/Feature/AdminDashboard/`, `tests/Browser/admin-dashboard.cjs`: automated/browser verification.
- `tools/admin-dashboard-qa.php`: isolated MariaDB QA and backup/migration checks.
- `docs/ADMIN_DASHBOARD.md`: complete file map, route list, data semantics and results.

## F8.1 admin management and moderation

- `app/Features/AdminManagement/`: confirmation request, account/moderation services,
  explicit admin authorization, safe transactional audit helper and controllers.
- `app/Features/ProviderVerification/`, `AdminVerification/`: submission, private
  evidence, reviews and status history.
- `app/Features/Reports/`, `AdminReports/`: eligible targets, private submissions and review queue/transitions.
- `app/Http/Middleware/EnsureActiveAccount.php`: persisted suspension enforcement across existing sessions.
- `app/Models/ProviderVerificationRequest.php`, `Report.php`: guarded review/report models and relationships.
- `database/migrations/2026_12_03_000002_add_admin_management.php`: additive schema/constraints/indexes.
- Matching feature folders under `resources/views/features/`, shared admin-management CSS and F8 navigation extensions.
- `tests/Feature/Admin{Management,Verification,Moderation,Reports}/`: safety, lifecycle, authorization and migration tests.
- `tools/admin-management-qa.php`, `tests/Browser/admin-management.cjs`: isolated MariaDB/Chrome and concurrency QA.
- `docs/ADMIN_MANAGEMENT.md`: complete workflow, schema, route, security and verification report.

## F8.2 complaints and service cases

- `app/Features/Disputes/`: trusted service context, validated participant forms,
  creation/responses/evidence service, member controllers and paginated case queries.
- `app/Features/AdminDisputes/`: queue, investigation/decision validation and resolution service.
- `app/Models/Dispute*.php`, `app/Policies/DisputePolicy.php`: case relations and authorization.
- `database/migrations/2026_12_03_000003_create_dispute_management.php`: four additive tables and constraints.
- `resources/views/features/{disputes,admin-disputes}/`: shared case, history/evidence and confirmation interfaces.
- `public/assets/css/features/disputes/disputes.css`: scoped member/admin case styling.
- `tests/Feature/{Disputes,AdminDisputes}/`, `tests/Browser/disputes.cjs`: privacy, lifecycle, integrity and browser regressions.
- `tools/disputes-qa.php`: isolated MariaDB, concurrent final decisions, backup/migration and data verification.
- `docs/DISPUTES.md`: complete business rules, source manifest, routes and verification.

## F8.3 simulated financial administration

- `app/Features/{Payments,Refunds}/`: exact-cent money, trusted-source locks, mock checkout, refund lifecycle and journal posting.
- `app/Features/{AdminPayments,AdminRefunds,AdminPayouts,AdminFinancialAnalytics,ProviderPayouts}/`: scoped queues, decisions, settlement holds and analytics.
- `app/Models/{Payment,PaymentTransaction,RefundRequest,RefundTransaction,ProviderPayout,FinancialLedgerEntry,AppendOnlyFinancialRecord}.php`: relationships and historical protections.
- `app/Policies/{PaymentPolicy,RefundRequestPolicy,ProviderPayoutPolicy}.php`: ownership boundaries.
- `database/migrations/2026_12_03_000004_create_simulated_finance.php`: six additive tables, checks, composite FKs and unique financial keys.
- `resources/views/features/{payments,refunds,admin-payments,admin-refunds,admin-payouts,provider-payouts,admin-financial-analytics}/`: simulated financial screens.
- `public/assets/css/features/payments/payments.css`: scoped financial styling.
- `tests/Feature/{Payments,Refunds,ProviderPayouts}/`, `tests/Browser/payments.cjs`: integrity, authorization and browser regressions.
- `tools/payments-qa.php`: isolated MariaDB, concurrency, guarded migration and data-preservation verification.
- `docs/PAYMENTS.md`: complete report and source manifest.

## F8.3.1 methods and MiniPay

- `app/Features/PaymentMethods/`: independent cash statements, reconciliation and commission settlement.
- `app/Features/PaymentOffers/`: server quote and locked redemption eligibility.
- `app/Features/AdminCommission/`: future commission policy and audited offer administration.
- `app/Features/ProviderEarnings/`: owned completed jobs and financial detail.
- `app/Features/Payments/SettlementMath.php`: exact cumulative allocation and legacy compatibility.
- Six models mirror policy, offers/redemptions, cash statements/reconciliation and settlements.
- `database/migrations/2026_12_03_000005_upgrade_payment_methods.php`: additive schema/constraints.
- `resources/views/features/{admin-finance,provider-earnings}/`: configuration and earnings; shared payments views supply method/confirmation forms.
- `public/assets/js/features/payments/payments.js`: optional server-preview navigation.
- `tests/Feature/Payments/MiniPayPaymentTest.php`, `tests/Browser/minipay.cjs`: upgrade/security/regression/browser coverage.
- `tools/minipay-qa.php`: guarded MariaDB migration/races, fixtures, backup and data verification.
- `docs/MINIPAY.md`: full rules, routes, limits, QA and source manifest.
