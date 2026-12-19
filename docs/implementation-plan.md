# Implementation plan

## Purpose

This plan sequences implementation based on the design decisions recorded in the project documentation.

## Implementation progress

- Current milestone: 1. Application and database foundation.
- Next target: 1.1 Application shell.
- [ ] Publish the browser API contract as an OpenAPI document before implementing the common browser API behavior in target 1.4. Define request and response schemas, validation errors, authentication, and status codes from the [REST API design](design/rest-api-design.md).

Mark a target complete only after its check passes. Mark a milestone complete only after its exit check passes. Update the current milestone and next target as work progresses.

## Milestones

Complete the numbered targets in each milestone in order. Each target has a check to show when it is ready for the next target. Use the milestone exit check to verify the combined behavior.

### 1. Application and database foundation

1. [ ] **Application shell:** Create the CakePHP application and Docker image. Add the Vue 3 and TypeScript SPA, built with Vite and served by the application. Reserve `/api/v1` for the browser API and `/submit` for RhinoSpotter.
   **Check:** The container serves the SPA and a browser API smoke endpoint.
2. [ ] **Persistent data and migrations:** Load configuration and secrets from environment variables. Store the SQLite database and other persistent data on a host bind mount. Run migrations once at startup before web and worker processes; prevent concurrent migration runs and abort startup on failure.
   **Check:** A restart retains data; a migration failure prevents startup.
3. [ ] **Database and queue support:** Configure SQLite by default, with MySQL and PostgreSQL alternatives. Add migrations and integration-test setups for all three. Run a database-backed queue worker in the web container under `supervisord`.
   **Check:** Migrations and a queued test job succeed on each database engine.
4. [ ] **Common API behavior:** Add JSON envelopes, cursor pagination, validation, problem responses, and CSRF protection.
   **Check:** Contract tests cover response shapes, pagination limits, validation errors, and CSRF rejection.

- [ ] **Exit check:** the same initial schema, queue smoke tests, and common API contract tests work against SQLite, MySQL, and PostgreSQL. Migration failure prevents startup. Replacing the application container does not lose persistent data.

### 2. Accounts, commanders, and plugin credentials

1. [ ] **Account model:** Add email/password accounts and optional commander identity fields on the account row. Do not create a separate commanders table.
   **Check:** Account uniqueness and password storage constraints pass on each database engine.
2. [ ] **Website access:** Add registration, sign-in, sign-out, account preferences, session handling, and administrator-assisted password recovery. Do not expose application data to logged-out visitors.
   **Check:** Session, CSRF, logged-out access, and recovery tests pass.
3. [ ] **Plugin credentials:** Issue access keys with encrypted storage and keyed lookup digests. Let the owner view, rotate, and revoke the key.
   **Check:** Rotation invalidates the old key and revocation prevents further use.
4. [ ] **Frontier identity:** Add the one-to-one identity relationship and linking flow behind an integration boundary. Keep OAuth disabled until the application key is available.
   **Check:** Tests with a substitute identity provider cover linking, sign-in, and recovery rules.

- [ ] **Exit check:** tests cover session and CSRF behavior, logged-out access, administrator-assisted recovery, key issue/rotation/revocation, and Frontier linking and recovery rules.

### 3. Crash membership and access

1. [ ] **Crash and roles:** Create crashes with owner memberships. Add member and moderator roles, member removal, and leaving a crash.
   **Check:** Membership and role permissions prevent unauthorized access and changes.
2. [ ] **Ownership and deletion:** Let owners and moderators change member/moderator roles. Let only the owner transfer ownership to a moderator. Enforce ownership transfer and crash deletion rules in transactions.
   **Check:** Ownership remains unique, and deletion fails while other members remain.
3. [ ] **Join settings and tokens:** Add authenticated public discovery and link/code settings, including token expiry, use limits, and revocation. Do not implement invitations or account search.
   **Check:** Tests cover discovery visibility and each token lifecycle.
4. [ ] **Join requests:** Add immediate joining and moderator approval. Consume one-use tokens and create requests transactionally.
   **Check:** Concurrent requests cannot use one token twice or create duplicate memberships.

- [ ] **Exit check:** tests cover discovery access, each join method, one-use token consumption with and without approval, role permissions, ownership transfer, and crash deletion. Concurrent requests cannot use a one-use token twice or create duplicate memberships.

### 4. Bookmark ingestion and sharing

1. [ ] **Bookmark data model:** Add system/body/location identity, source bookmarks, and per-crash copies with merge timestamps and string attribution.
   **Check:** Source and crash records remain separate across accounts and crashes.
