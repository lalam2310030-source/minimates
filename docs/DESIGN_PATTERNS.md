# Design-pattern audit

Audited against `origin/develop` at `09c6263` (2026-12-29). Scope: feature
controllers/services/requests, models, policies, middleware, providers,
`routes/web.php`, migrations and feature tests. This branch adds one pattern:
**Strategy for customer-facing provider ranking**. No schema or UI changes.

## Project-area mapping

Paths below are relative to the repository root. Feature paths start at
`app/Features/`; test paths start at `tests/Feature/`.

| Project area | Pattern considered | Existing implementation / evidence | Decision and reason |
| --- | --- | --- | --- |
| Authentication and role access | Singleton; Strategy | `Auth/LoginSession.php` shares session authentication; `Auth/AccountDestination.php` resolves role redirects. `app/Http/Middleware/{RoleMiddleware,EnsureAdmin,EnsureActiveAccount}.php`, `bootstrap/app.php` and `app/Policies/` enforce access. `Auth/RoleAccessTest.php` covers roles. | Reject a custom Singleton; Laravel already supplies auth/container lifecycle. Keep the small role checks; no separate authentication algorithm family is needed. |
| Customer requests and direct booking | Simple Factory; Factory Method | `Booking/BookingService.php::store()` creates one `app/Models/Booking.php` through the customer's relationship with trusted catalog snapshots and a scoped deduplication key. `BiddingPosts/ManageBiddingPost.php` handles task posts separately. Tests: `Booking/BookingTest.php`, `BiddingPosts/BiddingPostsTest.php`. | Reject now: booking and bidding posts have distinct workflows, not interchangeable products. Catalog entries are data, not classes needing a factory. |
| Bidding and bid acceptance | Factory Method | `ProviderBidding/BidService.php` creates one Bid type, snapshots commission terms and locks the post. `BidAcceptance/BidAcceptanceService.php` creates one TaskAssignment and closes the post atomically. Tests: `ProviderBidding/ProviderBiddingTest.php`, `BidAcceptance/BidAcceptanceTest.php`. | Reject now: there is no subclass-controlled product creation. A factory would obscure the transactional selection boundary. |
| Assignments and task progress | State; Observer | `TaskAssignment/TaskAssignmentService.php`, `TaskProgress/TaskProgressService.php::TRANSITIONS`, `app/Policies/TaskAssignmentPolicy.php` and `app/Models/TaskStatusHistory.php` implement authorized, versioned transitions with synchronous history. Tests: `TaskAssignment/`, `TaskProgress/`. | Retain the explicit transition table. Consider State objects only if state-specific behavior grows. History rows are not dispatched Laravel events or listeners. |
| Customer provider matching and distance ranking | Strategy | `ProviderMatching/ProviderMatchingController.php` already had two algorithms: SQL service-area ordering without coordinates, or global Haversine distance ordering with coordinates. `ProviderMatching/StraightLineDistance.php` supplies the existing math. Tests: `ProviderMatching/`. | Apply now: the controller delegates the same filtered query through `ProviderRanking` to `ServiceAreaRanking` or `DistanceRanking`, preserving both algorithms and pagination. |
| Provider nearby request discovery | Strategy; Adapter | `Provider/NearbyRequestQuery.php` has its own eligibility rules and bounded SQL sorting, with SQLite/MariaDB distance expressions; `Provider/NearbyRequestsTest.php` covers it. | Defer further extraction. This is the reverse discovery workflow; do not force it through customer provider-profile ranking. Database expressions alone do not establish a domain Adapter. |
| Ratings and reviews | Decorator; Observer | No rating/review model, feature controller, route or feature test exists on this develop base. Admin report/verification reviews are moderation, not customer ratings. | Future only, after the actual feature is integrated into develop. Do not add rating embellishments or claim a review pattern exists here. |
| Messaging and notifications | Observer / Laravel events and listeners; Adapter | `Disputes/DisputeService.php::respond()` persists case-scoped `app/Models/DisputeMessage.php`; `Disputes/DisputeView.php` filters internal notes. No general messaging/notification feature or corresponding domain event/listener registration exists on this base. Tests: `Disputes/DisputePrivacyTest.php`. | Future: after-commit events may suit real notification consumers. Keep case messages synchronous. Do not invent a provider to adapt or call persisted history an event bus. |
| Disputes and evidence | Adapter; Factory Method | `Disputes/DisputeContext.php` resolves authorized existing Booking/TaskAssignment records; `DisputeService.php` handles versioned writes and rollback file cleanup; `DisputeEvidenceController.php` uses Laravel Storage and policies for private downloads. Tests: `Disputes/`, `AdminDisputes/`. | Reject new factory/adapter now: resolving existing records is not creating polymorphic handlers. Existing Storage already abstracts disk access; no incompatible external case system exists. |
| Payments and simulated method selection | Simple Factory; Adapter | `Payments/PaymentService.php::attempt()` validates digital/card/minipay and resolves the same `Payments/SimulatedPaymentProcessor.php` via Laravel. Its only behavior maps a boolean to succeeded/failed. `PaymentMethods/CashService.php` has separate two-party confirmation/reconciliation. `Payments/CheckoutRequest.php` validates HTTP input. Tests: `Payments/PaymentTest.php`, `MiniPayPaymentTest.php`, `CashConfirmationTest.php`. | Reject factory now: electronic methods have identical processing behavior, already factored into one mock. Cash cannot safely implement that immediate-outcome contract. Reject a gateway Adapter until a real integration is required; all money remains Simulation Only. |
| Refunds, payouts and commission settlement | Decorator; Simple Factory | `Refunds/RefundService.php`, `AdminPayouts/PayoutService.php`, `Payments/SettlementMath.php`, `ProviderCommission/{CommissionService,CommissionPaymentService}.php` preserve snapshots, ledger-backed settlement and F8.3.2 closure. Tests: `Payments/{CommissionTest,FinancialIntegrityTest}.php`, `Refunds/RefundTest.php`, `ProviderPayouts/PayoutTest.php`. | Reject now: decorating totals risks changing historical agreements and allocation/closure rules. There is no interchangeable settlement product family; retain shared transactional services and integer-cent arithmetic. |
| Admin monitoring and dashboard layouts | Abstract Factory; Decorator | `AdminDashboard/AdminDashboardController.php`, `AdminAnalytics/AdminAnalyticsController.php`, `AdminFinancialAnalytics/FinancialAnalytics.php` query existing models. `resources/views/layouts/{admin,customer,provider}.blade.php` compose shared components; `config/frontend.php` selects assets. Tests: `AdminDashboard/AdminDashboardTest.php`, `Dashboard/DashboardTest.php`. | Reject Abstract Factory: Blade composition is not creation of related object families. Reject data decorators without a concrete need; retain existing aggregate queries and layout reuse. |

