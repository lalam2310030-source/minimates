# F8.3 simulated payments and financial administration

This is the original zero-fee F8.3 report. [F8.3.1](MINIPAY.md) adds four methods,
disclosed future-proposal commission, offers and cash accounting. Historical
F8.3 agreements and records retain their original terms.

Implemented on `feature/admin-payments` from merged F8.2 PR #14, `develop`
commit `b70ac16ef4dd9fa2cda303bf31e0cc4a8fe9e364`. Remote:
`https://github.com/lalam2310030-source/minimates.git`. Review target: `develop`.

## Simulation policy and eligibility

Every financial screen and operation is **Simulation Only**. There is no gateway,
callback, bank transfer, payment credential collection or real settlement.
`SimulatedPaymentProcessor` is a pure mock outcome boundary, without network calls.
Real provider integration requires a separate reviewed feature.

A customer explicitly generates one obligation for their customer-confirmed
completed F6 assignment. The authoritative accepted bid supplies the amount and
provider; the post supplies the customer. Assignment, accepted bid, provider,
customer, completion and source amount are revalidated under locks. Browser
amounts and arbitrary status fields are never accepted as authority.
Pending F1 catalog bookings are ineligible and display: "Payment unavailable
until service confirmation is implemented." No deposit or escrow is introduced.

All values are BDT `DECIMAL(12,2)`. `Money` parses decimal strings into integer
cents for arithmetic and formatting, rejecting floats, exponents and excessive
precision. The explicitly chosen academic platform fee is zero. Winning bids,
bookings and completed work alone do not count as paid collections or earnings.

## Checkout and state machines

The checkout/receipt shows stored identities, service, amount, unique reference,
attempt outcomes and timestamps. Separate confirmed POST actions invoke simulated
success or failure. Forms work without JavaScript and collect no card, wallet,
PIN, OTP or bank fields. Unknown input is removed from both the FormRequest and
bound request so validation cannot flash supplied credential fields.

Payment states: `pending` or `failed` can receive a new explicit attempt;
failure records an attempt and sets `failed`; success sets `paid`. Thus an
explicit successful retry can transition `failed` directly to `paid` atomically.
Refund execution moves `paid` to `partially_refunded` or `refunded`; another
partial refund may retain `partially_refunded`. Paid/refunded obligations cannot
be charged again. Cancellation is not implemented as an editable payment state.

Each checkout key is a normalized UUID, unique globally. Exact replay for the
same payment and outcome returns the stored result; reuse for another payment
or outcome is rejected. A generated unique successful-payment key allows only
one successful attempt per obligation. Failure creates no ledger balance or payout.

Customer history is owner-scoped, filterable and paginated. Attempts and journal
details are bounded and paginated; providers do not gain access to customer payments.

## Refund review and dispute integration

An owner may request a positive amount within the remaining collected balance
on `paid`/`partially_refunded` obligations. Only one unresolved request is allowed
per payment. Refunds are blocked after a processed payout: a future compensating
settlement adjustment workflow is required before such requests can be supported.

Lifecycle: `submitted -> under_review -> approved -> processed`, or
`submitted -> under_review -> rejected`. Admin review, approval/rejection and
execution are distinct confirmed actions with a required explanation and expected
current status. Approval changes no balance. Processing separately creates one
immutable simulated refund transaction, updates refund totals/payment state,
reduces the pending payout and posts a paired journal and audit atomically.
A full refund cancels the pending payout and writes `payout_status_changed`.

An optional case link must identify the same assignment and actual customer
participant, and have a resolved `manual_financial_review` outcome. F8.2 decisions
remain intact. Resolving a dispute never executes a refund or changes work history.
The customer still submits a separate request; administrators separately review,
approve and execute it. Other eligible requests may be made without a dispute.

## Payout rules

A successful collection creates one pending provider obligation, not a completed
transfer. Gross is the agreed amount; fee is zero; net is gross minus processed
refunds. Processing requires completed work, matching accepted provider, paid or
partially refunded source, positive exact net, active provider and pending payout.
Any nonterminal assignment dispute or unresolved refund holds payout processing.
Full refunds cancel the obligation. A processed payout cannot execute again or
silently fund a later refund. Providers see only their own simulated payout records.

## Ledger, audit and concurrency

Each successful operation creates two positive, equal entries with an origin FK:

