# Model

This folder contains the CakePHP domain model:

- [Entity](Entity/README.md) records and value-level behavior.
- [Table](Table/README.md) associations, validation, rules, persistence, and queries.
- [Service](Service/README.md) transactional product workflows.
- [Integration](Integration/README.md) external provider protocols.
- `Exception` typed application and provider failures.
- [Behavior](Behavior/README.md) reusable Table behavior.

Controllers and queue tasks call model services or Tables. Tables do not coordinate external providers. Entities do not query or persist themselves.

The model owns account identity, crash membership and permissions, plugin access keys, source deposits, crash deposit copies, and system and body records. Observable product behavior is defined in the [functional requirements](../../docs/requirements/README.md).

## Data model

The logical database schema records table and field names, relationships, and constraints. SQL types, indexes, and database-specific DDL remain in migrations. Unless stated otherwise, `id` is an internal primary key, `?` marks a nullable field, and `*_id` fields reference the named table. Tables with a complete composite key do not need an additional `id`. RhinoSpotter's external `system_address` and `body_id` are values, not foreign keys.

## Relationship overview

The diagrams show the main table relationships. Shared tables appear in more than one diagram. Detailed fields and constraints follow.

### Account and crash access

```mermaid
erDiagram
    ACCOUNTS {
        int id PK
        string frontier_subject
        string plugin_key_ciphertext
        string plugin_key_digest
        datetime plugin_key_issued_at
        int plugin_feed_revision
    }
    CRASHES {
        int id PK
    }
    CRASH_MEMBERSHIPS {
        int crash_id PK,FK
        int account_id PK,FK
    }
    CRASH_JOIN_SETTINGS {
        int crash_id PK,FK
    }
    CRASH_JOIN_TOKENS {
        int id PK
        int crash_id FK
        int created_by FK
    }
    CRASH_JOIN_REQUESTS {
        int id PK
        int crash_id FK
        int account_id FK
        int join_token_id FK
        int decided_by FK
    }

    ACCOUNTS ||--o{ CRASH_JOIN_REQUESTS : submits
    ACCOUNTS o|--o{ CRASH_JOIN_REQUESTS : decides
    ACCOUNTS ||--o{ CRASH_MEMBERSHIPS : joins
    ACCOUNTS ||--o{ CRASH_JOIN_TOKENS : creates
    CRASH_JOIN_TOKENS o|--o{ CRASH_JOIN_REQUESTS : used_by
    CRASHES ||--|{ CRASH_MEMBERSHIPS : has
    CRASHES ||--o{ CRASH_JOIN_TOKENS : has
    CRASHES ||--|| CRASH_JOIN_SETTINGS : configures
    CRASHES ||--o{ CRASH_JOIN_REQUESTS : receives
```

### Deposits and sharing

```mermaid
erDiagram
    ACCOUNTS {
        int id PK
    }
    CRASHES {
        int id PK
    }
    BODIES {
        int id PK
    }
    DEPOSITS {
        int id PK
        int body_record_id FK
        int account_id FK
        int crash_id FK
        string attribution
    }
    CRASH_DEPOSIT_SHARES {
        int source_deposit_id PK,FK
        int crash_id PK,FK
        int crash_deposit_id FK
    }
    PLUGIN_FEED_EVENTS {
        int id PK
        int account_id FK
    }
    BODIES ||--o{ DEPOSITS : contains
    ACCOUNTS o|--o{ DEPOSITS : source_owner
    CRASHES o|--o{ DEPOSITS : crash_owner
    ACCOUNTS ||--o{ PLUGIN_FEED_EVENTS : has_feed_events
    DEPOSITS ||--o{ CRASH_DEPOSIT_SHARES : source
    DEPOSITS ||--o{ CRASH_DEPOSIT_SHARES : copy
    CRASHES ||--o{ CRASH_DEPOSIT_SHARES : contains
```

### Location commodities

```mermaid
erDiagram
    ACCOUNTS {
        int id PK
    }
    BODIES {
        int id PK
    }
    LOCATION_MATERIALS {
        int id PK
        int account_id FK
        int body_record_id FK
        int location_key
        string material
    }
    PENDING_LOCATION_MATERIALS {
        int id PK
        int account_id FK
        int location_key
    }

    BODIES ||--o{ LOCATION_MATERIALS : contains
    ACCOUNTS ||--o{ LOCATION_MATERIALS : reports
    ACCOUNTS ||--o{ PENDING_LOCATION_MATERIALS : stages
```

