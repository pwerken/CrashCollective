# Implementation plan

## Purpose

This plan delivers demoable product increments. Each milestone adds one usable flow before the project starts the next flow. Technical work belongs to the milestone that first needs it.

Milestones 1 through 10 are pre-release development. They may include breaking changes. They do not require backwards compatibility or upgrade migrations.

The container deployment in milestone 11 is the first public release. Milestone 12 and later shall preserve compatibility for released behavior and provide upgrade migrations for released persistent data.

## Implementation progress

- Current milestone: 8. Location commodities.
- Next target: 8.4 Crash commodity union and plugin projection.
- [x] Publish the browser API contract as an OpenAPI document before implementing real account behavior in milestone 5. Define request and response schemas, validation errors, authentication, and status codes from the [browser API contract](../src/Controller/Api/V1/README.md).

Mark a target complete only after its check passes. Mark a milestone complete only after its exit check passes. Update the current milestone and next target as work progresses.

## 1. Single-user synchronization foundation

This milestone delivers a demoable upload and download loop for one test account. The application uses SQLite and a test plugin key.

1. [x] **Application shell:** Create the CakePHP application. Add the Vue 3 and TypeScript SPA, build it with Vite, and serve it from the application. Run the application directly from source. Reserve `/api/v1` for the browser API and `/submit` for RhinoSpotter.
   **Check:** The source application serves the SPA and a health endpoint.
2. [x] **Persistent bookmark storage:** Store the SQLite database and other persistent data in configured local paths. Run migrations once at application startup and abort startup on a migration failure.
   **Check:** An application restart retains data, and a migration failure prevents startup.
3. [x] **Plugin access:** Add a test account and authenticate `/submit` with a test key. Do not expose the key in source control or logs.
   **Check:** The valid key can upload data, and an invalid key cannot.
4. [x] **Single-user upload:** Preserve uploaded values and unknown fields alongside typed search and matching fields. Make repeated uploads idempotent by account or commander identity and local plugin ID.
   **Check:** A representative RhinoSpotter fixture creates one source bookmark after repeated uploads.
5. [x] **Retry-safe download:** Add stable deposit IDs, per-commander change events, independent cursors, and successful upload and probe `rev` values. Return the player's source rows.
   **Check:** Upload, restart, and download tests recover without duplicate or skipped rows.
6. [x] **Synchronization list:** Add a simple read-only SPA view that lists synchronized bookmarks and shows the latest upload or download result.
   **Check:** A bookmark uploaded through `/submit` appears in the SPA.

- [x] **Exit check:** one test account can upload a RhinoSpotter fixture, restart the source application, retain the bookmark, and redownload it with a stable ID and retry-safe cursor.

## 2. Bookmark upload compatibility

1. [x] **Compatibility fixtures:** Expand RhinoSpotter fixtures to cover the uploaded values and unknown fields used by the current plugin protocol.
   **Check:** Fixtures retain all supported and unknown uploaded data.
2. [x] **Location identity:** Add system, body, and numbered-location identity. Separate the source bookmark from later crash-owned copies.
   **Check:** Source identity tests preserve the required matching fields.
3. [x] **Update ordering:** Prevent older source state from overwriting newer stored data after retries or delayed requests.
   **Check:** Out-of-order upload tests retain the newest stored state.

- [x] **Exit check:** current RhinoSpotter compatibility fixtures pass. Repeated and out-of-order uploads remain idempotent and preserve source data.

## 3. Download protocol completion

1. [x] **Paged feed:** Add cursor `0`, pagination, `more`, and reload support for the per-commander feed.
   **Check:** Protocol tests cover empty probes and page boundaries without skipped changes.
2. [x] **Multiple installations:** Keep independent cursors and stable row IDs across uploads and updates.
   **Check:** Two installations with independent cursors receive the same required state.
3. [x] **Delete feed state:** Emit tombstones when a source row becomes unavailable.
   **Check:** A removed source row produces a deletion event. Clients that request the `deleted` feature receive it. Older clients skip it and advance their cursor past it.
4. [x] **Feed retention:** Retain the latest compact event for each deposit and compact superseded changes and tombstones.
   **Check:** A delayed cursor receives required tombstones after compaction.

