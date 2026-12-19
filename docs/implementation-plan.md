# Implementation plan

## Purpose

This plan sequences implementation based on the design decisions recorded in the project documentation. See the [project overview](project-overview.md) for the current phase and phase gates.

Publish the browser API contract as an OpenAPI document during implementation planning. Define the request and response schemas, validation errors, authentication, and status codes from the [REST API design](design/rest-api-design.md).

## Milestones

### 1. Application and database foundation

- Create the CakePHP application and Docker image.
- Add the Vue 3 + TypeScript SPA and browser-facing JSON API under `/api/v1` to the same application deployment; use Vite for assets and keep the RhinoSpotter-compatible endpoint at `/submit`.
- Use a host bind mount for the SQLite database and other persistent application data.
- Read deployment configuration from environment variables, including database connections and secrets.
- Include a database-backed queue and worker in the web container, managed by `supervisord`.
- Run migrations once at container startup before starting web/worker processes; verify migration failure prevents startup and migrations are not run concurrently.
- Configure database connections so SQLite is the default and MySQL/PostgreSQL can be selected without application-level schema changes.
- Add migrations and integration-test setups for SQLite, MySQL, and PostgreSQL. Verify the queue driver works with each engine.
- Implement the common browser API contract, including JSON envelopes, cursor pagination, problem responses, validation, and CSRF protection.

**Exit check:** the same initial schema, queue smoke tests, and common API contract tests work against SQLite, MySQL, and PostgreSQL. Migration failure prevents startup. Replacing the application container does not lose persistent data.

### 2. Accounts, commanders, and plugin credentials

- Implement email/password accounts with optional commander identity fields stored on the account row, the one-to-one Frontier-identity relationship, and authentication/session handling. Do not create a separate commanders table.
- Add registration, sign-in and sign-out, account preferences, and administrator-assisted password recovery. Do not expose application data to logged-out visitors.
- Issue commander access keys; store encrypted values and keyed lookup digests, allow the owner to view the current key, and support rotation and revocation.
- Add Frontier identity linking behind an integration boundary; keep the OAuth flow disabled until the application key is available.

**Exit check:** tests cover session and CSRF behavior, logged-out access, administrator-assisted recovery, key issue/rotation/revocation, and Frontier linking and recovery rules.

### 3. Crash membership and access

- Implement crashes, ownership, moderator/member roles, and the join methods.
- Add link/code lifecycle, authenticated public discovery, approval requests, and membership changes. Do not implement crash invitations or account search.
- Let owners and moderators change member/moderator roles. Let only the owner transfer ownership to a moderator.
- Enforce membership, ownership transfer, one-use token consumption, and crash deletion rules in transactions.

**Exit check:** tests cover discovery access, each join method, one-use token consumption with and without approval, role permissions, ownership transfer, and crash deletion. Concurrent requests cannot use a one-use token twice or create duplicate memberships.

### 4. Bookmark ingestion and sharing

- Implement the system/body/location hierarchy, source bookmarks, per-crash copies with stored merge timestamps and string attribution, and sharing configuration.
- Accept RhinoSpotter uploads idempotently by account/commander identity and local plugin ID; preserve uploaded values while exposing typed search/matching fields.
- Apply current RhinoSpotter matching behavior (120 m for 8.5.0, with the documented radius/coordinate fallback) and prevent stale source state from overwriting newer crash state.
- Add private-by-default sharing, share-everything and include rules for existing and future bookmarks, and account-wide and per-crash attribution behavior.
- Allow players to remove their own source bookmarks from the website without deleting crash copies. Do not allow website edits to uploaded bookmark data.

**Exit check:** compatibility fixtures, duplicate/retry uploads, sharing and attribution changes, source removal, cross-crash isolation, and matching/update edge cases pass.

### 5. RhinoSpotter download synchronization

- Implement per-commander change cursors, paginated responses, globally unique stable server IDs, and deleted tombstones.
- Use each unified `deposits.id` as the globally unique, stable plugin server ID; return each accessible source or crash deposit row separately.
- Let RhinoSpotter merge matching deposits locally. After tombstoning a row that lost access, re-upsert matching rows that remain accessible.
- Revoke plugin availability after membership changes while retaining crash-owned data.
- Retain compact tombstones indefinitely and compact superseded change events.

**Exit check:** protocol tests cover initial cursor `0`, empty probes, pagination, reloads, multiple installations/cursors, row-ID stability, duplicate matching deposits, tombstones followed by active re-upserts, and overlapping personal/crash access.

### 6. Browsing and location commodities

- Implement authorized search and AND-combined filters, grouping by body and location, list browsing, and static maps for numbered locations. Keep unassigned locations list-only.
- Add explicit Spansh location-count lookup and manual entry.
- Run explicit Spansh lookups as database-queued background jobs and expose their status in the UI.
- Add a planet-type commodity catalogue and private and crash-shared location commodity records, including manual multi-select recording, union behavior, moderator controls, and contributor anonymization.
- Show known counts, numbered locations, deposits, and commodity-record presence to help players identify scouting opportunities.

**Exit check:** tests cover access control, filters, map and unassigned-location behavior, explicit lookup success and failure, incomplete count responses, manual values when a field is missing, commodity validation, crash unions, and moderator permissions.

### 7. Account deletion and operational hardening

- Implement account deletion only when the account owns no crashes. Require ownership transfer or crash deletion first. Preserve crash-owned records and attribution, anonymize contributors, and remove private data.
- Serialize account deletion with crash creation and ownership transfers to the account.
- Complete password/key protections, API rate limits, and audit-safe logging. Document operator-managed backup/restore and container-update procedures, and test restores for each supported database engine.

**Exit check:** tests cover deletion rejection for owners, concurrent ownership changes, removal of private data, and retention and anonymization of shared data. Rate limits and backup restores work as documented.