| Operation | Debit | Credit |
| --- | --- | --- |
| Collection | simulated_cash | provider_payable |
| Refund | provider_payable | simulated_cash |
| Payout | provider_payable | simulated_cash |

Every entry belongs to a payment and exactly one successful payment transaction,
refund transaction or payout. Composite origin/payment foreign keys prevent
cross-payment attribution. Unique operation/account/type keys protect duplicate
legs. Failed attempts never create entries. Model-level update/delete protection
on attempts, refund transactions and journal entries prevents ordinary mutation;
there is no edit/delete route. Privileged database operators remain responsible
for access control; these are not database-wide append-only grants. Corrections
require future compensating operations, never rewriting historical rows.

Financial writes use retrying database transactions and consistent parent locking:
actor identity where needed, assignment, payment, then operation rows. F8.2 case
creation locks the same assignment. Authoritative idempotency, unresolved-refund,
processed-payout and dispute checks use **current locking reads**, avoiding stale
REPEATABLE READ snapshots after waiting for a parent lock. Concurrent refund
reservation and payout cannot both consume eligibility.

Significant admin events reuse `AdminAuditLog`: `refund_under_review`,
`refund_approved`, `refund_rejected`, `refund_processed`, `payout_recorded` and
`payout_status_changed`, with actor, target, before/after states, reason and time.
Audit failures roll back the financial mutation and ledger. Refund and payout
detail pages expose relevant decision history to administrators.

## Schema, models and migration

`2026_12_03_000004_create_simulated_finance.php` adds six tables:

| Model/table | Important relationships and constraints |
| --- | --- |
| Payment / payments | one assignment; customer/provider/accepted bid; composite trusted assignment identity; transactions, refunds, payout, journal |
| PaymentTransaction / payment_transactions | payment; unique reference and UUID; one generated successful-payment key |
| RefundRequest / refund_requests | payment/customer/optional dispute/reviewer; one generated unresolved-payment key |
| RefundTransaction / refund_transactions | payment/request/executor; unique request; composite payment/request identity |
| ProviderPayout / provider_payouts | payment/assignment/provider/admin processor; unique payment and assignment; composite source identity |
| FinancialLedgerEntry / financial_ledger_entries | payment and exactly one operation; composite operation/payment identity |

Restrictive foreign keys preserve history; checks bound positive amounts,
refund totals, zero fees, net amounts, BDT and simulated mode. SQLite gets
equivalent validation triggers where needed. Scope/status/date indexes support
queues; a composite assignment identity index supports the financial FK.
Rollback refuses removal if any finance table contains data.

The working database was backed up privately with a full SQL dump before applying
this additive migration as batch 12. SHA snapshots verified all **15 existing
application tables unchanged** afterward; no financial QA fixtures were inserted
into the working database. Backups, database contexts and screenshots remain in
ignored private storage and are never committed. Deployment: back up, inspect
the migration, run `php artisan migrate`, then `php artisan view:clear`.

## Routes, authorization and assets

Existing session authentication, active-account middleware, role middleware and
ownership policies are reused. All mutations are POST with CSRF and confirmation.
No browser-provided financial status bypasses a server transition.

| Role | Routes |
| --- | --- |
| Customer | GET `/payments`, POST `/payments/initiate`, GET `/payments/{payment}`, POST `/payments/{payment}/simulate-success`, POST `/payments/{payment}/simulate-failure` |
| Customer | GET/POST `/payments/{payment}/refund`, GET `/refunds/{refund}` |
| Provider | GET `/provider/payouts`, GET `/provider/payouts/{payout}` |
| Admin | GET `/admin/payments`, GET `/admin/payments/{payment}` |
| Admin | GET `/admin/refunds`, GET `/admin/refunds/{refund}`, POST detail suffixes `/review`, `/approve`, `/reject`, `/process` |
| Admin | GET `/admin/payouts`, GET `/admin/payouts/{payout}`, POST detail suffix `/process` |
| Admin | GET `/admin/financial-analytics` |

Policies: `PaymentPolicy`, `RefundRequestPolicy`, `ProviderPayoutPolicy`.
Customer mutation limiters have separate named buckets: initiate 20/hour,
checkout 20/hour, refund 5/hour per authenticated identity. These do not consume
F8.2 dispute submission quotas. Cross-role and unrelated-record access is blocked.

