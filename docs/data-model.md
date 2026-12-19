# Data model

## Status

This is the logical database schema for design review: table and field names, relationships, and constraints are explicit, while SQL types, indexes, and database-specific DDL are deferred to implementation. Unless stated otherwise, `id` is an internal primary key, `?` marks a nullable field, and `*_id` fields reference the named table. RhinoSpotter's external `system_address` and `body_id` are values, not foreign keys.

## Identity and plugin access

### `accounts`

- Fields: `id`, `email`, `password_hash`, `attribution_enabled`, `commander_display_name?`, `created_at`, `updated_at`
- Constraints: `email` is unique. Store only a password hash. The account row is also the internal commander identity when plugin access is configured; there is no separate commanders table or commander ID. An account may exist without plugin access.

### `frontier_identities`

- Fields: `id`, `account_id`, `subject`, `verified_email`, `email_verified_at`, `created_at`
- Constraints: `account_id` and `subject` are each unique. A Frontier identity belongs to one account, whose row also represents its commander identity. `subject` is the stable login identity.

### `plugin_access_keys`

- Fields: `id`, `account_id`, `key_ciphertext`, `key_digest`, `issued_at`
- Constraints: one current key row per account/commander identity; `key_digest` is unique. Store the key encrypted so the owner can view it, and use the keyed digest for authentication lookup. Rotation replaces the current key; revocation deletes the row, immediately invalidating the key.

## Crashes and membership

### `crashes`

- Fields: `id`, `name`, `description?`, `is_public`, `created_at`, `updated_at`
- Constraints: public discovery controls listing/join visibility only; it never grants deposit access to non-members.

### `crash_memberships`

- Fields: `id`, `crash_id`, `account_id`, `role`, `created_at`
- Constraints: unique `(crash_id, account_id)`; `role` is `owner`, `moderator`, or `member`. `created_at` records when the membership was created (the join time). Each crash has exactly one owner, represented by one membership row.

### `crash_join_settings`

- Fields: `id`, `crash_id`, `link_enabled`, `link_requires_approval`, `public_join_requires_approval`
- Constraints: one row per crash. Public joining is enabled only when `crashes.is_public` is true. Invitations are not supported.

### `crash_join_tokens`

- Fields: `id`, `crash_id`, `token_type`, `token_digest`, `created_by`, `use_policy`, `expires_at?`, `created_at`
- Constraints: `created_by` references the account that created the token. `token_type` is link or code; `use_policy` is one-use, time-limited, or permanent. A time-limited token has an expiry. Store a digest rather than a reusable plaintext token. Revoking a token deletes its row; consuming a one-use token deletes its row when its join request is submitted, including when approval is required.

### `crash_join_requests`

- Fields: `id`, `crash_id`, `account_id`, `join_method`, `join_token_id?`, `status`, `requested_at`, `decided_at?`, `decided_by?`
- Constraints: `decided_by` references the account that decided the request. `status` is `pending`, `approved`, or `rejected`; `join_method` is link/code or public discovery. Token consumption and request creation are one transaction. When deleting a consumed or revoked token, set any `join_token_id` references to null so request history remains.

## Deposit hierarchy and sharing

### `bodies`

- Fields: `id`, `system_address?`, `system_name`, `body_id?`, `name`, `planet_type?`, `location_count?`, `location_count_source?`, `spansh_checked_at?`
- Constraints: store the system identity on each body row; construct a system listing by grouping bodies by `system_address` when present, otherwise by `system_name`. Match systems by `system_address` when both records have it, or by name when both lack it. Match bodies by `body_id` within the matching system when both have it, or by body name when both lack it. Never bridge ID-bearing and ID-less records or merge conflicting IDs. `spansh_checked_at` is the single lookup marker: null means no successful explicit Spansh lookup has filled or validated the body metadata. `location_count_source` is `manual` or `Spansh` because a successful lookup may replace a manual count once. Missing or failed Spansh data is not a zero count.

### `deposits`

- Fields: `id`, `deposit_type`, `account_id?`, `crash_id?`, `plugin_deposit_id?`, `body_record_id`, `location_key`, `commander_label?`, `latitude?`, `longitude?`, `heading?`, `planet_radius?`, `commodity?`, `rigs?`, `amount?`, `density?`, `terrain?`, `depleted?`, `depleted_at?`, `mined_again_at?`, `marked_at?`, `source_updated_at?`, `received_at?`, `payload_snapshot?`, `removed_at?`, `attribution_label?`, `created_at`
- Constraints: `deposit_type` is `source` or `crash`. Source rows require `account_id` and `plugin_deposit_id`; crash rows require `crash_id`. The source-only fields (`plugin_deposit_id`, `commander_label`, `source_updated_at`, `received_at`, `payload_snapshot`, `removed_at`) are null on crash rows. The crash-only field `attribution_label` is null on source rows; on crash rows it comes from the first eligible contributor's per-crash preference and is absent for opted-out or deleted contributors. Unique `(account_id, plugin_deposit_id)` for source rows.
- `location_key` is a required integer stored directly on each deposit and maps from RhinoSpotter's `location` field; a missing plugin value maps to `0` (unassigned), and positive values are numbered mining locations. It is not a foreign key to `locations`; when `bodies.location_count` is set, the key must not exceed it.
- `id` is globally unique, stable, and never reused; it is sent as RhinoSpotter's downloadable deposit `id`. Source rows preserve all uploaded fields in `payload_snapshot`, including unknown fields. Crash rows store current typed deposit data and display attribution without a raw payload snapshot or source metadata. `commodity` maps to RhinoSpotter's wire field `material`.