- [x] **Exit check:** protocol tests cover initial cursor `0`, empty probes, retries, page boundaries, reloads, multiple installations, stable IDs, and delayed cursors.

## 4. Private bookmark browsing

1. [x] **Authorized browser API:** Add JSON envelopes, cursor pagination, validation, and explicit problem responses for private bookmark endpoints.
   **Check:** Contract tests cover response shapes, pagination limits, and validation errors.
2. [x] **Bookmark filters:** Add authorized search with AND-combined filters, grouping by body and location, and list browsing.
   **Check:** Search returns only the test account's records and satisfies every selected filter.
3. [x] **Source removal:** Let a player remove a source bookmark without allowing website edits to uploaded values.
   **Check:** Removal tests hard-delete the source through the supported flow and publish a tombstone.

- [x] **Exit check:** the test user can browse, filter, group, remove, and resynchronize personal bookmarks.

## 5. Frontier accounts and plugin credentials

1. [x] **Frontier integration boundary:** Store the unique Frontier subject on the account and add an identity-provider boundary. Keep OAuth disabled until the application key is available.
   **Check:** Substitute-provider tests cover account linking, sign-in, and recovery rules.
2. [x] **Real accounts:** Add Frontier account sign-in, sign-out, session handling, and account preferences. Do not expose application data to logged-out visitors.
   **Check:** Session, logged-out access, and provider failure tests pass.
3. [x] **CSRF protection:** Add CSRF protection to all state-changing browser requests.
   **Check:** Contract tests reject requests without a valid CSRF token.
4. [x] **OpenAPI enforcement:** Publish the browser API contract before enabling real account endpoints, then enforce it with contract tests.
   **Check:** The implemented API matches the published request and response schemas and status codes.
5. [x] **Plugin keys:** Issue, view, and revoke plugin keys. Store keys encrypted and use keyed digests for lookup. Require revocation before another key can be issued.
   **Check:** A current key prevents another issue, and revocation prevents further use.
6. [x] **Key replacement:** Use real key management for RhinoSpotter access.
   **Check:** Test fixtures use the new key flow without exposing credentials.

- [x] **Exit check:** a Frontier user can sign in, issue a plugin key, upload and download bookmarks, and browse personal data. Session, CSRF, provider, key issue, and revocation tests pass.

## 6. Crash membership and sharing

1. [x] **Crash membership:** Create crashes with owner memberships. Add member and moderator roles, member removal, and leaving a crash.
   **Check:** Membership and role permissions prevent unauthorized access and changes.
2. [x] **Ownership rules:** Add moderator role changes, owner transfer, unique ownership, and deletion rules in transactions.
   **Check:** Ownership remains unique, and deletion fails while other members remain.
3. [x] **Join flows:** Add authenticated public discovery, join codes, code expiry, use limits, revocation, immediate joining, and moderator approval. Do not add invitations or account search.
   **Check:** Tests cover discovery and each token or approval lifecycle.
4. [x] **Crash bookmark copies:** Create per-crash copies for all existing and future personal bookmarks while membership is active.
   **Check:** Joining shares existing bookmarks, future uploads reach every joined crash, and no other crash changes.
5. [x] **RhinoSpotter matching and merging:** Apply RhinoSpotter 9.0.0 bookmark matching, including the 120 m threshold and radius or coordinate fallback. Match shares directly into crash-owned copies without a source-to-copy mapping table. Defer the optional `maps` feature to milestone 9.
   **Check:** Matching tests cover the required threshold and fallback cases and create the expected crash-owned copies.
6. [x] **Crash browsing and download:** Add shared crash search and return accessible source and crash rows separately in the download feed.
   **Check:** A member can browse and download shared crash bookmarks without seeing another crash's data.
7. [x] **Access removals:** Emit deleted tombstones after membership or share-rule changes, then re-upsert accessible matching rows where needed.
   **Check:** Tests cover overlapping personal and crash access without incorrect permanent deletion.
8. [x] **Attribution:** Preserve the attribution value supplied by RhinoSpotter on crash records.
   **Check:** Named and anonymous source uploads and source-removal tests preserve the expected attribution on crash records.

