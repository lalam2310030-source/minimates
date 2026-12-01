# feat(bidding): add provider proposals and customer received bids

Providers can submit a priced proposal from an eligible customer task, review it in My Bids and withdraw it while the task remains open and unexpired. Customers can open their own task to review submitted/withdrawn proposals and the current submitted count. Provider dashboard totals reflect the same stored records.

The existing `bids` table, enum and provider/task unique key are reused without migrations. Mutations lock the task first, recheck eligibility and enforce provider ownership. Duplicate requests return validation feedback; withdrawn bids remain in history and cannot be resubmitted. Prices outside the customer budget are allowed with clear comparison feedback.

Adds responsive black-and-blue proposal pages, a protected customer received-proposals page, and dedicated feature assets. Existing customer booking/catalog styles are retained. No acceptance, assignment, payment or verification workflow is added.

Validation: 126 Laravel tests passed with 1,073 assertions, including 31 F3 cases. PHP/asset checks, scoped Pint, Blade compilation and diff checks passed. An isolated MariaDB browser run exercised customer task creation, provider submission, customer visibility, duplicate rejection, authorization and withdrawal; five pages passed overflow checks at widths from 320px to 1440px. Parallel MariaDB submissions created one bid and rejected the duplicate. Headless confirmation cancellation/approval used a dialog stub. The working database schema/count audit was unchanged.

Target branch: `development`.