GitHub PRs #21 (notifications), #22 (messaging) and #23 (completion/reviews)
were merged into `main`, not this develop lineage. They are not imported by this
change. Relevant develop PRs #16/#17 (methods/closure), #24-#26 (matching) and
#27 (theme) were already merged. Open PR #7 targets main and is outside this task.

## Selected Strategy and actual delegation

The payment candidate was checked first. There is no method-specific handler
creation to improve: the shared processor is already resolved in both customer
payment attempts and provider commission verification. Adding Cash/Card/MiniPay
classes with the same boolean conversion would only manufacture variation.
Offers belong to `PaymentOffers/OfferService.php`; they do not make different
payment-processing algorithms. No payment factory or extra processor is added.

Customer matching, however, has two genuinely different ranking algorithms with
the same input/output purpose. Their implementations now conform to one small
interface; the controller selects and delegates to one at runtime. This is
Strategy, not Simple Factory or Factory Method: selection remains a simple
conditional, and no creation abstraction or subclass creator is introduced.

```mermaid
classDiagram
    class ProviderMatchingController {
        +__invoke(ProviderMatchingRequest) Response
    }
    class ProviderRanking {
        <<interface>>
        +paginate(Builder, ProviderMatchingRequest) LengthAwarePaginator
    }
    class ServiceAreaRanking
    class DistanceRanking
    class StraightLineDistance {
        +kilometers(float, float, float, float) float
    }
    ProviderMatchingController ..> ProviderRanking : selects and delegates
    ProviderRanking <|.. ServiceAreaRanking
    ProviderRanking <|.. DistanceRanking
    DistanceRanking ..> StraightLineDistance : calculates distance
```