- [x] **Exit check:** multiple Frontier users can join a crash, match and share selected bookmarks, browse shared data, and receive correct additions, tombstones, and re-upserts. Permission, token-concurrency, matching, and cross-crash isolation tests pass.

## 7. Body metadata and scouting data

1. [x] **Spansh body metadata contract:** Define the supported system coordinates, planet type, location count, gravity, temperature, volcanism, and radius. Persist the lookup result and test extraction from a Spansh system dump. Do not add manual entry.
   **Check:** Contract tests extract complete metadata, reject incomplete data, and accept an explicit zero count.
2. [x] **Spansh jobs:** Add a database-backed queue worker and one Spansh task with `dereuromark/cakephp-queue`. Queue one job for each pending state version, use local system/body data first, and fetch Spansh when local identity data are insufficient. Keep the job disabled until the integration is configured.
   **Check:** Versioned substitute-provider jobs complete and record status. Failed pending deposits are not retried automatically.
3. [x] **Lookup rules:** Apply the documented source, incomplete-response, and failure rules for job results.
   **Check:** Tests cover successful, incomplete, and failed cases without changing a previous complete result.
4. [x] **Job status:** Add an admin-only SPA page for Spansh job and worker status. Show each player their pending-upload count and pending or failed uploads. Let a player remove a failed upload. Let only a site administrator retry a failed upload and create or reuse its system job.
   **Check:** Queue state is never exposed to a regular player. The player can remove a failed upload. An administrator can observe terminal job state and retry a failed upload with one job for the new pending version.

- [x] **Exit check:** Spansh system-job results follow the source and failure rules, reuploads replace pending state, regular accounts cannot create queue work, and the worker restarts without losing queued work.

## 8. Location commodities

1. [x] **Seen-material contract and commodity catalogue:** Define the RhinoSpotter 8.7.3 `seen_owner` upload and download protocol. Support the advertised feature only after this synchronization flow is complete. Add the database commodity catalogue and shared multi-select validation. Each upload set shall contain only `system`, `body`, integer `location`, the complete `materials` list, and `saved_at`.
   **Check:** Protocol fixtures cover 50-set batches, feature discovery, complete replacement, `materials: []`, stale update rejection, and unsupported catalogue values.
2. [x] **Private commodities:** Add private commodity records to read-only browsing and scouting. Apply RhinoSpotter seen-material uploads as complete replacements of the authenticated player's private set. Do not add website controls that create, edit, or remove private records. Keep plugin uploads separate from crash contributions.
   **Check:** RhinoSpotter updates replace the player's private set, `materials: []` removes it, and private records remain visible only to the owner.
3. [x] **Pending seen-material identity:** When RhinoSpotter uploads a seen-material set whose `system`, `body`, or both names are not yet present in the database, save the upload as pending and create or reuse a Spansh system job. Extend the existing Spansh worker to resolve and process pending seen-material sets as well as pending deposits. Apply the latest complete set after identity resolution, including `materials: []`, and reject older `saved_at` state. Keep unresolved or invalid sets pending or failed without changing an existing private set.
   **Check:** A seen-material upload with a missing system or body creates one pending state version and one Spansh job. The existing worker resolves it and applies all matching pending seen-material sets. Reuploads, stale updates, empty sets, failures, and retries preserve the expected private state.
4. [ ] **Crash commodity union and plugin projection:** Add shared commodity records, moderator controls, and contributor anonymization. Return one deduplicated, authorized RhinoSpotter download set per system, body, and numbered location. This set shall union the player's private set and all current crash unions. Apply the account's existing download-disable option to seen-material downloads as well as bookmark downloads. Do not encode a crash ID because the plugin has no crash identity and must receive one material set for a location.
   **Check:** Crash members see the correct union, RhinoSpotter receives no unauthorized or duplicate data, download-disable users receive no seen-material rows, and non-moderators cannot change restricted records.
5. [ ] **Scouting summary:** Show known counts, locations, deposits, body metadata, and commodity-record presence.
   **Check:** Scouting tests aggregate only authorized data.

- [ ] **Exit check:** private and shared commodity data passes RhinoSpotter 8.7.3 contract, identity resolution, validation, replacement, deletion, privacy, download-disable, authorized-union, moderator, anonymization, pagination, and scouting tests.

