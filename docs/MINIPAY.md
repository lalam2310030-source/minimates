# F8.3.1 payment upgrade

## Repository audit and dependency

Starting branch: `feature/admin-payments`, clean at
`7cf75ab3452d50df1b026e243306c23343605c41` (F8.3). Confirmed remote:
`https://github.com/lalam2310030-source/minimates.git`.
Integration base `develop` was `b70ac16ef4dd9fa2cda303bf31e0cc4a8fe9e364`.
F8.3 PR #15 remained open with requested teammate review and no approval. This
upgrade therefore uses explicitly stacked `feature/minipay-payment-upgrade`
from the F8.3 commit. PR target is `develop`; until #15 merges, it includes that
prerequisite commit. Review the upgrade against `feature/admin-payments`.
Do not merge past the pending dependency review. No protected branch, history
or unrelated work was overwritten. Starting working tree was clean.

Baseline: **337 tests / 3,243 assertions passed**, route and migration status
recorded. Existing F1-F8.3 routes, authentication, active-account middleware,
policies, financial models/tables, refund/payout holds, ledger and admin audit
were inspected and reused. All six F8.3 finance tables existed in MySQL.
No competing payment representation or duplicate My Tasks module was created.
Separate databases exist solely for isolated migration/concurrency/browser QA.

Confirmed gaps: completed assignment details always offered checkout, including
after payment; checkout had no method selector; independent cash statements,
offers and configurable commission did not exist. F8.3 intentionally had zero
fees. My Bidding Posts and proposal/assignment/progress routes already existed.

## Simulation boundary and customer flow

Exactly four top-level options: **Cash, Digital Payment, Card, MiniPay**.
Method is independent of `payment_mode=simulated`. There is no gateway, real
callback, card number/CVV/expiry, PIN/OTP, bank credential, deposit, withdrawal,
user transfer or stored-value wallet. MiniPay is simulated branded checkout.
All financial pages retain Simulation Only wording. Cash positions are claimed
participant statements, never independent verification of physical cash.

My Bidding Posts -> Received Proposals -> F4 selection -> F5 acknowledgement ->
F6 work/completion submission -> customer completion confirmation -> **Pay Now**
-> method-specific confirmation -> Payment History / Receipt.
The entry appears on completed assignment details, original task, accepted
selection and customer progress. Earlier states do not show Pay Now. Paid/refunded
records show View Receipt; pending cash shows Awaiting Cash Confirmation and
the required next action. Unresolved refunds show their actual queue state.

`PaymentService::initiate` locks customer/assignment and reuses one obligation.
Accepted bid amount/provider, post owner and customer completion are authoritative.
Agreed policy/rate is revalidated against the accepted proposal and assignment.
No browser identity/status/amount/commission/discount override is trusted.
Demo catalog bookings remain ineligible. Nothing is hardcoded to an example task.

Native radio cards and a GET review form calculate offer previews; JavaScript
submits the form when method changes. Everything still works without JavaScript.
Preview reserves no usage; submission recalculates under locks. Failed attempts
retain the chosen method/code for retry. Digital/Card/MiniPay share the existing
pure mock processor. Unknown methods are rejected. Existing explicit simulation
routes remain compatible: omitted method defaults to Digital Payment for older
internal clients; the actual checkout always sends its selected method.

Normalized UUID replay requires identical payment/method/outcome/offer code and
returns the stored attempt. Changing method/code cannot reuse the key. The
generated unique success key prevents successful double payment across methods.
Attempt rows preserve method, amount, offer and discount, including failures.
Failure consumes no offer, ledger balance or payout. History adds method filters
and distinguishes gross from payable.

## Commission agreements

Fallback: explicitly documented **10% demonstration provider-side commission**.
`platform_commission_settings` is append-only: basis points, creation/effective
time, actor and reason. Admin creates a version with expected current version,
confirmation and audit. Accepted rate range is 0-100%, two decimal places.

New proposal forms disclose the current rate and require its policy ID over HTTP.
Stale form versions are rejected. F3 snapshots server policy/rate on the bid; F4
copies agreed terms to the assignment. Checkout uses that agreement, never the
latest admin setting. Existing proposals/assignments retain their original zero
fee. Changing settings never retroactively changes prior agreements or payments.

