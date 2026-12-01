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
