# F3 — Provider Bidding System

Implemented on local branch `feature/provider-bidding` using the existing Laravel 12 guard, User, BiddingPost and Bid models. F1 bookings, F2 discovery/profile/dashboard, authentication and customer posting remain in place. Bid acceptance and assignments are outside this implementation.

## Using the feature

1. Sign in as a customer and create an open request under **My bidding posts**.
2. Sign in through the same login page using a provider account.
3. Open **Find tasks**, select the request, and click **Submit Proposal**.
4. Enter a positive BDT amount and a proposal of 20–2,000 characters. Submit and review the saved proposal.
5. Open **My bids** to view the amount, task budget, message, dates, status, task link and proposal details.
6. The owning customer can open **My bidding posts → View received proposals** to see the proposals and submitted count.
7. The provider can choose **Withdraw Bid** and confirm while the task remains eligible. Both dashboards and the customer page reflect the updated state.

Prices from BDT 0.01 through 99,999,999.99 with at most two decimal places are permitted. Bids may fall outside the customer's budget; the form shows comparison feedback and saved details flag an outside-budget offer. This policy is stated even when JavaScript is disabled.

One bid record is allowed per provider/task for its entire lifetime. Withdrawal changes `submitted` to `withdrawn`, retains the message/price/submission date, and does not permit resubmission. There is no bid-edit or hard-delete endpoint.

## Files created

| File | Purpose |
| --- | --- |
| `app/Features/ProviderBidding/ProviderBidController.php` | Create/store/show/withdraw request coordination |
| `app/Features/ProviderBidding/StoreBidRequest.php` | Provider authorization and amount/message validation |
| `app/Features/ProviderBidding/BidService.php` | Transactions, locks, eligibility and duplicate handling |
| `resources/views/features/provider-bidding/create.blade.php` | Task summary and proposal form |
| `resources/views/features/provider-bidding/show.blade.php` | Private proposal detail |
| `resources/views/features/provider-bidding/withdraw.blade.php` | Shared eligible withdrawal form |
| `resources/views/features/bidding-posts/show.blade.php` | Owner-only customer task/received proposals |
| `public/assets/css/features/provider-bidding/provider-bidding.css` | Responsive proposal presentation |
| `public/assets/js/features/provider-bidding/provider-bidding.js` | Budget comparison, price summary and character counter |
| `tests/Feature/ProviderBidding/ProviderBiddingTest.php` | F3 integration/security regression tests |
| `tests/Browser/provider-bidding.cjs` | Real-browser customer/provider demonstration |
| `tools/provider-bidding-qa.php` | Isolated MariaDB fixtures, parallel-submission check and persistence audit |
| `docs/PROVIDER_BIDDING.md` | Implementation and verification report |
| `docs/PROVIDER_BIDDING_PR.md` | Prepared PR description |

## Files modified for F3

- `routes/web.php`: four provider bidding routes and one protected customer detail route.
- `app/Models/Bid.php`: shared withdrawal eligibility.
- `app/Models/BiddingPost.php`: shared current-task eligibility for bid mutations.
- `app/Features/Provider/BidHistoryController.php`: eager-load task owner role for eligibility without per-card queries.
- `app/Features/BiddingPosts/BiddingPostController.php`: owner-scoped task details, submitted count and paginated received bids.
- `config/frontend.php`: dedicated bidding CSS/JS and the existing provider style dependency.
- `resources/views/layouts/provider.blade.php`: allow the active feature to select its declared assets.
- `resources/views/features/provider/task.blade.php`: eligible Submit Proposal / View Your Proposal links.
- `resources/views/features/provider/bids.blade.php`: budgets, proposal details and eligible withdrawal controls.
- `resources/views/features/bidding-posts/index.blade.php`: received-proposals links and current feature copy.
- `public/assets/css/features/provider/provider.css`: requested black/blue palette scoped to provider pages and the new customer received-proposals page. Existing customer booking, catalog, home and posting styles are retained.