Gross G; commission C = round-half-up(G * basis-points / 10,000); provider net
N = G - C. Money uses exact decimal strings and integer paisa. Payment policy,
rate, amount and agreed net are immutable through ordinary model updates.
After success, method/payable/discount/offer/success timestamp are immutable too.
Provider Earnings shows only owned completed jobs, including unpaid agreements,
then stored method/status, fee/net/reversals, payout/settlement and cash commission.
Unpaid work is never recognized as collected commission.

## Offers

Admin creates offers **inactive**, then separately activates/deactivates with
reason, confirmation, expected version and transactional audit. Only inactive,
future, unused terms can be edited; create a new offer for published/current/past
or redeemed changes. No permanent demo codes are seeded. QA offers are isolated.

Supports fixed BDT/percentage, maximum discount, minimum gross order, start/end
window, Digital/Card/MiniPay restriction, first eligible successful payment,
global cap and per-customer cap. Codes normalize uppercase; one platform-funded
offer per obligation. Usage is recorded only on success. Previous success or cash
acknowledgement counts for first use even after refund; refunds do not restore use.
Cash has no offers. Discount is capped below gross to retain BDT 0.01 payable;
free checkout is outside scope. Eligibility is never delegated to JavaScript.

Provider net is unchanged by a customer offer. Example: gross 12,000, commission
1,200, provider net 10,800, discount 600, customer payable 11,400. Commission less
promotion cost is 600 before other expenses. If an offer exceeds retained
commission, provider entitlement remains intact but **payout is held for subsidy
funding reconciliation**. No imaginary funding or negative platform cash is
created. A separate subsidy funding workflow remains future work.

Customer locks serialize first-use/customer cap; offer locks serialize global cap.
Authoritative counts use current locking reads after waiting, avoiding stale
REPEATABLE READ snapshots. Unique payment/attempt redemptions and composite
source/customer FKs provide additional protection.

## Cash and separate commission settlement

Cash arrangement sets `pending_cash_confirmation`, not paid. Actual customer and
assigned provider independently submit acknowledged/disputed positions with
actor/time/UUID. Neither can speak for the other. One immutable statement per
party/scope; identical replay is safe. Two acknowledged positions create one
`cash_acknowledged` record. MiniMates receives no service funds and creates no
provider payout. Commission becomes a receivable, not a collected balance.

Missing/conflicting positions remain pending. Admin can record an investigated,
reasoned reconciliation preserving the original statements. That records an
outcome, not independently verified cash. Cash Monitoring exposes both histories.

A separate confirmed/reasoned **simulated commission settlement** records only
outstanding commission. It requires active provider, matching state, no unresolved
refund/open dispute and no prior settlement. Unique immutable settlement, journal
and audit commit atomically. It does not collect real money. Later refunds are
blocked until a future compensating adjustment workflow exists.

## Refund and payout reconciliation

Reuse F8.3 RefundService: submitted -> under_review -> approved -> processed,
or rejection. Approval changes no balances. Refundable amount is actual customer
payable minus processed refunds, never undiscounted gross. One unresolved request
is allowed. Processed payout/commission settlement blocks later refunds; unresolved
refunds/open disputes hold settlement. Suspended providers cannot settle.

Cumulative customer refund R reverses round(G * R / P) gross, where P is original
customer payable. Commission reversal is round(C * reversed-gross / G); provider
reversal is reversed gross minus reversed commission; promotion reversal is
reversed gross minus R. Each refund stores the delta from prior cumulative totals.
This order keeps provider/commission reversals monotone for one-paisa refunds,
avoids penny drift and multiplication overflow, and fully reverses C/N/discount
at full refund. Integer long division supports maximum values. Pending payout
decreases by provider reversal; zero net cancels it with audit.

Cash refund requires approved manual cash-return arrangement plus both independent
participant return statements, or an investigated admin reconciliation. Statements
and reconciliation do not execute the refund: admin separately records processing.
Transaction kind is `cash_return_acknowledged`, not electronic refund. Only
outstanding commission is journal-adjusted; no platform cash transfer/payout.

Existing F8.2 manual_financial_review case links remain source/owner-checked.
Dispute decision, refund request, approval and execution remain separate records.
No decision fabricates financial transfers or alters work history.

## Ledger and reporting

Positive amounts with explicit debit/credit direction; zero legs omitted. Every
operation balances and keeps its payment/origin FK.