2. [ ] **Upload ingestion:** Implement RhinoSpotter upload handling idempotently by account/commander identity and local plugin ID. Preserve uploaded values and unknown fields alongside typed search and matching fields. Complete the `/submit` response protocol in milestone 5.
   **Check:** Compatibility fixtures and repeated uploads retain one source record per identity.
3. [ ] **Matching and sharing:** Apply RhinoSpotter 8.5.0 matching, including its 120 m threshold and radius/coordinate fallback. Prevent older source state from overwriting newer crash data. Add private-by-default share-everything and include rules for existing and future bookmarks.
   **Check:** Matching, update ordering, rule changes, and cross-crash isolation tests pass.
4. [ ] **Attribution and removal:** Add account-wide and per-crash attribution preferences. Let players remove their source bookmarks without deleting crash copies; do not allow website edits to uploaded data.
   **Check:** Attribution and source-removal tests preserve the expected crash records.

- [ ] **Exit check:** compatibility fixtures, duplicate/retry uploads, sharing and attribution changes, source removal, cross-crash isolation, and matching/update edge cases pass.

### 5. RhinoSpotter download synchronization

1. [ ] **Feed and IDs:** Add per-commander change events and use each unified `deposits.id` as the globally unique, stable plugin server ID. Return accessible source and crash rows separately.
   **Check:** Deposit IDs remain stable across updates, and feed events support independent cursors.
2. [ ] **Download protocol:** Return `rev` on successful upload and probe responses. Add cursor `0`, paginated downloads, `more`, and reload support.
   **Check:** Protocol tests cover empty probes, page boundaries, and reloads without skipping changes.
3. [ ] **Access changes:** Emit deleted tombstones when a row becomes inaccessible, including after membership changes. Re-upsert accessible matching rows after tombstones so RhinoSpotter can merge them locally.
   **Check:** Tests cover removal with matching personal and multiple crash deposits.
4. [ ] **Feed retention:** Retain compact tombstones indefinitely and compact superseded change events.
   **Check:** Multiple installations with independent cursors receive the required deletions after compaction.

- [ ] **Exit check:** protocol tests cover initial cursor `0`, empty probes, pagination, reloads, multiple installations/cursors, row-ID stability, duplicate matching deposits, tombstones followed by active re-upserts, and overlapping personal/crash access.

### 6. Browsing and location commodities

1. [ ] **Bookmark browsing:** Add authorized search with AND-combined filters, grouping by body and location, and list browsing.
   **Check:** Search results contain only accessible records and satisfy all selected filters.
2. [ ] **Location maps:** Add static maps for numbered locations. Keep unassigned locations and records without valid coordinates in lists only.
   **Check:** Map tests cover coordinate bounds, missing radius, and unassigned locations.
3. [ ] **Body metadata:** Add manual count and planet-type entry and explicit Spansh lookup jobs. Show job status in the UI and apply the documented source and failure rules.
   **Check:** Tests cover successful and incomplete responses, manual values, and lookup status.
4. [ ] **Commodity records and scouting:** Add the planet-type catalogue and private and crash-shared commodity records, including multi-select, unions, moderator controls, and contributor anonymization. Show known counts, locations, deposits, and commodity-record presence for scouting.
   **Check:** Tests cover catalogue validation, privacy, crash unions, moderator permissions, and scouting data.

- [ ] **Exit check:** tests cover access control, filters, map and unassigned-location behavior, explicit lookup success and failure, incomplete count responses, manual values when a field is missing, commodity validation, crash unions, and moderator permissions.

### 7. Account deletion and operational hardening

1. [ ] **Deletion preconditions:** Reject account deletion while the account owns a crash. Require ownership transfer or crash deletion first.
   **Check:** The account and its data remain unchanged when deletion is rejected.
2. [ ] **Atomic data removal:** Delete private data and memberships while preserving crash-owned records and attribution and anonymizing contributors. Serialize deletion with crash creation and ownership transfers to the account.
   **Check:** Tests cover rollback, concurrent ownership changes, retained shared data, and contributor anonymization.
3. [ ] **Operational protections:** Complete password/key protections, API rate limits, and audit-safe logging.
   **Check:** Tests cover rate-limit responses and verify that logs do not expose credentials or full bookmark payloads unnecessarily.
4. [ ] **Recovery procedures:** Document operator-managed backup, restore, and container-update procedures for each supported database engine.
   **Check:** Restore a backup for SQLite, MySQL, and PostgreSQL and verify the restored data.

- [ ] **Exit check:** tests cover deletion rejection for owners, concurrent ownership changes, removal of private data, and retention and anonymization of shared data. Rate limits and backup restores work as documented.
