# F8.3.2 mandatory provider commission and final settlement

## Architecture audit and branch dependency

The implementation extends F4 accepted bids, F5 assignments, F6 customer-confirmed
completion and F8.3/F8.3.1 finance. It does not replace their lifecycle or payment
tables. The existing branch was already `feature/mandatory-provider-commission`
with uncommitted F8.3.2 implementation; that work was preserved and completed.
Its original HEAD/base is `666159bc73e54bf0d48bb05c07625e6571f93951`.

At audit, `origin/develop` was `b70ac16ef4dd9fa2cda303bf31e0cc4a8fe9e364`.
F8.3 PR [#15](https://github.com/lalam2310030-source/minimates/pull/15)
and F8.3.1 PR [#16](https://github.com/lalam2310030-source/minimates/pull/16)
were open, CI successful, with teammate review requested from `asifrahman389`.
This feature is explicitly stacked on #16. Merge those prerequisites in order
after review before merging this feature into `develop`. Until then the
develop-targeted diff includes their commits. No main change or force push.

Existing financial architecture:

- Bid submission snapshots a versioned `PlatformCommissionSetting`; acceptance
  copies it to the assignment. Legacy unknown agreements retain zero commission.
- `PaymentService` derives customer obligations from the accepted bid; customer
  checkout retains Cash, Digital Payment, Card and MiniPay.
- Electronic simulation posts commission income and the provider's net payable
  through `LedgerService`. Payout is a separate authorized admin operation.
- Cash uses independent statements or documented reconciliation. Customer cash
  does not create platform service funds or an ordinary provider payout. It posts
  commission income and a commission receivable. The existing separately audited
  admin commission simulator remains supported and is never actual-money receipt.
- Refunds use separate request, review, approval and execution. Disputes use the
  existing F8.2 service case workflow. Neither automatically executes a refund.
- Session authentication, active-account middleware, role groups, policies,
  FormRequests, CSRF and finance transaction retry behavior are reused.

## Authoritative terms and single charge

One `provider_commission_obligations` row per assignment snapshots provider,
customer, accepted bid, policy, gross amount, rate in basis points, fee and net.
It is created transactionally when the customer confirms completion, even before
the customer opens checkout. `commissions:sync` assesses older completed work
from its stored agreement and reconciles only existing financial evidence.
It does not invent historical payments or use today's policy for old agreements.

Amounts use integer minor units through `Money`/`SettlementMath`, persisted as
DECIMAL. A BDT 12,000 bid with a stored 1,000 basis point rate has BDT 1,200
commission and BDT 10,800 provider net. The global rate is configurable; this
feature adds no new default rate. Browser amounts/statuses are discarded.

| Customer method | Commission mechanism | Provider payout | Separate provider fee |
| --- | --- | --- | --- |
| Cash, acknowledged/reconciled | Outstanding receivable until verified simulator settlement | No platform payout; provider received cash directly | Digital or Card simulation only |
| Digital, Card, MiniPay | Existing electronic withholding, verified against net payout and journal | Separate simulated net payout | Never charged again |
| Legacy zero fee / fully reversed fee | No remaining fee to collect | Existing payout/refund eligibility still applies | None |

Unknown or inconsistent pre-existing withholding/settlement is held for
reconciliation rather than prompting another payment. Unique payment and
settlement constraints prevent competing provider/admin simulations from
collecting the same receivable twice. Successful customer history and payouts
are preserved. Platform-funded offers retain the original provider entitlement;
unfunded subsidy continues to hold final payout and financial closure.

## State machine and closure checks

F6 remains `assigned -> acknowledged -> in_progress -> completion_submitted ->
completed`, with its existing correction transitions and history. Commission
operations never update `completed_at`, F6 status, version or work history.

| Commission state | Entry / permitted next transitions |
| --- | --- |
| `not_due` | Agreed zero fee or fully authorized reversal; no provider charge |
| `due` | Customer confirmed work with outstanding fee; may enter pending, hold or become paid through recorded withholding/admin simulation |
| `payment_pending` | Initiated attempt only; becomes paid on simulator success, failed on simulator failure, or cancelled/held if eligibility changes |
| `failed` | Fee remains due; new attempt may enter pending after holds clear |
| `on_hold` | Open case, financial referral or inconsistent source; re-evaluate from evidence when resolved, never force paid |
| `paid` | Verified separate simulation or backed withholding; retains its successful history during later disputes; authorized pre-payout electronic refunds may reduce settled amount with ledger reversals |

Financial state is independent:

- `awaiting_commission`: customer-confirmed work still owes required commission.
- `open`: commission satisfied, but customer payment or provider payout still due.
- `financially_closed`: intact completed assignment, successful matching customer
  transaction, confirmed cash where applicable, satisfied commission, no financial
  holds, sufficient subsidy and verified completed payout where required.
- `reconciliation_required`: financial holds or inconsistent evidence. A later
  dispute can reopen a previously closed record into this state. `first_closed_at`
  is immutable; `last_reopened_at` and append-only history show what happened.

Only `financially_closed` displays **100% Finished**. All relevant customer and
provider screens continue to display physical work as completed. Customers keep
access to work, receipts, history and disputes regardless of the provider's fee.

## Provider checkout and verification

The assigned active provider can open commission history, inspect the breakdown
and initiate Digital Payment or Card. Cash/MiniPay are rejected server-side and
absent from the provider checkout. No credentials, raw card number, CVV, wallet
PIN, OTP or banking input is requested or flashed back on validation failure.

Initiation stores a UUID-keyed pending attempt and changes no balance. A separate
explicit academic simulator action calls the server mock processor and records
success/failure. A successful result atomically records the final attempt,
`CommissionSettlement`, paired existing ledger entries, obligation and closure
history. Failure records its attempt and leaves the full outstanding amount due.
Retries use a new attempt; replay of the same successful result is idempotent.

The entire implementation is **Simulation Only**. A provider can deliberately
select the simulator outcome; it is not a gateway callback or proof of a bank
transfer. There is no actual-money wallet or live received-money balance. A future
gateway requires independently verified server results, account/currency/amount/
reference checks, idempotent callbacks and reconciliation before actual receipts.

## Concurrency, database and audit

Additive migration: `2026_12_03_000006_create_provider_commission_settlement.php`.
It creates obligations, provider attempts and `commission_obligation_history`;
extends existing `commission_settlements` to identify provider operations and
retains historical admin operations. It reuses `financial_ledger_entries`.

Restrictive/composite foreign keys bind assignment/bid/provider, payment identity,
obligation/provider and attempt/settlement. Unique assignment obligations,
idempotency keys, generated single-pending/single-success keys and unique
settlements provide database safeguards. Decimal checks prevent invalid net,
over-settlement and unqualified closure. Destructive rollback is deliberately
disabled. Historical executed migrations are unchanged.

Financial writers serialize through assignment -> payment -> financial operation
and case locks, with provider identity locked first for provider/admin settlement.
Current locking reads avoid stale snapshot decisions. Ledger/history failure
rolls back the entire successful operation. Attempts and agreement snapshots are
immutable through ordinary model updates; history has no ordinary edit/delete
endpoint. Privileged direct SQL remains outside model-level guarantees.

## Refund and dispute policy

Open cases hold separate commission collection, payout and closure. Resolving a
case with `manual_financial_review` also retains the hold until a separately linked
refund decision is processed or rejected; resolving the service investigation is
not itself a financial decision. That policy is shared by provider settlement,
admin cash commission simulation and payout eligibility.

Existing unresolved refunds hold settlement and cancel an unverified pending
attempt. Before separate cash commission settlement or electronic payout, an
authorized refund execution posts traceable commission/provider/promotion
adjustments. A retry uses the reduced outstanding balance. Electronic withholding
is reduced through debit adjustment entries, never a second provider fee.

Already settled cash commission and processed provider payouts continue to block
automated refunds: the existing system has no post-settlement compensating credit
workflow. Customers can still open disputes; they reopen financial reconciliation
without erasing payment/closure history. A financial referral in that situation
stays held for a future authorized adjustment workflow. No automatic commission
refund, edited successful transaction or invented credit is introduced.

## Routes and UI

Provider GET routes: `/provider/commissions`, `/{obligation}`, `/{obligation}/checkout`,
`/{obligation}/receipt`, `/{obligation}/attempts/{attempt}` (under the same prefix).
POST routes: `/{obligation}/initiate` and
`/{obligation}/attempts/{attempt}/simulate-success|simulate-failure`.
They use auth, active-account/provider enforcement, policy ownership and a
dedicated throttle. All mutations use CSRF-protected POST forms and work without JS.

Admin GET routes: `/admin/commissions`, `/admin/commissions/{obligation}`,
`/admin/commission-wallet`, `/admin/unsettled-assignments`. Existing auth/admin
middleware applies. SQL aggregates show assessed, reversed, outstanding, pending,
separate simulated receipt, withheld commission, failed attempts and closed/open
assignments. Lists/history paginate and support validated filters. The wallet
explicitly states that live processing is unavailable.

Provider dashboard, assignments, earnings and navigation expose due commission,
checkout/history, receipts and financial closure. Customer dashboard, bidding
posts and shared assignment progress expose completed work and pending settlement.
Feature CSS extends the existing member design and responsive admin layout.

## Deployment and validation

Back up the working database before applying any migration:

```powershell
php tools/backup-database.php
php artisan migrate
php artisan commissions:sync
php artisan view:clear
php artisan route:list
php artisan migrate:status
php artisan test --filter=Commission
composer check
```

On this verification run the working XAMPP MariaDB on port 3306 listened but never
finished its handshake/startup. Working `migrate:status` attempts were stopped;
no working migration, sync or new backup is claimed. The server was not repaired
or its data replaced. Any earlier private QA artifacts were retained.

A fresh isolated MariaDB 10.4 instance on port 3307 was initialized outside the
project. QA used an empty bootstrap database and a random `minimates_f832_qa_*`
database, with `COMMISSION_QA_RUN=commission-qa-current` storing private context,
credentials and screenshots under ignored storage. Never point destructive tests
or seeded QA at the working database. The QA tool rejects an unverified database
name and preserves original-table digests. In this run its "working data unchanged"
message refers to the isolated bootstrap, not the unresponsive working database.

Verified in this run:

- Baseline `php artisan test --compact`: 404 passed, 3,913 assertions.
- Focused `php artisan test --filter=Commission`: 31 passed, 296 assertions,
  including financial-referral tests, processor-result authorization and related
  MiniPay tests.
- Final `composer check`: **407 passed, 3,935 assertions**, strict Composer
  validation, 267 PHP files/assets, Blade compilation and Pint all passed.
- All feature JavaScript and `tests/Browser/commission.cjs` passed `node --check`;
  staged diff whitespace checks passed.
- Isolated full migration and `migrate:status`: all 15 migrations applied.
- `php tools/commission-qa.php init`: populated F8.3.1 upgrade retained original
  values across 27 application tables, historical admin simulation/withholding,
  original work timestamps and source-backed assessments.
- `php tools/commission-qa.php race`: competing initiation, duplicate verification,
  provider/admin competition, dispute/closure race and refund/exposure race passed.
- `node tests/Browser/commission.cjs`: Chrome drove native F5/F6 completion, cash
  acknowledgements, due -> pending -> failed -> Card retry -> success without JS,
  receipt/wallet/closure, forged amount/replay/ownership blocks, all four customer
  methods, electronic withholding and net payout, post-closure dispute/reopening/
  resolution with unchanged dates. Fourteen screens at 1440/1024/768/390/320 pixels
  passed without horizontal overflow or JS/asset errors.
- `php tools/commission-qa.php verify`: persisted browser outcomes, exact net,
  preserved completion timestamp and balanced journals passed.
- Desktop provider checkout and mobile admin wallet screenshots were visually
  inspected. Screenshots and all runtime evidence remain private and uncommitted.

GitHub delivery results are recorded in the PR and final delivery report.
No manual bank/card/wallet transaction was performed.

## Source manifest

New files:

- `app/Features/ProviderCommission/`: CommissionService, CommissionPaymentService,
  CommissionController, CommissionCheckoutRequest, CommissionVerifyRequest.
- `app/Features/AdminCommission/`: CommissionMetrics, CommissionManagementController.
- `app/Models/`: ProviderCommissionObligation, ProviderCommissionPayment,
  CommissionObligationHistory; `app/Policies/ProviderCommissionObligationPolicy.php`.
- `app/Console/Commands/SyncCommissionObligations.php`; migration described above.
- `resources/views/features/provider-commission/`: index, show, attempt, breakdown,
  assignment-status, history; `resources/views/features/admin-commissions/`: index,
  show, wallet, metrics.
- `public/assets/css/features/provider-commission/provider-commission.css`.
- `tests/Feature/Payments/CommissionTest.php`, `tests/Browser/commission.cjs`,
  `tools/commission-qa.php`, this document.

Modified integration files:

- TaskProgressService, PaymentService, CashService, RefundService, PayoutService,
  DisputeService, AdminDisputeService; TaskAssignment and Dispute models.
- ProviderDashboardController, EarningsController, DashboardController,
  BiddingPostController; AppServiceProvider, frontend asset registry and web routes.
- Provider/admin layouts, provider dashboard, earnings index/show, assignment
  index/show, shared progress show, customer dashboard/bidding-post index,
  customer Pay Now and financial metrics templates.
- CashConfirmationTest, MiniPayPaymentTest, FinanceFixtures, AssignmentFixtures,
  ProgressFixtures and README. Fixture changes synchronize source-backed completed
  agreements in isolated tests; they do not alter working data.

## Remaining limits

Simulation only; no live reconciliation, actual receipt, tax/chargeback handling,
post-settlement credit workflow or subsidy top-up operation. Working deployment
requires a responsive database and a fresh verified backup. Prerequisite and
feature review must complete before normal merge into `develop`.