| Operation | Debits | Credits |
| --- | --- | --- |
| Electronic success | simulated_cash = payable; promotion_expense = discount | provider_payable = agreed net; commission_income = commission |
| Electronic refund | provider_payable = provider reversal; commission_income = commission reversal | simulated_cash = customer refund; promotion_expense = promotion reversal |
| Electronic payout | provider_payable = remaining net | simulated_cash = remaining net |
| Claimed cash acknowledgement | commission_receivable = commission | commission_income = commission |
| Claimed cash return | commission_income = reversal | commission_receivable = reversal |
| Simulated commission settlement | simulated_cash = outstanding commission | commission_receivable = outstanding commission |

Legacy two-leg journals are unchanged. Attempts, refund transactions, journal,
policy versions, redemptions, cash statements/reconciliations and settlements are
append-only through normal models. No erase-history endpoint exists. Privileged
direct SQL still requires operational controls.

Metrics distinguish electronic collections/refunds, claimed direct cash/returns,
recognized and simulated collected commission, receivables, settlements, promotion
cost and provider obligations. Simulated platform cash = electronic collections +
commission settlements - electronic refunds - payouts; direct cash sales excluded.
Monthly electronic/cash charts and method/state distributions use stored data.
No metric claims actual bank funds or production company revenue.

Significant admin audit events commit with the mutation. Offer events also store
before/after configuration. Existing refund/payout audit names are retained;
new events cover policy creation, offers, cash reconciliation and commission
settlement. A journal/audit failure rolls back associated state/redemptions.

## Schema and migration safety

Additive migration: `2026_12_03_000005_upgrade_payment_methods.php`.
New tables: platform_commission_settings, payment_offers,
payment_offer_redemptions, cash_payment_confirmations, cash_reconciliations,
commission_settlements. Extend bids/assignments with policies; payments with
method/pricing/reversals; attempts with method/offer; refunds with processing
kind/allocation; journal accounts/origin with commission settlement composite FK.

Existing IDs, references, prices, original timestamps, attempts, refunds and
journal remain unchanged. Historical method/commission/offer stay nullable,
not fabricated. Existing zero-fee partially refunded payments derive prior
provider reduction from actual refunds, allowing further legitimate refunds
without rewriting history. Checks bound positive amounts, rates, offers and
snapshot equations and retain exactly one journal origin. Original positive
payment checks are explicitly restored after SQLite table reconstruction.
MariaDB/MySQL CHECK removal syntax is selected appropriately. Offer DATETIME
avoids implicit TIMESTAMP defaults and unnecessary 2038 limits.

Destructive rollback is disabled: preserve/review backup or use a forward
migration. Deployment: full private SQL backup, inspect, `php artisan migrate`,
`php artisan view:clear`. Never migrate:fresh/db:wipe working data. QA hashes
original columns in all 21 existing tables across migration. Private SQL, logs,
passwords, context and screenshots are ignored and excluded from Git.

## Added routes, services and security

Existing F8.3 routes/names remain. New routes use current conventions:

| Role | Routes |
| --- | --- |
| Customer | POST `/payments/{payment}/cash-arrangement` |
| Actual customer/provider | POST `/payments/{payment}/cash-confirmation`, `/refunds/{refund}/cash-confirmation` |
| Provider | GET `/provider/earnings`, `/provider/earnings/{payment}` |
| Admin | GET `/admin/minipay`, `/admin/minipay/offers`, `/admin/commission`, `/admin/cash-payments`, `/admin/commission-settlements` |
| Admin | PATCH `/admin/commission`; POST `/admin/minipay/offers`; PATCH `/admin/minipay/offers/{offer}`; POST offer `/activate` or `/deactivate` |
| Admin | POST `/admin/cash-payments/{payment}/reconcile`, `/admin/refunds/{refund}/cash-reconcile`, `/admin/commission-settlements/{payment}` |

PaymentMethods/CashService handles cash positions/reconciliation/settlement;
PaymentOffers/OfferService validates current quotes; AdminCommission handles
versioned settings/offer administration; ProviderEarnings is owner-scoped.
Existing PaymentService, RefundService and PayoutService remain authoritative.
SettlementMath centralizes exact pricing/reversal and legacy handling.

