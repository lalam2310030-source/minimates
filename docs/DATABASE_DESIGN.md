# Database design

F4 preserves the existing signed integer identities, post statuses
(`open`, `closed`, `cancelled`) and bid statuses (`submitted`, `withdrawn`).

`task_assignments` represents one provider selection, with:

| Column | Constraint/purpose |
| --- | --- |
| `id` | Unsigned bigint primary key |
| `post_id` | Signed int, unique, FK to `bidding_posts.id` |
| `accepted_bid_id` | Signed int, unique |
| `provider_id` | Signed int, FK to `users.id` |
| `selected_at` | Selection timestamp |
| `status` | `selected` initially; extension point for F5 |
| `created_at`, `updated_at` | Laravel timestamps |

A unique index on `bids(id, post_id, provider_id)` supports a composite FK from
`task_assignments(accepted_bid_id, post_id, provider_id)`. This rejects a selection
whose bid is for another post or provider even when written outside the service.
Delete/update restrictions preserve referenced identities. Application transactions
enforce bid eligibility, provider account type, dates and post state. A winning
selection closes the post without rewriting bid statuses or copying prices.
The accepted amount comes from the referenced original bid; F3 offers cannot be edited.

Migration `2026_12_01_000000_create_task_assignments_table` adds this structure
without modifying old migrations or existing rows. Rollback refuses to discard
saved selections. Back up using `php tools/backup-database.php` before
`php artisan migrate`. Backup SQL stays under ignored `storage/app/private`.
No working database reset is part of installation or QA.

## F5 additive extension

`2026_12_01_000001_extend_task_assignments_for_acknowledgement` adds nullable
`acknowledged_at` and an index on `(provider_id, status, selected_at)`.
Existing selections keep `selected` with a null receipt timestamp. The original
F4 migration, unique task/bid constraints and composite foreign key are retained.
`status` is the authoritative lifecycle value: `selected` -> `acknowledged`.
`acknowledged_at` records the first receipt time and is set atomically with status.
Invalid status/timestamp combinations are rejected rather than silently repaired.
Rollback refuses to discard saved acknowledgements. There is no enum alteration.

F5 never changes post or bid statuses, selected provider, accepted bid or selection
time. Dates in the past do not hide historical assignments or prevent receipt.
No progress, completion, payment or earnings state is inferred from acknowledgement.
F6 must define its own transitions and extend the same row with history as needed.

## F6 additive extension

`2026_12_02_000000_add_task_progress_tracking` adds nullable `started_at`,
`completion_submitted_at`, `completed_at` and unsigned `progress_version` (default 0)
to `task_assignments`. Its existing VARCHAR(24) status needs no enum alteration.
States extend to `in_progress`, `completion_submitted`, `completed`; existing
selected/acknowledged and any terminal values are preserved.

`task_progress_updates` stores an assignment FK, signed INT provider FK matching
the existing users schema, message and timestamps. `task_status_history` stores
assignment, authenticated actor, action, old/new status, optional note, optional
unique progress-update reference and creation timestamp. Assignment references
are unsigned BIGINT; all history FKs restrict deletion. Assignment/id indexes
support ordered history. No history is removed on completion.

First start time never resets. Current submission time clears on correction;
every prior submission time/note remains in history. Final completion time is
written only by owner confirmation. The migration refuses rollback when history
or lifecycle data exists. See [F6 guide](TASK_PROGRESS.md).

## F7 administrator identity audit

The actual MariaDB 10.4.32 users schema already has
`account_type ENUM('customer','provider','admin')`, added by
`2026_11_30_000000_allow_admin_account_type` (applied batch 5).
F7 reuses that schema, unique `email VARCHAR(150)`, `password VARCHAR(255)` and
required `phone VARCHAR(20)`. No additional migration, admin table or password
store is needed. No existing role, record or password hash is rewritten.

The existing enum migration deliberately does not narrow the enum on rollback;
removing admin would invalidate stored identities. Keep this non-destructive
behavior. Fresh installations should apply existing migrations with `artisan migrate`
after a backup; never reset a working database to install F7.
New administrators are created only by the trusted CLI command. The User hashed
cast retains its explicit Laravel-generated hash without hashing it twice.
See [Admin authentication](ADMIN_AUTH.md) for provisioning and isolated QA.

## F8 monitoring and audit foundation

F8 reuses existing users, profiles, bookings, posts, bids, assignments and F6
progress/history. No account-status field or workflow status is introduced.
An additive `admin_audit_logs` table records actor/action/target/metadata/time for
future authorized mutations; F8 is read-only and produces no such events.
Actor FK matches signed `users.id` and restricts deletion. Rollback refuses to
remove populated logs. Composite account-type/status/date indexes support admin
filtering/ordering; index rollback preserves data. Both migrations passed isolated
MariaDB setup and were applied as batch 9 after a private full backup. All eight
existing table digests matched. See [migration details](ADMIN_DASHBOARD.md).

## F8.1 additive management schema

Migration `2026_12_03_000002_add_admin_management.php` adds active/suspended
`users.account_status`, visible/hidden `bidding_posts.moderation_status`,
`provider_verification_requests` and `reports`, plus filtering indexes. Existing
users/tasks default active/visible. Role and task lifecycle remain unchanged.
Verification has a generated unique key for one pending request/provider.
Reports use concrete user/post FKs and an exactly-one-target constraint. All FKs
preserve historical records. Existing audit metadata records before/after/reason
inside each business transaction; no duplicate audit table is introduced.
Rollback refuses lossy removal once management/audit data exists.
See [F8.1 constraints, relationships and deployment](ADMIN_MANAGEMENT.md).

## F8.2 service case schema

Migration `2026_12_03_000003_create_dispute_management.php` adds disputes,
dispute_messages, dispute_evidence and dispute_status_history. Exactly one real
booking/assignment reference and generated unique open-context keys protect service
integrity. Case parties derive from existing work; booking respondents may be null.
FKs restrict deletion, versions prevent stale decisions and per-case/queue indexes
support pagination. Internal messages and private paths are access-controlled.
Existing Reports/audit tables are reused without duplication or schema replacement.
All eleven existing tables retained their values after a full private backup and
batch 11 migration. Populated cases prevent destructive rollback.
See [F8.2 constraints, models and rollback policy](DISPUTES.md).

## F8.3 simulated finance schema

Migration `2026_12_03_000004_create_simulated_finance.php` adds payments,
payment_transactions, refund_requests, refund_transactions, provider_payouts and
financial_ledger_entries. Assignment identity and operation/payment composite FKs,
generated unique success/unresolved-request keys, positive DECIMAL bounds and
one-origin journal checks protect accounting integrity. Values use BDT, simulated
mode and an explicit zero fee. Transactional locks enforce dynamic refund/payout
exposure; immutable application records preserve attempts/refunds/journal history.
After a private full backup, batch 12 applied with all 15 existing application
tables verified unchanged. Populated finance tables prevent lossy rollback.
See [F8.3 tables, models, constraints and accounting policy](PAYMENTS.md).

## F8.3.1 payment upgrade

Migration `2026_12_03_000005_upgrade_payment_methods.php` adds policy versions,
offers/redemptions, cash confirmations/reconciliations and commission settlements.
Existing bid/assignment/payment/attempt/refund/journal tables gain snapshots, methods
and exact allocations/origins. Legacy IDs, amounts, timestamps and histories remain;
unknown historical methods/fees stay nullable. Partially refunded zero-fee records
remain compatible. Positive constraints survive SQLite rebuilds. Destructive rollback
is disabled. See [F8.3.1 schema and migration QA](MINIPAY.md).