## 9. Team coverage maps

Define the requirements and detailed design before implementation. This milestone shall preserve the privacy and authorization rules for private data and for each crash. It shall also account for RhinoSpotter's 9.0.0 map protocol without introducing a separate group identity into the plugin.

1. [ ] **Coverage-map contract:** Define how private and crash coverage-map data maps to RhinoSpotter's `maps` upload and download records. Define ownership, replacement, deletion, and concurrent-update behavior.
   **Check:** The reviewed design covers private data, each crash, multiple authorized crashes, and protocol retries without ambiguous ownership.
2. [ ] **Coverage-map synchronization:** Advertise the `maps` feature after its endpoint support is complete. Upload, download, and retain authorized drive points and location center or border values.
   **Check:** Protocol tests cover replacement, removal, pagination, retries, stale updates, and an older server response without the feature.
3. [ ] **Coverage-map access:** Apply the same private and crash access rules to uploaded and downloaded map data.
   **Check:** Access tests prove that players and current crash members receive only authorized map data.
4. [ ] **Coverage-map browsing:** Show synchronized coverage on website maps without weakening the existing bookmark and crash authorization rules.
   **Check:** A browser test shows the correct authorized coverage with bookmark map behavior.

- [ ] **Exit check:** RhinoSpotter 9.0.0 and the website synchronize team coverage maps with correct ownership, privacy, crash access, retries, and stale-update handling.

## 10. Post-release production hardening

1. [ ] **Multi-database support:** Add MySQL and PostgreSQL integration setups and make all migrations and application tests pass on each supported engine.
   **Check:** The same schema and core feature contract tests pass on SQLite, MySQL, and PostgreSQL.
2. [ ] **Account deletion:** Reject deletion while the account owns a crash. Remove private data and memberships atomically while preserving required shared data, attribution, and anonymization.
   **Check:** Rejection, rollback, and concurrent ownership-change tests pass.
3. [ ] **Operational protections:** Add password or key protections where applicable, API rate limits, and audit-safe logging.
   **Check:** Rate-limit tests pass, and logs do not expose credentials or full bookmark payloads.
4. [ ] **Multi-database migration safety:** Keep concurrent migration protection and startup ordering working for every supported database.
   **Check:** Concurrent startup and migration-failure tests pass for SQLite, MySQL, and PostgreSQL.
5. [ ] **Recovery procedures:** Document operator-managed backup, restore, and container-update procedures for every supported database engine.
   **Check:** A restored backup for SQLite, MySQL, and PostgreSQL contains the expected data.

- [ ] **Exit check:** the complete user and plugin flows pass on every supported database. Deletion, concurrency, rate-limit, logging, startup, and restore checks pass.

## 11. Container deployment and first public release

1. [ ] **Application image:** Create the production Docker image after Frontier accounts work from source. Include the CakePHP application and built SPA assets.
   **Check:** The container serves the SPA, browser API, and RhinoSpotter endpoint.
2. [ ] **Persistent container data:** Store the SQLite database and other persistent data on a host bind mount.
   **Check:** Replacing the application container retains data.
3. [ ] **Container startup:** Run migrations once during startup before the web and worker processes. Prevent concurrent migration runs and abort startup on failure.
   **Check:** Concurrent startup is safe, and migration failure prevents process startup.

- [ ] **Exit check:** the first public release delivers the completed Frontier account and synchronization flows from a container, retains persistent data across replacement, and starts processes only after successful migrations.

## 12. Location maps

1. [ ] **Numbered location maps:** Add static maps for numbered locations with valid coordinate and radius data.
   **Check:** Map tests cover valid coordinate bounds and missing radius behavior.
2. [ ] **Unmapped records:** Keep unassigned locations and records without valid coordinates in list views only.
   **Check:** List results retain unmapped records without rendering an invalid map point.
3. [ ] **Map browsing:** Add maps to the private and crash bookmark views without weakening access control.
   **Check:** A browser test shows only authorized map points.

- [ ] **Exit check:** authorized mapped deposits appear on maps, while missing or invalid map data remains available in list results.