Every mutation uses POST/PATCH, authentication, persisted active-account checks,
role/ownership checks, CSRF, confirmation and whitelisted validation. Existing
Payment/Refund/Payout policies are reused, with explicit participant ownership for
cash/provider earnings. No provider rate editing. Cash gets an independent
20/hour identity limiter; existing init/checkout/refund quotas remain separate.
Expected versions/statuses reject stale changes; transactions/current locks protect
obligations, offers, case holds and exposure. Credential fields cannot be flashed.

## Executed QA and remaining review

Tests cover Pay Now states, all four methods, privacy/roles/CSRF/suspension,
failure/replay/cross-method exclusion, trusted pricing, all offer eligibility/cap
types, future editing, commission agreement preservation, cash conflict/return,
separate settlements, discounted partial/full refunds, extreme/tiny arithmetic,
legacy partial refunds, subsidy holds, constraints and rollback. F1-F8.3 regressions
remain included. Exact final results are recorded in the delivery report.

`tools/minipay-qa.php init` migrates isolated MariaDB to F8.3, creates a historical
partially refunded payment/attempt/refund/payout/journal, applies the upgrade and
verifies all original values across 21 tables. Unknown fields stay unknown; a
further legitimate legacy refund is verified. `race` checks cross-customer global
offer cap, cash/card competition, simultaneous cash acknowledgements, duplicate
commission settlement/refund/payout, and refund-reservation/payout exclusion.

`tests/Browser/minipay.cjs` passed Chrome F5-F6/Pay Now, exactly four cards, dynamic
quote, MiniPay failure/retry and no-JavaScript success, replay/duplicate blocks,
Digital/Card persistence, cash participant privacy/acknowledgements, discounted
over-refund block, separate approval/refund/net payout, cash-return statements,
separate commission settlement, old rate after new settings, offers and dashboards.
Checkout plus 19 pages passed at 1440/1024/768/390/320 widths without overflow or
JS/asset errors. Visual inspection found low contrast in the existing dark provider
theme's notice; scoped colors were corrected and the browser flow rerun.

Reproduce with composer check; Payment/MiniPay/Offer/Refund test filters; Node
syntax checks; route:list and migrate:status. QA init creates a new random DB and
refuses an existing context; preserve it before reruns. Browser/race fixtures
mutate and require fresh init. Use `serve` on 8102 and Chrome CDP 9352.

Limits: no live processing/certification/compliance claims, taxes, chargebacks,
deposits/withdrawals, verified cash, post-settlement refund adjustments or subsidy
funding workflow. Unfunded subsidy payouts are explicitly held. Human review,
required approvals and dependency PR #15 remain separate from automated checks;
leave the upgrade PR open while those are pending. `main` remains unchanged.

## Final local verification results

| Executed command | Actual result |
| --- | --- |
| Baseline php artisan test | 337 passed / 3,243 assertions |
| composer check | 368 passed / 3,541 assertions; strict Composer/project checks, Blade and Pint passed |
| php artisan test --filter=Payment | 45 passed / 381 assertions |
| php artisan test --filter=MiniPay | 31 passed / 259 assertions |
| php artisan test --filter=Offer | 14 passed / 82 assertions |
| php artisan test --filter=Refund | 14 passed / 119 assertions |
| Feature/browser Node syntax | Passed |
| route:list | Passed, 144 routes |
| migrate:status | Upgrade applied as batch 13 |
| Isolated MariaDB migration/races | Passed; legacy partial refund continuation passed |
| Fresh Chrome workflow/responsiveness | Passed; checkout plus 19 pages, five widths |
| Isolated database verify | All four methods persisted, cash without payout, balanced journals |
| Working backup/migration/verify | Full private SQL backup; original values in 21 tables unchanged |

The final Chrome run used the final schema and code. Desktop checkout and mobile
provider notice were visually inspected. Compiled views were cleared after checks.
No real credentials, private evidence or database artifacts are committed.

## Source manifest

Modified existing files:

