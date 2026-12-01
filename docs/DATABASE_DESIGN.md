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