Each deposit belongs to either an account as a source deposit or a crash as a crash deposit, not both. `PLUGIN_FEED_EVENTS.deposit_id` is not a foreign key to `DEPOSITS`; it preserves deletion tombstones. `QUEUE_JOBS` is operational and has no domain-table relationship, so it is not shown.

## Identity and plugin access

### `accounts`

- Fields: `id`, `frontier_subject`, `commander_display_name?`, `plugin_key_ciphertext?`, `plugin_key_digest?`, `plugin_key_issued_at?`, `plugin_downloads_enabled`, `plugin_feed_revision`, `created_at`, `updated_at`
- `commander_display_name` may be null before the player sets it. After a nonblank value is stored, updates shall preserve a nonblank value.
- Constraints: `frontier_subject` is required, unique, and is the stable Frontier login identity. Each account represents one Frontier commander identity. The account row is also the internal commander identity when plugin access is configured; there is no separate commanders table or commander ID. An account may exist without plugin access.
- Plugin key fields are all null when plugin access is revoked. A current key has a non-null ciphertext, keyed digest, and issue timestamp. `plugin_key_digest` is unique and supports authentication lookup. Store the key encrypted so the owner can view it. A new key can be stored only after revocation clears the current fields.
- `plugin_feed_revision` records the latest allocated account feed revision. Increment it atomically before publishing a feed event.
- `plugin_downloads_enabled` defaults to true. It controls only RhinoSpotter feed downloads; uploads remain enabled.

## Crashes and membership

### `crashes`

- Fields: `id`, `name`, `description?`, `is_public`, `created_at`, `updated_at`
- Constraints: public discovery controls listing/join visibility only; it never grants deposit access to non-members.

### `crash_memberships`

- Fields: `crash_id`, `account_id`, `role`, `created_at`
- Constraints: `(crash_id, account_id)` is the primary key. `role` is `owner`, `moderator`, or `member`. `created_at` records when the membership was created (the join time). Each crash has exactly one owner, represented by one membership row.

### `crash_join_settings`

- Fields: `crash_id`, `link_enabled`, `link_requires_approval`, `public_join_requires_approval`
- Constraints: `crash_id` is the primary key. Public joining is enabled only when `crashes.is_public` is true. Invitations are not supported.

### `crash_join_tokens`

- Fields: `id`, `crash_id`, `token_type`, `token_digest`, `created_by`, `use_policy`, `expires_at?`, `created_at`
- Constraints: `created_by` references the account that created the token. The product creates `code` values. The stored `token_type` field remains compatible with older `link` values; `use_policy` is one-use, time-limited, or permanent. A time-limited token has an expiry. Store a digest rather than a reusable plaintext token. Revoking a token deletes its row; consuming a one-use token deletes its row when its join request is submitted, including when approval is required.

### `crash_join_requests`

- Fields: `id`, `crash_id`, `account_id`, `join_method`, `join_token_id?`, `status`, `requested_at`, `decided_at?`, `decided_by?`
- Constraints: `decided_by` references the account that decided the request. `status` is `pending`, `approved`, or `rejected`; `join_method` is link/code or public discovery. Token consumption and request creation are one transaction. When deleting a consumed or revoked token, set any `join_token_id` references to null so request history remains.

## Deposit hierarchy and sharing

### `bodies`

- Fields: `id`, `system_address`, `body_id`, `body`, `planet_type?`, `location_count?`, `gravity?`, `surface_temperature?`, `volcanism?`, `radius`, `spansh_checked_at?`
- Constraints: a body exists only after its system address, body ID, and radius are resolved. Match bodies by `(system_address, body_id)`. `spansh_checked_at` records the latest complete explicit Spansh result. Save planet type and location count together only when the same response contains a landable matching body, a non-empty subtype, and a non-negative integer mining-location signal. Missing or failed Spansh data is not a zero count, but an explicit integer zero is valid. There is no manual metadata entry. Gravity is stored in g, surface temperature in kelvin, and radius in metres. An upload may initially supply radius, while an explicit Spansh result stores the canonical complete physical metadata.

### `systems`

- Fields: `system_address` (primary key), `name`, `coordinate_x?`, `coordinate_y?`, `coordinate_z?`, `spansh_checked_at?`
- Constraints: the system address is a natural primary key. Coordinates are galactic light-year values from the Spansh `system.coords` object. The system record is canonical for system identity and coordinates; bodies reference it through `system_address`.