- `README.md`
- `app/Features/AdminDashboard/AdminAuditController.php`
- `app/Features/AdminFinancialAnalytics/AdminFinancialController.php`
- `app/Features/AdminFinancialAnalytics/FinancialAnalytics.php`
- `app/Features/AdminManagement/ManagementService.php`
- `app/Features/AdminPayments/AdminPaymentController.php`
- `app/Features/AdminPayouts/PayoutService.php`
- `app/Features/BidAcceptance/BidAcceptanceService.php`
- `app/Features/Payments/CheckoutRequest.php`
- `app/Features/Payments/FinanceLocks.php`
- `app/Features/Payments/LedgerService.php`
- `app/Features/Payments/PaymentController.php`
- `app/Features/Payments/PaymentService.php`
- `app/Features/ProviderBidding/BidService.php`
- `app/Features/ProviderBidding/StoreBidRequest.php`
- `app/Features/Refunds/FinancialDecisionRequest.php`
- `app/Features/Refunds/RefundService.php`
- `app/Models/Payment.php`
- `app/Providers/AppServiceProvider.php`
- `config/frontend.php`
- `docs/ARCHITECTURE.md`
- `docs/DATABASE_DESIGN.md`
- `docs/FEATURE_ROADMAP.md`
- `docs/FILE_GUIDE.md`
- `docs/GITHUB_BRANCHING_PLAN.md`
- `docs/PAYMENTS.md`
- `public/assets/css/features/payments/payments.css`
- `resources/views/features/admin-dashboard/audit.blade.php`
- `resources/views/features/admin-dashboard/filters.blade.php`
- `resources/views/features/admin-payments/index.blade.php`
- `resources/views/features/admin-payments/show.blade.php`
- `resources/views/features/admin-refunds/show.blade.php`
- `resources/views/features/bid-acceptance/show.blade.php`
- `resources/views/features/bidding-posts/show.blade.php`
- `resources/views/features/payments/detail.blade.php`
- `resources/views/features/payments/index.blade.php`
- `resources/views/features/payments/metrics.blade.php`
- `resources/views/features/payments/show.blade.php`
- `resources/views/features/payments/table.blade.php`
- `resources/views/features/provider-bidding/create.blade.php`
- `resources/views/features/provider-bidding/show.blade.php`
- `resources/views/features/refunds/detail.blade.php`
- `resources/views/features/refunds/show.blade.php`
- `resources/views/features/task-assignment/customer-show.blade.php`
- `resources/views/features/task-progress/show.blade.php`
- `resources/views/layouts/admin.blade.php`
- `resources/views/layouts/provider.blade.php`
- `routes/web.php`
- `tests/Feature/BidAcceptance/BidAcceptanceTest.php`
- `tests/Feature/Payments/FinancialIntegrityTest.php`
- `tests/Feature/ProviderBidding/ProviderBiddingTest.php`

Created files:

- `app/Features/AdminCommission/AdminFinanceController.php`
- `app/Features/AdminCommission/FinanceConfigRequest.php`
- `app/Features/AdminCommission/FinanceConfigService.php`
- `app/Features/PaymentMethods/CashController.php`
- `app/Features/PaymentMethods/CashRequest.php`
- `app/Features/PaymentMethods/CashService.php`
- `app/Features/PaymentOffers/OfferService.php`
- `app/Features/Payments/SettlementMath.php`
- `app/Features/ProviderEarnings/EarningsController.php`
- `app/Models/CashPaymentConfirmation.php`
- `app/Models/CashReconciliation.php`
- `app/Models/CommissionSettlement.php`
- `app/Models/PaymentOffer.php`
- `app/Models/PaymentOfferRedemption.php`
- `app/Models/PlatformCommissionSetting.php`
- `database/migrations/2026_12_03_000005_upgrade_payment_methods.php`
- `docs/MINIPAY.md`
- `public/assets/js/features/payments/payments.js`
- `resources/views/features/admin-finance/index.blade.php`
- `resources/views/features/admin-finance/offer-form.blade.php`
- `resources/views/features/payments/breakdown.blade.php`
- `resources/views/features/payments/cash-position.blade.php`
- `resources/views/features/payments/method-filter.blade.php`
- `resources/views/features/payments/method-icon.blade.php`
- `resources/views/features/payments/pay-now.blade.php`
- `resources/views/features/provider-earnings/index.blade.php`
- `resources/views/features/provider-earnings/show.blade.php`
- `tests/Browser/minipay.cjs`
- `tests/Feature/Payments/MiniPayPaymentTest.php`
- `tools/minipay-qa.php`

## Cash confirmation discoverability and review follow-up

Provider dashboard now has a prominent cash confirmation queue. Admin cash
monitoring has independent statement filters, automatic service-case review for
disputed claims and historical reconciliation decisions. See
[repair workflow and verification](CASH_CONFIRMATIONS.md).
