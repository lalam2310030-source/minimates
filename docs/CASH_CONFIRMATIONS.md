# Cash confirmation and monitoring repair

Work continues on `feature/minipay-payment-upgrade`: PR #16 was confirmed open,
unmerged and targeting develop before editing. Starting commit was `18b376e`;
the working tree was clean. The existing F8.3 dependency PR #15 remains separate.

## Findings and changes

Provider cash confirmation already existed under Earnings, with actual participant
ownership, immutable statements and safe duplicate handling. It was absent from
the provider dashboard. Admin cash monitoring existed as a general payment list,
without dedicated statement-state filters/history. Disputed statements remained
pending but did not create a review case.

The dashboard now puts **Cash Payments Awaiting Confirmation** ahead of general
statistics. It shows at most five assigned pending records requiring this provider's
statement, with customer, agreed amount, customer acknowledgement/time, assignment
link and **Review / Confirm Cash Receipt**. View all links to the existing Earnings
route with a validated cash filter and pagination. No new route or schema is needed.

Provider detail shows assignment/customer/agreed amount, the independent customer
statement, and explicit receipt acknowledgement or dispute choices. Identity always
comes from the authenticated, persisted active account; submitted party/actor IDs
are discarded. Only the actual accepted provider and actual customer may submit.
One immutable statement per party/scope; identical UUID replay returns safely,
while another submission cannot overwrite the original or create a second receipt.

Two acknowledged statements produce `cash_acknowledged`, not a bank-paid claim.
A disputed statement keeps `pending_cash_confirmation` and immediately queues
admin review, even if the other participant has not responded yet. The existing
F8.2 Dispute, DisputeMessage and DisputeStatusHistory tables hold that real review
case. If a service case is already open, the cash concern joins it, increments its
version and preserves its existing state/outcome. No competing case table is added.
Assignment/payment locks and the existing unique open-case constraint serialize
creation. Duplicate cash replay creates no duplicate case/message/history.

The **Cash Payment Monitoring** card is available on the existing admin overview
and financial analytics screens and links the existing cash monitoring page.
That page prioritizes the cash queue and has pending/matching/conflicting/reconciled
filters, participant statements/timestamps, payment/customer/provider/amount,
case links, and separately paginated historical reconciliation decisions.
Admin payment detail links back to the queue and its related review case.

Admin can separately record an investigated reconciliation with required reason,
confirmation and expected payment status. Existing statements remain intact.
CashReconciliation and AdminAuditLog record that decision atomically; an open
review case receives a generic history event and an internal administrative note.
Private reasoning is not exposed in participant messages. A previously closed
case remains completely unchanged. Financial reconciliation never automatically
resolves a service case, executes a refund, settles commission or verifies cash.

Commission remains an outstanding platform receivable until a separately authorized
simulated settlement. An open case continues to hold settlement until independently
resolved. No ordinary provider payout or platform-held service cash is created.
Simulation Only wording is retained throughout. Existing customer-recorded handover
data is left unchanged; actual participants must submit their own statements.

## Verification

- Baseline: **368 passed / 3,541 assertions**.
- `php artisan test --filter=CashConfirmation`: **11 passed / 117 assertions**.
- `composer check`: **379 passed / 3,658 assertions**, strict Composer validation,
  project checks, Blade compilation and Pint passed.
- Final focused cash/provider dashboard check: **24 passed / 281 assertions**.
- Browser and feature JavaScript syntax passed; route list remains **144 routes**;
  migration status unchanged. **No migration or table change** is required.
- Tests cover assigned-provider dashboard/filter visibility, matching receipts,
  conflicts, reusing existing cases, customer-first disputes, monitoring categories,
  reasoned admin reconciliation, private notes, closed-case preservation, duplicate
  submissions, spoofed identities, unrelated accounts, admin roles, CSRF, suspension,
  and complete transaction rollback when case history cannot be written.
- Isolated MariaDB migration/legacy and existing financial concurrency races passed.
  Chrome used separate customer/provider/unrelated/admin accounts to perform native
  provider receipt confirmation, duplicate replay/rejection, disputed handover,
  automatically created case, admin monitoring/filtering and separate reconciliation.
  An open case blocked commission settlement; the customer could not see private
  admin reasoning. Five changed screens passed at 1440/1024/768/390/320 widths
  without horizontal overflow or JavaScript/asset errors.
- Final read-only Chrome checks verify the provider queue precedes statistics and
  the focused admin cash queue/history retain responsive behavior after layout
  adjustment. Screenshots were retained privately for visual inspection.
- Actual MariaDB records verified two single cash acknowledgements, original
  disputed provider statement, separate case/admin histories, no provider payout,
  no commission settlement/platform cash legs, and balanced journals. Working data
  snapshots verified all original values in 21 application tables unchanged.

Private QA accounts, screenshots, logs and database context remain excluded from
Git. No real customer/provider acknowledgement was submitted on working data.

## Source map

- `CashMonitoring`: shared owner queue, review-state scopes and admin counts.
- `CashReviewService`: reuse/create existing service case and preserve review history.
- `CashService`: transactional review-case creation and separate decision history hooks.
- ProviderDashboardController/EarningsController and existing views: discoverable
  owner-scoped queue, validated filter and native independent confirmation.
- AdminFinanceController/FinancialAnalytics and cash partials: filtered monitoring,
  dashboard links and paginated decisions using existing models/routes.
- Payment/CashReconciliation relations: eager loading of existing records.
- `tests/Feature/Payments/CashConfirmationTest.php`,
  `tests/Browser/cash-confirmation.cjs`: security/regression/browser verification.

Push and PR check results are reported in the delivery message. The fix updates
existing PR #16; no automatic merge or fabricated approval is performed.