### `deposits`

- Fields: `id`, `deposit_type`, `account_id?`, `crash_id?`, `plugin_deposit_id?`, `body_record_id`, `location`, `commander`, `latitude?`, `longitude?`, `heading?`, `material?`, `rigs?`, `amount?`, `density?`, `terrain?`, `depleted?`, `depleted_at?`, `mined_again_at?`, `marked_at?`, `updated_at?`, `received_at`, `payload_snapshot?`, `created_at`
- Constraints: `deposit_type` is `source` or `crash`. Source rows require `account_id` and `plugin_deposit_id`; crash rows require `crash_id`. The source-only fields (`plugin_deposit_id`, `payload_snapshot`) are null on crash rows. `commander` is a string. It is the uploaded commander name for a source deposit and either the uploaded commander name or `anonymous` for a crash deposit. It does not link to an account or retain account identity. Unique `(account_id, plugin_deposit_id)` for source rows.
- `location` is a required integer stored directly on each deposit; a missing plugin value maps to `0` (unassigned), and positive values are numbered mining locations. It is not a foreign key to `locations`; when `bodies.location_count` is set, the value must not exceed it.
- `id` is globally unique and stable while a deposit exists; it is sent as RhinoSpotter's downloadable deposit `id`. Removing a source deletes its deposit row and payload. A later upload of that source creates a new server ID. Source rows preserve all uploaded fields in `payload_snapshot`, including `planet_radius` and unknown fields. Crash rows store current typed deposit data and display attribution without a raw payload snapshot or source-only fields. Radius is read from the referenced body and serialized into the RhinoSpotter wire field `planet_radius`.
- Store the plugin's `updated_at` value directly. On source rows, `received_at` records the server receipt time. On crash rows, both fields describe the latest applied source state; `received_at` stores that source state's receipt time. A non-null `updated_at` outranks null; the latest `received_at` breaks ties, including when both source timestamps are null. Apply newer state and its ordering fields to the crash row. Older uploads must not overwrite newer state. Deleting a source row does not delete its crash copy or clear the copy's data or ordering fields.

### `plugin_feed_events`

- Fields: `id`, `account_id`, `revision`, `deposit_id`, `change_type`, `payload_snapshot`, `created_at`
- Constraints: unique `(account_id, revision)`; `deposit_id` is the corresponding `deposits.id` value, not a foreign key, so tombstones remain after source rows are removed. `change_type` is `upsert` or `deleted`. The payload contains the deposit or deletion tombstone. Keep only the latest event for each `(account_id, deposit_id)`. A current deletion event remains until a later upsert replaces it.

Return each accessible source or crash row as its own downloaded deposit; do not aggregate matching rows server-side. RhinoSpotter merges matching deposits locally. Serialize `commander` as `spotted_by`.

## Crash contribution tracking

### `crash_deposit_shares`

- Fields: `source_deposit_id`, `crash_id`, `crash_deposit_id`
- Constraints: `(source_deposit_id, crash_id)` is the primary key. The crash deposit shall belong to the named crash. Delete the contribution link when its source, crash deposit, or membership is deleted. A crash deposit remains when it has no contribution links.
- Use the source deposit's `updated_at` for the latest shared update time. Do not store duplicate attribution or synchronization timestamps.

## Location commodities

### `materials`

- Fields: `id`, `name`, `abbreviation`, and `category`
- Constraints: unique `name`. Abbreviations are display-only and are not unique.
- This table is the RhinoSpotter material catalogue. `category` is a direct label such as `element`, `chemical`, or `mineral`; the model does not normalize it into a separate table.
- Startup runs the idempotent `MaterialsSeed`. The seed can also run with `bin/cake.php seeds run Materials`.

### `location_materials`

- Fields: `id`, `account_id`, `body_record_id`, `location_key`, `material_key`, `material`, `saved_at`, `revision`, `deleted`, `created_at`, `updated_at`
- Constraints: unique `(account_id, body_record_id, location_key, material_key)`.
- One row exists for each material that the player has synchronized. `material` and `material_key` always contain the material name. An empty set marks existing rows as deleted and creates no new row when no material state exists.
- A later upload that contains a deleted material reactivates its row. The upload updates `saved_at`, `revision`, and `deleted` on that row.
- `deleted` rows retain the latest compact tombstone for RhinoSpotter's retry-safe seen cursor. Current browsing includes only rows where `deleted` is false.
- The service replaces one complete set in one transaction. It updates `saved_at` and allocates one account `plugin_seen_revision` for each accepted location change.