No F3 changes were needed in login, registration, User, Booking, the provider statistics controller, role middleware or migrations. Dashboard counts already query the real bids table and update automatically.

## Database

No schema changes or application migrations are required. Existing `bids.status` values and unique `(post_id, provider_id)` key are unchanged.

The working MariaDB database was inspected before implementation. Its baseline and final audits matched: 1 user, 2 bookings, 0 task posts, 0 bids and 0 provider profiles, with the same schema/index definitions. No demo records were inserted into the working database.

Tests used in-memory SQLite. Browser and parallel-submission QA used a separately created MariaDB database named `minimates_f3_qa_455352ace383`. An earlier isolated QA database, `minimates_f3_qa_eb3218afd0dd`, is retained from diagnosing the headless confirmation dialog. Neither QA database is selected by the application's `.env`, and no working database was reset, truncated or migrated fresh.

Local evidence:

- `storage/logs/f3-baseline-routes.json`
- `storage/logs/f3-baseline-schema.txt` and `storage/logs/f3-after-schema.txt`
- `storage/app/private/provider-bidding-qa/context.json`
- `storage/app/private/provider-bidding-qa/browser-result.json`
- `storage/app/private/provider-bidding-qa/screenshots/`

These ignored local QA artifacts contain test identities only; schema audits do not dump personal records.

## New routes

| Method | Path | Name | Access |
| --- | --- | --- | --- |
| GET | `/provider/tasks/{post}/bid` | `provider.bids.create` | Provider |
| POST | `/provider/tasks/{post}/bids` | `provider.bids.store` | Provider |
| GET | `/provider/bids/{bid}` | `provider.bids.show` | Owning provider |
| PATCH | `/provider/bids/{bid}/withdraw` | `provider.bids.withdraw` | Owning provider, eligible bid |
| GET | `/customer/bidding-posts/{post}` | `bidding-posts.show` | Owning customer |

The existing `provider.bids.index` route is reused. Customer routes require `auth,customer`; provider routes require `auth,provider`. Numeric route constraints are applied.

## Security and transaction rules

- Providers are authenticated through the existing web guard. Role middleware and the submission FormRequest reject customer accounts; the mutation service also verifies provider role.
- Provider identity comes from the authenticated user, never a supplied `provider_id`. Only validated amount/message are accepted from the submission form. Post ID comes from the route, and status is set by the service.
- Bid details, history and withdrawal queries start from the authenticated provider's bids relation. Customer task queries start from the authenticated customer's posts relation. Other owners receive 404; wrong roles receive 403.
- Submission and withdrawal lock the task row first, matching `ManageBiddingPost` edits/close/cancel operations. Withdrawal then locks and rereads the owned bid. Eligibility is checked after acquiring locks; stale browser forms cannot override a task's current state.
- The task must be open, have a strictly future bidding deadline, have a current/future service date, and belong to a customer. Withdrawal additionally requires the bid to be `submitted`.
- A duplicate precheck supplies readable feedback; the existing unique index is the final database guard. Unique-constraint exceptions are translated into validation feedback. Transactions retry deadlocks up to three times.
- Submitted proposals cannot be withdrawn once the task closes, is cancelled, expires, or has a past service date. A repeated withdrawal fails without erasing history.
- Customer views reveal provider name, proposal, amount, date and status, without email, phone, password, invented ratings or verification badges. Provider competitors' messages are not exposed.
- Forms include CSRF tokens and use POST/PATCH for changes. Blade escapes all user content. The JavaScript feedback is advisory; authorization and validation run on the server.
- No acceptance or assignment structure exists in this checkout. Explicit `submitted`/`open` checks reject future accepted bid states or closed task states. Future F4/F5 work must maintain the same task-first lock order and update eligibility when accepting/assigning work.

## Verification executed