### `deposit_share_contributions`

- Fields: `id`, `source_deposit_id?`, `crash_deposit_id`, `contributor_account_id?`, `source_updated_at?`, `source_received_at`, `first_shared_at`, `last_shared_at`
- Constraints: both deposit references point to `deposits.id` and must reference source/crash rows respectively. Store each contributing source's latest uploaded timestamp and server receipt here for merge ordering. Preserve this history when a source deposit is removed (`source_deposit_id` becomes null). Account deletion anonymizes the contributor without deleting the crash deposit.

### `plugin_sync_changes`

- Fields: `id`, `account_id`, `revision`, `server_id`, `change_type`, `payload_snapshot`, `created_at`
- Constraints: unique `(account_id, revision)`; `server_id` is the corresponding `deposits.id` value, not a foreign key, so tombstones remain after source rows are removed. `change_type` is `upsert` or `deleted`. The payload contains the deposit or deletion tombstone. Deletion rows retain the compact tombstone payload indefinitely. Superseded upsert rows may be compacted.

Return each accessible source or crash row as its own downloaded deposit; do not aggregate matching rows server-side. RhinoSpotter merges matching deposits locally. Serialize `commander_label` for source rows and `attribution_label` for crash rows as `spotted_by`.

For each crash deposit row, the contribution with the newest `source_updated_at` supplies its current data; a non-null timestamp outranks null, and latest `source_received_at` breaks ties. Older uploads must not overwrite newer state. The ordering metadata lives on the contribution, not the crash deposit row. A source deletion must not cascade to its crash copy or erase contribution history.

## Sharing configuration

### `crash_share_settings`

- Fields: `id`, `crash_id`, `account_id`, `share_everything`, `attribution_override?`
- Constraints: unique `(crash_id, account_id)`. A null attribution override inherits `accounts.attribution_enabled`.

### `share_include_rules`

- Fields: `id`, `crash_share_setting_id`, `target_type`, `system_address?`, `system_name?`, `body_record_id?`, `location_key?`, `source_deposit_id?`
- Constraints: `target_type` is system, body, location, or source deposit. A system target stores its address when available and uses its name only when no address is present; a body target uses `body_record_id`; a location target uses `(body_record_id, location_key)` without referencing `locations`; a source target uses `source_deposit_id`. A source is eligible when `share_everything` is enabled or an include rule matches. Keep contribution records when a rule stops allowing future updates.

## Location commodities

### `locations`

- Fields: `id`, `body_record_id`, `location_key`
- Constraints: unique `(body_record_id, location_key)`. Rows exist only to associate manually entered commodity-presence records with a numbered location; uploaded deposits do not reference this table. `location_key` is a positive integer and must not exceed `bodies.location_count` when the count is set. Locations with no manual commodity records need no row.

### `player_location_commodities`

- Fields: `id`, `account_id`, `location_id`, `commodity`
- Constraints: unique `(account_id, location_id, commodity)`. These are private account-owned presence reports; multiple rows allow a player to record the full set of commodities at a location.

### `crash_location_commodities`

- Fields: `id`, `crash_id`, `location_id`, `commodity`
- Constraints: unique `(crash_id, location_id, commodity)`. Each row is part of the crash-owned union and can be edited or removed only by a crash moderator.

### `crash_location_commodity_contributions`

- Fields: `id`, `crash_location_commodity_id`, `player_location_commodity_id?`, `contributor_account_id?`, `contributed_at`, `anonymized_at?`
- Constraints: retain contribution links when a private source report is deleted; null the source reference and anonymize the account on account deletion.

The allowed commodity catalogue is application data keyed by planet type; it does not require a database table.

## Operational table

### `queue_jobs`

- Fields: `id`, `job_type`, `payload`, `status`, `attempts`, `available_at`, `reserved_at?`, `completed_at?`, `last_error?`, `created_at`, `updated_at`
- Constraints: this is the logical schema for the database-backed Spansh lookup queue. The selected CakePHP queue driver may use different physical names or add bookkeeping fields.

## Cross-cutting constraints

- `deposits.id` is the exception to internal-only primary keys: expose it as RhinoSpotter's server `id`, keep it globally unique, and never reuse it. Store event and lifecycle timestamps in UTC.
- The account row is the internal commander identity, so account and commander data cannot drift through separate rows. Enforce one Frontier identity per account and unique account/plugin-deposit identity.
- Enforce foreign keys and delete behavior so removing private account/source data cannot remove crash-owned deposits, commodity aggregates, or their retained contribution history.
- Membership removal changes plugin-feed availability on the next download without deleting crash-owned records.
- Ownership changes, membership transitions, one-use token consumption, and account deletion are transactional.
- Database migration bookkeeping is framework-managed and is not part of the domain schema above.