### `pending_location_materials`

- Fields: `id`, `account_id`, `system_name`, `body_name`, `location_key`, `payload_snapshot`, `saved_at`, `status`, `processing_job_id?`, `claimed_at?`, `version`, `last_error?`, `resolution_attempts`, `received_at`, `created_at`, `updated_at`
- An index covers `(account_id, system_name, body_name, location_key, saved_at)`. The primary key remains unique because each unresolved `saved_at` state has its own row.
- These rows hold complete unresolved RhinoSpotter sets. Every accepted row receives one queue job. Newer uploads append instead of replacing an older pending version.
- They remain outside current browsing and downloads. Spansh resolution applies `saved_at` ordering across matching pending rows. Active state comparison prevents an older pending row from replacing a newer resolved state.

`MaterialsTable` provides alphabetical catalogue order and validates complete RhinoSpotter selections. `RhinoSpotterSeenMaterialService` owns wire parsing, ordering, persistence, and private seen-feed pagination. The website has read-only access to synchronized private records.

## Operational table

### `pending_source_deposits`

- Fields: `id`, `account_id`, `plugin_deposit_id`, `payload_snapshot`, `status`, `processing_job_id?`, `claimed_at?`, `version`, `last_error?`, `resolution_attempts`, `updated_at`, `received_at`, `created_at`
- Constraints: unique `(account_id, plugin_deposit_id)`. `status` is `pending` or `failed`. Pending rows are private to `account_id` and are not bookmarks, browsing rows, sharing inputs, or plugin-feed deposits. Repeated uploads replace the latest pending state according to the normal source update-order rules and reset a failed row to `pending` because the new upload is an explicit new state. A failed row is not automatically placed back on the queue. Deleting a failed row removes only the pending upload. No source deposit or feed event exists until successful resolution promotes the row.
- `version` increments whenever a newer upload replaces the pending state. Every accepted pending version receives one queue job. The claim fields record the job that currently owns that version. A worker may change a row only while the pending ID, version, and job claim match.

### Queue jobs

- `dereuromark/cakephp-queue` owns the `queued_jobs` and `queue_processes` operational tables.
- One Spansh system task exists. Its payload stores the pending kind, row ID, version, and requested system identity. The kind separates deposit rows from seen-material rows that use overlapping primary-key values.
- The task first checks persisted system and body identity data. It calls Spansh only when local data cannot resolve the claimed version. A worker may claim matching unclaimed seen-material rows for the resolved system.
- Queue creation requires the referenced pending version to be `pending`; a `failed` row requires a newer upload or an explicit retry request. Jobs are unique by pending kind, row ID, and version.
- The task uses zero automatic retries. A complete run finishes normally. A run that cannot resolve all matching pending uploads, or receives incomplete scouting metadata, completes with `incomplete` status. A request or malformed system failure is terminal and retains the job failure. Plugin reservation, completion, stale recovery, terminal failure status, and worker process state belong to the plugin.

## Cross-cutting constraints

- `deposits.id` is the exception to internal-only primary keys: expose it as RhinoSpotter's server `id`, keep it globally unique, and never reuse it. Store event and lifecycle timestamps in UTC.
- `crash_memberships` uses `(crash_id, account_id)` as its primary key. `crash_deposit_shares` uses `(source_deposit_id, crash_id)` as its primary key. `crash_join_settings` uses `crash_id` as its primary key. These tables have no independent identity: no separate domain record or relationship needs a surrogate ID.
- Surrogate IDs remain on entities that need stable references or lifecycle history, including deposits, locations, commodity records, and include or contribution records. Natural composite keys remain where the complete pair or triple is the entity identity.
- The account row is the internal commander identity, so account and commander data cannot drift through separate rows. Enforce one Frontier identity per account and unique account/plugin-deposit identity.
- Enforce foreign keys and delete behavior so removing private account/source data cannot remove crash-owned deposits, commodity aggregates, or their location-commodity contribution records. Deposit attribution is a string without an account link, so account deletion preserves the stored attribution.
- Membership removal changes plugin-feed availability on the next download without deleting crash-owned records.
- Ownership changes, membership transitions, one-use token consumption, and account deletion are transactional.
- Database migration bookkeeping is framework-managed and is not part of the domain schema above.