Feature controllers/services live under Payments, Refunds, AdminPayments,
AdminRefunds, AdminPayouts, ProviderPayouts and AdminFinancialAnalytics.
Scoped `payments.css` integrates through the existing frontend loader and cream/
green Blade layouts. Existing sidebars and dashboards link the new workflows.
Admin queues provide validated filters, sorting and pagination; details show
stored records and history rather than editable paid amounts.

## Financial analytics definitions

The admin overview and dedicated analytics query actual stored records:

- Gross collections: sum of successful payment transactions before refunds.
- Pending payment requests: pending obligations; failures: failed attempt count.
- Refund review queue: submitted plus under_review; approved queue excludes processed.
- Refund total: simulated refund transaction amounts only.
- Outstanding provider obligations: pending net payouts, including held obligations.
- Payout total: processed payout amounts only.
- Simulated cash/payable balance: collections minus refunds minus payouts.

Amounts aggregate in SQL into integer cents without PHP float arithmetic.
Twelve-month collection/payout counts and payment/refund state distributions
use bounded database aggregates with empty states. The journal is paginated.
None of these figures is company revenue or a real bank balance.

## Executed verification

Baseline on merged F8.2: **313 tests, 3,008 assertions passed**. Final
`composer check`: **337 tests, 3,243 assertions passed**, Blade compilation
successful and Pint passed. The 24 new finance tests cover ownership, role/CSRF,
trusted sources, credentials not flashed, independent throttling, exact cents,
retry/idempotency, refund lifecycle and amounts, full cancellation audit, holds,
duplicate processing, linked dispute preservation, balanced journal, historical
immutability, cross-origin FK rejection and rollback on audit/ledger failure.
Existing F1-F8.2 regression tests remain included. Test databases are isolated.
Requested targeted runs also passed: `--filter=Payment` **14 tests / 122 assertions**;
`--filter=Refund` **9 tests / 66 assertions**. Feature/browser JavaScript syntax
checks passed. Compiled views were cleared after verification.

`tools/payments-qa.php` provides guarded isolated MariaDB schema/migration QA,
original-data snapshots, concurrent workers and private test accounts. Real
concurrency verification passed: competing successful charges; duplicate refund
execution; duplicate payout processing; and simultaneous refund reservation versus
payout (exactly one succeeds). A stale-snapshot issue discovered by the last race
was fixed with current locking reads and the fresh scenarios passed again.

`tests/Browser/payments.cjs` passed actual Chrome flows: F3-F6 assignment completion,
failed attempt, success without JavaScript, idempotent replay, repeat-charge block,
F8.2 manual-financial-review decision, separate linked refund request, review and
approval with no execution, payout hold, separate 100.25 refund, over-refund block,
850.00 payout from 950.25 gross, duplicate blocks and member privacy. All 14 checked
financial pages passed at 1440, 1024, 768, 390 and 320 pixels with no horizontal
overflow or JavaScript/asset errors. Desktop analytics and mobile receipt were
also visually inspected. Isolated database verification confirmed balanced
journals and preserved source/work/case history; working-data verification passed.
`route:list` and `migrate:status` passed after applying the migration (126 routes).

Reproduce with `composer check`, `php artisan test --filter=Payment`,
`php artisan test --filter=Refund`; inspect the guarded QA helper before running
its init/race/exposure-race/server/browser modes against a fresh isolated database.
Browser tests mutate their QA fixture and require fresh initialization for reruns.

## Limits and review

No live gateway/webhooks, real settlement, tax calculation, chargebacks, payment
cancellation, post-payout refund adjustments or manual amount editing is provided.
The zero-fee model and BDT are deliberately fixed for this academic simulation.
Linked dispute outcomes are recommendations, not executable financial authority.
Historical immutability is enforced through ordinary application operations,
not against privileged direct SQL. Human review and merge remain separate steps.

Review eligibility, composite constraints, current-read locking, exact-cent
arithmetic, approval/execution separation and simulation wording. The feature
branch is to be pushed without force and a PR opened to `develop`, with teammate
review and successful Actions required before any separately authorized merge.

## Source manifest

Modified existing files:

