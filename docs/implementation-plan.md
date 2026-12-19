# Implementation plan

## Status

Draft sequence for implementation, based on the design decisions recorded in the project documentation. Develop and approve this plan in phase 3. Do not begin coding until phase 3 is explicitly complete.

Publish the API contract as an OpenAPI document during implementation planning.

## Milestones

### 1. Application and database foundation

- Create the CakePHP application and Docker image.
- Add the Vue 3 + TypeScript SPA and browser-facing JSON API under `/api/v1` to the same application deployment; use Vite for assets and keep the RhinoSpotter-compatible endpoint at `/submit`.
- Use a host bind mount for the SQLite database and other persistent application data.
- Read deployment configuration from environment variables, including database connections and secrets.
- Include a database-backed queue and worker in the web container, managed by `supervisord`.
- Run migrations once at container startup before starting web/worker processes; verify migration failure prevents startup and migrations are not run concurrently.
- Configure database connections so SQLite is the default and MySQL/PostgreSQL can be selected without application-level schema changes.
- Add migrations and a minimal integration-test setup for each database engine intended to be supported.

**Exit check:** the same initial schema and smoke tests work against SQLite, MySQL, and PostgreSQL; replacing the application container does not lose database or other persistent data.

### 2. Accounts, commanders, and plugin credentials

- Implement email/password accounts with optional commander identity fields stored on the account row, the one-to-one Frontier-identity relationship, and authentication/session handling. Do not create a separate commanders table.
- Issue commander access keys; store encrypted values and keyed lookup digests, allow the owner to view the current key, and support rotation and revocation.
- Add Frontier identity linking behind an integration boundary; keep the OAuth flow disabled until the application key is available.

**Exit check:** account/commander authorization, key issue/rotation/revocation, and Frontier identity-linking constraints have focused tests.

### 3. Crash membership and access

- Implement crashes, ownership, moderator/member roles, and the join methods.
- Add link/code lifecycle, public discovery, approval requests, and membership changes. Do not implement crash invitations.
- Enforce owner transfer, removal, and deletion rules in transactions.

**Exit check:** authorization and lifecycle tests cover each join method, one-use approval links, role permissions, and ownership transfer.

### 4. Bookmark ingestion and sharing

- Implement the system/body/location hierarchy, source bookmarks, per-crash copies with stored merge timestamps and string attribution, and sharing configuration.
- Accept RhinoSpotter uploads idempotently by account/commander identity and local plugin ID; preserve uploaded values while exposing typed search/matching fields.
- Apply current RhinoSpotter matching behavior (120 m for 8.5.0, with the documented radius/coordinate fallback) and prevent stale source state from overwriting newer crash state.
- Add account-wide and per-crash attribution behavior.

**Exit check:** compatibility fixtures, duplicate/retry uploads, share-rule changes, cross-crash isolation, and matching/update edge cases pass.

### 5. RhinoSpotter download synchronization

- Implement per-commander change cursors, paginated responses, globally unique stable server IDs, and deleted tombstones.
- Use each unified `deposits.id` as the globally unique, stable plugin server ID; return each accessible source or crash deposit row separately.
- Let RhinoSpotter merge matching deposits locally. After tombstoning a row that lost access, re-upsert matching rows that remain accessible.
- Revoke plugin availability after membership changes while retaining crash-owned data.
- Retain compact tombstones indefinitely and compact superseded change events.

**Exit check:** protocol tests cover initial cursor `0`, empty probes, pagination, reloads, multiple installations/cursors, row-ID stability, duplicate matching deposits, tombstones followed by active re-upserts, and overlapping personal/crash access.

### 6. Browsing and location commodities

- Implement authorized search and AND-combined filters, list browsing, and selected-location maps.
- Add explicit Spansh location-count lookup and manual entry.
- Run explicit Spansh lookups as database-queued background jobs and expose their status in the UI.
- Add private and crash-shared location commodity records, including manual multi-select recording, union behavior, moderator controls, and contributor anonymization.

**Exit check:** access-control, filtering, map-data, external-lookup failure, union, and moderator-permission tests pass.

### 7. Account deletion and operational hardening

- Implement account deletion only when the account owns no crashes, preserving and anonymizing crash-owned records while removing private data.
- Complete password/key protections, rate limits, and audit-safe logging. Document engine-specific operator-managed backup/restore and container-update procedures, and test restores for supported database engines.

**Exit check:** deletion is atomic from the user's perspective, no private records remain, shared records survive anonymously, and a backup can be restored.