1. Existing auth/customer/active-account middleware and
   `ProviderMatchingRequest` authorize and validate the request, including complete
   coordinate pairs and the required area when coordinates are supplied.
2. `ProviderMatchingController` still builds the shared eligibility query: active
   providers, optional category, escaped literal area match, fixed selected
   columns and eager-loaded public user fields. Strategies cannot bypass it in
   this HTTP flow.
3. Without coordinates, `ServiceAreaRanking` orders in SQL by service area then
   profile ID and paginates 12 rows with the existing query-string behavior.
4. With coordinates, `DistanceRanking` loads all eligible profiles, uses existing
   PHP Haversine math, sorts distance ascending (unknown last), then area and ID,
   and only then slices 12-row pages. Zero-valued coordinates remain valid.
   Its links retain the validated filters, as before.
5. The controller renders the same view, data and privacy headers. Calculated
   distances remain transient attributes; there are no writes or network calls.

The interface intentionally stays local to the customer matching feature and
uses its existing validated FormRequest. No global binding, factory, ranking
registry, new sorting option or reusable framework is needed.

## Existing patterns and deliberately deferred course patterns

- Laravel middleware forms a request-processing chain (`bootstrap/app.php`,
  `RoleMiddleware::handle()` calls `$next`); Eloquent models provide Active Record
  persistence, and policies centralize authorization. These are existing uses,
  not patterns newly implemented by this PR.
- `database/factories/UserFactory.php` extends Laravel's test-data Factory and
  supplies attribute definitions; `User::factory()` generates test accounts.
  Its name is not evidence of a domain Simple Factory selecting payment handlers.
- Existing Observer-style Eloquent event listeners are registered as
  `static::updating(...)` closures in `app/Models/Payment.php::booted()` and
  `app/Models/ProviderCommissionObligation.php::booted()`. Eloquent invokes these
  before model updates; they reject changes to agreed snapshots and original
  closure timestamps. There is no separate application domain event/listener
  class pair in app, routes or provider registrations on this base.
  Task/dispute/commission history is explicitly written in transactions.
- **Simple Factory:** deferred until actual interchangeable handlers require
  selection. **Factory Method:** rejected until subclasses need to control
  product creation. **Abstract Factory:** rejected without related product
  families; role-specific Blade layouts do not qualify.
- **Singleton:** no custom global instance; Laravel manages dependency lifetime.
  **Adapter:** defer until an incompatible external contract exists.
  **Decorator:** defer without a concrete composable behavior requirement,
  especially for historical financial values.

## Safety and validation

Only customer ranking code, focused tests and this document change. Matching
eligibility, pagination, account/role access, hidden coordinate fields and
no-store/referrer headers retain their existing semantics. Provider-side request
discovery is unchanged. No migrations, dependencies or feature expansion.

Financial services are unchanged: cash still requires independent confirmations
or audited reconciliation; failed attempts remain append-only; replay/duplicate
collection checks and transaction/lock boundaries remain; refunds/payout holds,
agreed commission snapshots and F8.3.2 ledger-backed closure remain authoritative.
Nothing introduces a gateway, credentials or external payment calls.

`tests/Feature/ProviderMatching/RankingStrategyTest.php` adds HTTP regressions for
area/ID ties across pages, distance/area/ID ties, unknown locations last, valid
zero coordinates, clearing coordinates, transient-only distance attributes,
empty/out-of-range pages and retained links in both modes. Laravel HTTP stray
requests are blocked. Existing matching tests cover filters, active accounts,
ownership/roles, invalid coordinates, privacy and global distance pagination.

Validation commands: `php artisan test --compact tests/Feature/ProviderMatching`
and `composer check` (strict Composer validation, PHP/assets checks, full feature
suite, Blade compilation and Pint). PHPUnit forces SQLite `:memory:` with an
empty DB_URL; no QA data is written to the working database. Results: matching
suite **16 passed, 98 assertions**; `composer check` **passed**, with **444 tests,
4,291 assertions**, **283 PHP files** checked, Blade compilation and Pint passing.
No browser or MariaDB concurrency test is claimed. No frontend
files change, so frontend build/browser checks are not applicable to this extraction.

The pre-existing distance path still loads all eligible profiles before sorting;
this extraction does not change its scale limits. PHP distance math retains the
existing SQLite/MariaDB portability; SQLite tests do not prove MariaDB row-lock
behavior or production performance.