| Check | Result |
| --- | --- |
| Baseline full Laravel suite | 95 tests, 774 assertions passed |
| F3 focused suite | 31 tests, 299 assertions passed |
| Integrated full suite | 126 tests, 1,073 assertions passed |
| Project PHP syntax, assets, configured images | Passed |
| Scoped Laravel Pint | Passed |
| Blade compilation | Passed |
| `git diff --check` | Passed |
| Isolated MariaDB browser sequence | Passed |
| Parallel MariaDB service submissions | Exactly one bid created; duplicate safely rejected |
| Post-browser MariaDB query | Bid #2 persisted as `withdrawn`, BDT 3,000.50; one race bid |
| Working database schema/count comparison | Unchanged |

The full suite includes F1 bookings, F2 dashboard/profile/discovery, login, registration and customer posting. F3 covers valid bids, role/ownership denials, deadline equality, stale forms, past dates, out-of-budget and boundary prices, malformed inputs, duplicate/resubmission prevention, database uniqueness, withdrawal/repeated withdrawal, customer pagination/privacy, dashboard counts, CSRF and escaped content.

### Browser demonstration results

The requested demonstration was executed through actual Laravel HTTP pages backed by isolated MariaDB: customer login and task creation; provider login, discovery and proposal submission; My Bids; customer received proposals; provider withdrawal; customer and provider count refresh. Duplicate submission and other-customer/other-provider access were also denied through browser requests.

Submit Proposal, proposal details, My Bids, received proposals and the provider dashboard were checked at 1440, 1024, 768, 390 and 320 pixels without horizontal overflow. Desktop/mobile screenshots were saved and visually inspected. No unexpected server, script or asset errors were observed. Intentional negative requests returned the expected 422/404 responses.

Headless Chrome auto-dismissed its native confirmation dialog in this environment. The final browser harness stubs `window.confirm` to exercise cancellation and approval while retaining the application's real submit listener. A human-operated native dialog was not tested. No acceptance, assignments, payments or verification flow was exercised or implemented.

### Repeat the checks

```powershell
C:\xampp\php\php.exe artisan test --compact
C:\xampp\php\php.exe tools/check-project.php
C:\xampp\php\php.exe artisan view:cache
```

For a new isolated MariaDB browser run, run `tools/provider-bidding-qa.php init` once, configure a separate server on port 8093 with `DB_DATABASE` set to the returned QA database, `DB_CONNECTION=mysql`, `DB_URL` empty, `SESSION_DRIVER=file`, `SESSION_COOKIE=minimates_f3_qa_session`, `CACHE_STORE=array`, and `APP_URL=http://127.0.0.1:8093`. Start dedicated headless Chrome on debugging port 9343 with its own user-data directory, then run `node tests/Browser/provider-bidding.cjs`.

The QA initializer refuses to overwrite an existing context. Archive the existing context deliberately if another new run is needed. Start two independent `php tools/provider-bidding-qa.php race-submit` processes for the parallel check; run `php tools/provider-bidding-qa.php verify` after the browser scenario. No QA command drops a database. Stop the dedicated server/browser after testing.

## Git and PR status

The working branch is `feature/provider-bidding`. This repository still has no initial commit, no configured remote and no `development` branch. Existing staged/unstaged work from previous features was preserved. No commit, push, merge or force-push was performed; creating an F3-only PR would first require the intended repository and reviewed baseline history.

The GitHub repository URL was requested while implementation continued. A PR to `development` could not be opened with the available repository state. The review description is prepared in `docs/PROVIDER_BIDDING_PR.md`.

Suggested commits once the team has established the baseline:

1. `feat(bidding): add bid submission and validation`
2. `feat(bidding): implement bid withdrawal`
3. `feat(bidding): display provider bid history and customer proposals`
4. `style(bidding): add responsive proposal UI`
5. `test(bidding): cover permissions and duplicate bids`

The implementation is available locally for review. PR creation remains dependent on repository setup; the QA databases/screenshots remain local and ignored by Git.