- `README.md`
- `app/Features/AdminDashboard/AdminAuditController.php`
- `app/Features/AdminDashboard/AdminDashboardController.php`
- `app/Models/TaskAssignment.php`
- `app/Providers/AppServiceProvider.php`
- `config/frontend.php`
- `docs/ARCHITECTURE.md`
- `docs/DATABASE_DESIGN.md`
- `docs/FEATURE_ROADMAP.md`
- `docs/FILE_GUIDE.md`
- `docs/GITHUB_BRANCHING_PLAN.md`
- `resources/views/components/sidebar.blade.php`
- `resources/views/features/admin-dashboard/audit.blade.php`
- `resources/views/features/admin-dashboard/index.blade.php`
- `resources/views/features/booking/show.blade.php`
- `resources/views/features/dashboard/index.blade.php`
- `resources/views/features/provider/dashboard.blade.php`
- `resources/views/features/task-assignment/customer-show.blade.php`
- `resources/views/layouts/admin.blade.php`
- `resources/views/layouts/provider.blade.php`
- `routes/web.php`

Created files:

- `app/Features/AdminFinancialAnalytics/AdminFinancialController.php`
- `app/Features/AdminFinancialAnalytics/FinancialAnalytics.php`
- `app/Features/AdminPayments/AdminPaymentController.php`
- `app/Features/AdminPayouts/AdminPayoutController.php`
- `app/Features/AdminPayouts/PayoutService.php`
- `app/Features/AdminRefunds/AdminRefundController.php`
- `app/Features/Payments/CheckoutRequest.php`
- `app/Features/Payments/FinanceLocks.php`
- `app/Features/Payments/FinanceView.php`
- `app/Features/Payments/FinancialRequest.php`
- `app/Features/Payments/InitiatePaymentRequest.php`
- `app/Features/Payments/LedgerService.php`
- `app/Features/Payments/Money.php`
- `app/Features/Payments/PaymentController.php`
- `app/Features/Payments/PaymentService.php`
- `app/Features/Payments/SimulatedPaymentProcessor.php`
- `app/Features/ProviderPayouts/ProviderPayoutController.php`
- `app/Features/Refunds/FinancialDecisionRequest.php`
- `app/Features/Refunds/RefundController.php`
- `app/Features/Refunds/RefundService.php`
- `app/Features/Refunds/StoreRefundRequest.php`
- `app/Models/AppendOnlyFinancialRecord.php`
- `app/Models/FinancialLedgerEntry.php`
- `app/Models/Payment.php`
- `app/Models/PaymentTransaction.php`
- `app/Models/ProviderPayout.php`
- `app/Models/RefundRequest.php`
- `app/Models/RefundTransaction.php`
- `app/Policies/PaymentPolicy.php`
- `app/Policies/ProviderPayoutPolicy.php`
- `app/Policies/RefundRequestPolicy.php`
- `database/migrations/2026_12_03_000004_create_simulated_finance.php`
- `docs/PAYMENTS.md`
- `public/assets/css/features/payments/payments.css`
- `resources/views/features/admin-financial-analytics/index.blade.php`
- `resources/views/features/admin-payments/index.blade.php`
- `resources/views/features/admin-payments/show.blade.php`
- `resources/views/features/admin-payouts/index.blade.php`
- `resources/views/features/admin-payouts/show.blade.php`
- `resources/views/features/admin-refunds/index.blade.php`
- `resources/views/features/admin-refunds/show.blade.php`
- `resources/views/features/payments/detail.blade.php`
- `resources/views/features/payments/index.blade.php`
- `resources/views/features/payments/ledger.blade.php`
- `resources/views/features/payments/metrics.blade.php`
- `resources/views/features/payments/notice.blade.php`
- `resources/views/features/payments/show.blade.php`
- `resources/views/features/payments/table.blade.php`
- `resources/views/features/provider-payouts/detail.blade.php`
- `resources/views/features/provider-payouts/index.blade.php`
- `resources/views/features/provider-payouts/show.blade.php`
- `resources/views/features/refunds/create.blade.php`
- `resources/views/features/refunds/detail.blade.php`
- `resources/views/features/refunds/show.blade.php`
- `tests/Browser/payments.cjs`
- `tests/Feature/Payments/FinanceFixtures.php`
- `tests/Feature/Payments/FinancialIntegrityTest.php`
- `tests/Feature/Payments/PaymentTest.php`
- `tests/Feature/ProviderPayouts/PayoutTest.php`
- `tests/Feature/Refunds/RefundTest.php`
- `tools/payments-qa.php`
