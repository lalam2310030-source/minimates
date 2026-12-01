# F4 customer bid acceptance

## Delivered behavior

Task owners can open **Compare Provider Bids** from their existing task details,
sort proposals by price or submission time, inspect real stored provider profiles,
and confirm one submitted bid. The optional native dialog has Cancel, Escape and
focus restoration; its link leads to an ordinary confirmation page without JS.
POST confirmation uses CSRF and shared duplicate-submit/loading feedback.

The accepted details page includes provider, original amount/message, selected
timestamp/state and navigation to My Tasks, View Task and the provider's embedded
profile summary. No public provider-profile route was invented. Customer lists
and details link to the authoritative selection. Provider dashboard/history/detail
pages show Accepted or Not Selected while retaining original submitted/withdrawn
statuses. Withdrawal and new bids are rejected after selection.

## Persistence and security

`task_assignments` is the single selection system, ready to extend in F5.
The additive migration uses the existing signed INT foreign key types. Unique
post and accepted-bid keys protect one winner, and a composite foreign key checks
the bid/post/provider identity. Restrictive foreign keys retain selection history.

The service locks the owned post first, its selected bid second and provider
third. It rechecks customer role/ownership, open post state, no prior selection,
current service date, submitted bid and valid provider account; then creates the
selection and closes the post atomically. It retries transaction deadlocks and
turns expected integrity/lock conflicts into useful validation feedback. Request
provider IDs, customer IDs and amounts are ignored. Customer CRUD, F3 submission
and withdrawal share the post-first lock order. Selected tasks cannot be edited,
reopened, closed or cancelled by the existing CRUD action.

Existing deadlines still govern **new bids**. Selection may occur after the
bidding deadline when the post remains open and the service date is today or
later in Asia/Dhaka. Explicitly closed/cancelled posts are ineligible. F4 creates
no bookings, transactions, earnings, progress or service-completion records.

## Routes

All use existing `auth` and `role:customer` middleware and numeric identifiers.
Task and bid lookups are scoped by owner and parent instead of trusting bindings.

| Method/path | Name/action |
| --- | --- |
| GET `/customer/bidding-posts/{post}/bids` | `customer.bids.index` / `index` |
| GET `/customer/bidding-posts/{post}/bids/{bid}/confirm` | `customer.bids.confirm` / `confirm` |
| POST `/customer/bidding-posts/{post}/bids/{bid}/accept` | `customer.bids.accept` / `accept` |
| GET `/customer/bidding-posts/{post}/selection` | `customer.bids.selection` / `show` |

## Repository audit and prerequisite integration

On December 1, 2026, the workspace was on `develop` at `fe00f0f`, with extensive
untracked F1–F3 source. Its 13 routes were mostly placeholders. Baseline tests:
**121 failed, 5 passed, 70 assertions**. Four existing database migrations had
run. No existing assignment/selection table or policy classes were present.
The asset loader uses `config/frontend.php`; CI uses PHP 8.2 and SQLite.

Fetched `origin/develop` at `8bff921`, which integrated registration/authentication
but did not contain F1–F3. Preserved untracked source in an external snapshot,
created `feature/bid-acceptance` from that actual integration branch, restored
the local feature source and connected existing controllers/assets/routes.
Prerequisite commit `4b0a9b0` records this required integration separately.
All **138 pre-F4 tests passed, 1115 assertions** after integration. A provider
login regression test needed logout between independent login attempts to respect
the merged guest middleware. No old migrations were rewritten.

## Migration and backup evidence

`php tools/backup-database.php` created and checked a 9,618-byte SQL backup under
ignored `storage/app/private/database-backups` before the F4 migration. Its SHA256:
`bc206faa8962c864ab430fee5be766565a9ee9896d35ddffdc4900c09951befb`.
The helper removes its temporary credential file and never prints credentials.

`php artisan migrate --force` applied only the additive F4 migration, batch 6.
The earlier authentication enum migration was already recorded by backup time.
Before/after business counts: **1 user, 2 bookings, 0 posts, 0 bids, 0 provider
profiles**. No working data was reset or seeded. All QA identities/tasks/proposals
live in a separate randomly named MariaDB database.

## Verification

- `composer check`: full suite, PHP syntax/assets, Composer validation, compiled
  Blade views and Pint. **156 passed, 1241 assertions**, including 18 F4 cases.
- All feature JavaScript syntax checked with Node; `git diff --check` passed.
- `php artisan route:list` confirmed controller methods and all four F4 routes.
- Two independent PHP workers started simultaneously against the isolated
  MariaDB database: one selected bid #2, the other received a validation rejection.
  Verification found exactly one assignment and a closed post. SQLite coverage
  separately checks uniqueness, composite foreign keys and transaction rollback.
- Chrome/MariaDB end-to-end demonstration used Customer A, Provider A, Provider B
  and another customer: created a task through the customer form, submitted both
  bids, compared, confirmed Provider A at BDT 950.25, rejected a second selection,
  checked Accepted/Not Selected states and blocked winning-bid withdrawal.
- Browser requests rejected guest/provider/nonowner acceptance, withdrawn bid
  selection and further bidding. A second task was selected with JavaScript
  execution disabled using the actual confirmation form and CSRF POST.
- Comparison, confirmation fallback, dialog, accepted summary and provider details
  passed overflow checks at **1440, 1024, 768, 390 and 320 px**, with screenshots
  retained privately. No JavaScript exceptions or failing asset loads were found.
- The dialog Escape handler and focus return were exercised with a DOM keyboard
  event because this host drops CDP keyboard injection in mobile emulation.
  This is automated browser evidence, not a claim of physical-device user testing.
- Browser reruns use an isolated array cache to avoid consuming the working
  application's login limiter; normal login limiting is covered by feature tests.

Private local evidence: `storage/logs/f4-*.txt`, schema/count audits and
`storage/app/private/bid-acceptance-qa/{context,browser-result}.json` plus screenshots.
These files, database credentials, backups and runtime output are excluded from Git.

## Reproduce isolated MariaDB QA

```sh
php tools/bid-acceptance-qa.php init
php tools/bid-acceptance-qa.php prepare-extra
```

`init` refuses to overwrite an existing context. `prepare-extra` adds fresh
fallback/withdrawn fixtures for each browser rerun. Launch two independent
`php tools/bid-acceptance-qa.php race provider_a <unix-start-seconds>` and
`... race provider_b <same-start>` processes, then run `... verify`.
Start `php tools/bid-acceptance-qa.php serve` on 8094 and a dedicated headless
Chrome debug session on 9344, then run `node tests/Browser/bid-acceptance.cjs`
and `php tools/bid-acceptance-qa.php verify-browser`.

The QA helper validates the randomly named database against a strict prefix and
never drops a database. Review/retain the private QA data according to local needs.
The committed tests/QA tools contain no real account credentials.

## Review and remaining scope

Review the prerequisite F1–F3 integration and F4 changes against `develop`.
Back up other environments before migrating. F5 assignment progress, completion,
payments, notifications and extended load/device/accessibility audits remain
outside this feature. The branch must be reviewed and merged separately; no merge
into `develop` or `main` is performed by the implementation task.
