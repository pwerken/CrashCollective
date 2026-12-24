# Browser API v1

This folder contains the same-origin JSON API controllers under `/api/v1`. The folder implements the contract below. Controllers translate request and response data. Model services, Tables, and policies own the corresponding workflow, persistence, and authorization behavior.

This contract complements the [functional requirements](../../../../docs/requirements/README.md).

## 1 Scope and protocol boundaries

- Serve the browser API from the same origin as the SPA, under `/api/v1`.
- Use REST resources for accounts, crashes, memberships, bookmarks, bodies, locations, and commodity records.
- Keep RhinoSpotter's existing `POST /submit` endpoint separate. It handles plugin uploads and download polling using the existing wire format. Do not make the plugin use browser API routes.
- Keep Frontier OAuth start and callback routes as browser redirects, not JSON REST resources.

## 2 Common API contract

- Use JSON request and response bodies with `Content-Type: application/json`.
- Use plural resource names and standard methods: `GET` reads, `POST` creates, `PUT` creates or replaces, `PATCH` changes selected fields, and `DELETE` removes or revokes.
- Use `201 Created` for a new resource, `202 Accepted` for queued work, `204 No Content` for a successful deletion, and `200 OK` for other successful responses.
- Use opaque cursor pagination for collection endpoints. Accept `limit` and `cursor`; return `data` and `meta.next_cursor`. Do not advance a cursor past items that were not returned.
- Apply all supported filters together with AND. Reject unknown filter names and malformed values.
- Use a default page size of 25 and accept `limit` from 1 through 100. Reject limits outside that range with `422 Unprocessable Content`.
- Return errors as `application/problem+json` with `type`, `title`, `status`, and `detail`. A validation problem also includes `errors`, an array of objects with `field`, `code`, and `message`.
- Keep public crash summary endpoints to 300 requests per IP per minute. Keep authenticated mutating endpoints to 60 requests per account per minute. Keep sign-in and registration to 10 requests per IP per minute.
- Return `429 Too Many Requests` for a rate limit. Include `Retry-After` with the number of seconds until the limit resets.
- Return `401` when authentication is missing or invalid, `403` when an authenticated player lacks permission for a known resource, `404` when a resource does not exist or is not visible to that player, `409` for a state conflict, and `422` for valid JSON with invalid domain values.
- Use an `HttpOnly`, `Secure`, `SameSite` session cookie for browser authentication. Protect state-changing requests against CSRF. Do not use the plugin access key as browser authentication.

Successful single-resource responses use `{"data": ...}`. Cursor-paged collection responses use `{"data": [...], "meta": {"next_cursor": ..., "total_count": ...}}`. Collections without meaningful pagination may keep `total_count` out of the metadata. Include a `Location` header when a `POST` creates a resource.

The main representations are:

- **Account:** `id`, `commander_display_name`, `plugin_downloads_enabled`, and the read-only `is_admin` flag. Never return Frontier subjects or stored plugin-key material.
- **Crash:** `id`, `name`, `description`, `is_public`, and the current player's role when authenticated.
- **Membership:** `account_id`, `role`, and `created_at`.
- **Bookmark:** stable `id`, `deposit_type`, optional `crash_id`, system and body identity, `location_key`, typed bookmark fields, and display attribution. Keep source and crash deposits separate.
- **Join request:** `id`, `crash_id`, `join_method`, `status`, request time, and decision fields when applicable. Never return token digests.
- **Location commodity report:** `body_id`, positive `location_key`, and the complete selected commodity set. Shared crash responses contain the crash-owned union, not the player's private set.

### 2.1 Authorization and status behavior

- Require an authenticated session to access application data, including public crash summaries.
- Allow logged-out visitors to use authentication and registration routes and check whether a session exists. These routes must not expose application data before authentication.
- Require current crash membership to read that crash's bookmarks or shared commodity records. Require the owner or moderator role for the corresponding management operations.
- Return `404` for private resources that the caller cannot discover. Return `403` when the caller can see the resource but lacks permission to change it.
- Return `409` for conflicts such as duplicate membership, invalid ownership transfer, or a crash that cannot be deleted.
- Treat validation and authorization as server-side requirements. Never rely on client-side filtering.

## 3 Authentication and account resources

| Method and path | Purpose |
|---|---|
| `GET /api/v1/session` | Return the current authenticated account and session state. |
| `DELETE /api/v1/session` | Sign out and invalidate the current session. |
| `GET /api/v1/overview` | Return account bookmark counts, synchronization status, plugin-key status, and recent bookmarks. |
| `GET /api/v1/account` | Return the current player's account profile and preferences. |
| `PATCH /api/v1/account` | Update the commander display name and RhinoSpotter download preference. |
| `DELETE /api/v1/account` | Delete the authenticated account and its data when the player owns no crashes. |
| `GET /api/v1/account/plugin-access-key` | Return the current plugin access key. Return `404` when no key exists. |
| `POST /api/v1/account/plugin-access-key` | Issue a key when none exists. Return `409 Conflict` when a key exists. Return the plaintext key only in this response. |
| `DELETE /api/v1/account/plugin-access-key` | Revoke the current key. |

`GET /api/v1/session` returns `{"data": {"authenticated": false}}` when no session exists. Frontier sign-in starts at `/auth/frontier` and creates the session after the provider callback.

`PATCH /api/v1/account` accepts a nonblank `commander_display_name`. It shall let the player change an existing name. After a name is set, it shall reject a null, empty, or whitespace-only value with `422 Unprocessable Content`.

`plugin_downloads_enabled` defaults to true. While false, authenticated RhinoSpotter feed probes return no new deposits and keep the submitted cursor. Uploads remain enabled.

Return `409 Conflict` if registration uses an existing email. Return plugin key responses with `Cache-Control: no-store`. `DELETE /api/v1/account` requires no request body. Before requesting account deletion, the player must transfer ownership of each owned crash through the crash role endpoint or delete the crash through the crash deletion endpoint. When a crash has members but no moderator, first promote a selected member to moderator before transferring ownership. The account-deletion request must not transfer ownership or delete crashes. Check that the player owns no crashes in the same transaction as account deletion. Serialize this check with crash creation and ownership transfers to the account. If the player still owns a crash, return `409 Conflict` and leave the account unchanged. On success, return `204` and invalidate the session.

Password reset remains administrator-assisted in the initial version and has no public self-service endpoint. Frontier sign-in uses redirect routes outside the JSON API.

## 4 Crash resources and membership

| Method and path | Purpose |
|---|---|
| `GET /api/v1/crashes` | List crashes where the current player is a member. |
| `POST /api/v1/crashes` | Create a crash and its owner's membership together. |
| `GET /api/v1/crashes/{crashId}` | Read a crash visible to the player. |
| `PATCH /api/v1/crashes/{crashId}` | Update the name or description. |
| `DELETE /api/v1/crashes/{crashId}` | Delete a crash when the owner-only deletion rule is met. |
| `GET /api/v1/public/crashes` | List discoverable crash summaries for authenticated players. Support text search, sorting, and cursor pagination. Do not include bookmarks or shared commodity records. |
| `GET /api/v1/public/crashes/{crashId}` | Read one discoverable crash summary as an authenticated player. |
| `GET /api/v1/crashes/{crashId}/members` | List crash members and their roles. |
| `PATCH /api/v1/crashes/{crashId}/members/{accountId}` | Change a member's role, including transfer of ownership by the current owner. |
| `DELETE /api/v1/crashes/{crashId}/members/{accountId}` | Remove a member. |
| `DELETE /api/v1/crashes/{crashId}/members/current` | Let the current player leave. The owner must transfer ownership or delete the crash first. |

Create a crash with `{"name": "...", "description": null}`. Change a role with `{"role": "member"}`, `{"role": "moderator"}`, or `{"role": "owner"}`.

`POST /api/v1/crashes` and `POST /api/v1/crashes/{crashId}/join-requests` require the current account to have a nonblank commander display name. Return `409 Conflict` when the name is missing and do not create or join a crash.

`GET /api/v1/public/crashes` accepts `query`, `sort`, `direction`, `limit`, and `cursor`. `query` is an optional case-insensitive name contains match of at most 100 characters. `sort` is `name` or `created_at`. `direction` is `asc` or `desc`. The default is `sort=name&direction=asc`. Reject unknown sort or direction values with `422`.

Owners and moderators can remove members. Owners and moderators can promote a member to moderator and demote a moderator to member. Only the owner can set a moderator to `owner`. The transfer changes both memberships in one transaction: the selected moderator becomes owner, and the former owner becomes moderator. Member removal ends access to the removed member's crash data, but does not delete crash-owned records. A crash owner must transfer ownership or delete the crash before requesting account deletion.

Accounts are not searchable. Owners and moderators cannot add members directly. A player becomes a member only through an enabled join link, code, or public-discovery request.

## 5 Join settings, tokens, and requests

| Method and path | Purpose |
|---|---|
| `GET /api/v1/crashes/{crashId}/join-settings` | Read enabled join methods and their approval settings. |
| `PUT /api/v1/crashes/{crashId}/join-settings` | Replace join settings, including public discovery visibility. |
| `GET /api/v1/crashes/{crashId}/join-tokens` | List token metadata. Never return token digests. |
| `POST /api/v1/crashes/{crashId}/join-tokens` | Create a join code with its use and expiry policy. Return the shareable code once. |
| `DELETE /api/v1/crashes/{crashId}/join-tokens/{tokenId}` | Revoke a token. |
| `POST /api/v1/crashes/{crashId}/join-requests` | Submit a request using an enabled public method or a valid token. |
| `POST /api/v1/join-requests` | Submit a request using a join code that uniquely identifies its crash. |
| `GET /api/v1/account/join-requests` | List the current player's requests and their status. |
| `DELETE /api/v1/account/join-requests/{requestId}` | Cancel one pending request owned by the current player. |
| `GET /api/v1/crashes/{crashId}/join-requests` | List requests for moderators to review. |
| `GET /api/v1/crashes/{crashId}/join-requests/{requestId}` | Read one request visible to the player or crash moderators. |
| `PATCH /api/v1/crashes/{crashId}/join-requests/{requestId}` | Approve or reject a pending request. |

Join-request creation consumes a one-use token in the same transaction. The response represents the request and its status. When approval is not required, create membership immediately and return the request with an approved status. Do not create duplicate memberships.

Join settings accept `link_enabled`, `link_requires_approval`, `public_join_enabled`, and `public_join_requires_approval`. Token creation accepts `token_type`, `use_policy`, and `expires_at` when required.

The crash-scoped join-request route accepts `{"method": "public"}` or `{"method": "token", "token": "..."}`. The global join-request route accepts only `{"method": "token", "token": "..."}` and resolves the crash from the code. A player must have an authenticated session for either method. A new request returns `201 Created`; a duplicate membership returns `409 Conflict`.

## 6 Bookmark browsing and sharing

| Method and path | Purpose |
|---|---|
| `GET /api/v1/bookmarks` | List accessible source and crash bookmarks as separate records. |
| `GET /api/v1/crashes/{crashId}/recent-bookmarks` | List up to five latest bookmarks in a crash the current player belongs to. |
| `GET /api/v1/bookmarks/{depositId}` | Read one accessible bookmark. |
| `DELETE /api/v1/bookmarks/{depositId}` | Remove the current player's source bookmark. Do not allow this method on crash bookmarks. |
| `GET /api/v1/bookmark-facets` | List contextual values for bookmark filter controls. |

`GET /api/v1/bookmarks` supports `scope=all|personal|crash`, `crash_id`, `system_address`, `system_name`, `body_id`, `body_record_id`, `location_key`, `commodity`, `density`, `amount`, and `rigs`. The `body_record_id` filter uses the stable body record ID returned by body summaries. The `density` values are `High`, `Medium`, and `Low`. The `amount` values are `High`, `Medium`, `Low`, and `Depleted`. A `rigs` value from 1 through 6 matches that count and higher counts. Search only the current player's source bookmarks and crash bookmarks from current memberships. Public crash discovery never grants bookmark access. Combine selected filters with AND.

Bookmark browsing paginates systems with cursor pages. `GET /api/v1/bodies` and `GET /api/v1/bodies/{bodyId}/locations` return complete summaries with bookmark counts when the player opens the parent. Bodies use natural name order. Locations use numeric order with location key `0` first. Keep each location value on its deposit. Do not create separate location-domain records for deposit browsing.

`GET /api/v1/bookmark-facets` returns distinct commodity, density, amount, and rig values that match the current scope and other selected filters. Each facet omits its own current filter so the control can offer another compatible value. Facet responses contain values, not bookmark rows.

Crash membership shares all current and future source bookmarks automatically. Crash member responses include the current number of shared source bookmarks and their latest uploaded update time. When membership ends, retain crash deposits already created and remove contribution links for that member and crash.

Uploaded bookmark fields are read-only through this API. Preserve unknown uploaded fields in the source payload and expose the typed fields supported by the bookmark representation. Players can remove only their own source bookmarks. Crash moderators cannot edit bookmark data.

Pending source uploads are separate operational resources:

| Method and path | Purpose |
|---|---|
| `GET /api/v1/account/pending-uploads` | List the current player's pending and failed uploads, with cursor pagination. |
| `DELETE /api/v1/account/pending-uploads/{pendingUploadId}` | Remove a failed pending upload owned by the current player. |

The overview response shall include `pending_deposit_count` only when the count is greater than zero. Pending rows are not returned by bookmark, system, body, location, or facet endpoints. The account response does not include queue IDs, queue references, worker fields, or system-job state.

A delete returns `409 Conflict` unless the row is `failed`. A successful delete returns `204 No Content`. A newer RhinoSpotter upload replaces the current pending or failed state for the same `(account, plugin deposit ID)`. It resets the status to `pending`, clears the previous error, and resets the resolution attempt count. A complete newer upload removes the pending row and follows the source-deposit persistence path.

Only site administrators can inspect or create queue work through the website:

| Method and path | Purpose |
|---|---|
| `GET /api/v1/admin/queue` | List sanitized Spansh job state and worker activity. |
| `GET /api/v1/admin/pending-uploads` | List all pending and failed uploads with account identity labels. |
| `POST /api/v1/admin/pending-uploads/{pendingUploadId}/retry` | Return a failed upload to pending and create or reuse its Spansh system job. |
| `DELETE /api/v1/admin/pending-uploads/{pendingUploadId}` | Remove a failed pending upload. |

Retry accepts no request body. It returns `409 Conflict` unless the pending row is `failed`. A successful retry returns `202 Accepted` with the created or reused job ID. Queue rows and their payloads are read-only. The API does not expose arbitrary task creation, payload editing, job-state editing, or worker controls.

Administration responses shall not include `payload_snapshot`, plugin keys, Frontier subjects, raw queue output, or full queue payloads. Every administration action requires the authenticated account's current `is_admin` value.

## 7 Systems, bodies, and locations

| Method and path | Purpose |
|---|---|
| `GET /api/v1/systems` | Search systems present in bookmarks the player can access. |
| `GET /api/v1/bodies` | List bodies, optionally filtered by system identity. |
| `GET /api/v1/bodies/{bodyId}` | Read a body and its known location metadata. |
| `GET /api/v1/bodies/{bodyId}/locations` | List numbered locations and their known bookmark and commodity data. |

Body metadata is read-only to clients. Spansh jobs start only when an upload has missing identity data or when an administrator retries a failed pending upload. A successful system job stores the system and every complete landable body from one dump. Regular accounts cannot read job resources.

Apply the metadata completeness and preservation rules in LC-001 through LC-004.

`GET /api/v1/systems` accepts a text `query`. `GET /api/v1/bodies` accepts `system_address` or exact `system_name`. Both return only entries associated with bookmarks or location records the current player can access. System results are grouped from body records; they do not grant access to deposits. A location list includes known numbered locations, available bookmark counts, and commodity-record presence. It may include `location_key=0` for unassigned bookmarks, but no commodity report is available for that key.

## 8 Location commodity resources

| Method and path | Purpose |
|---|---|
| `GET /api/v1/commodity-catalogue?planet_type={type}` | List allowed commodities for a planet type. |
| `GET /api/v1/bodies/{bodyId}/locations/{locationKey}/commodities` | Read the current player's private commodity set. |
| `PUT /api/v1/bodies/{bodyId}/locations/{locationKey}/commodities` | Replace the current player's complete private commodity set. |
| `DELETE /api/v1/bodies/{bodyId}/locations/{locationKey}/commodities` | Remove the current player's private commodity set. |
| `GET /api/v1/crashes/{crashId}/bodies/{bodyId}/locations/{locationKey}/commodities` | Read the crash-owned union, for current members only. |
| `POST /api/v1/crashes/{crashId}/bodies/{bodyId}/locations/{locationKey}/commodities` | Add selected commodities to the crash-owned union and record the contributor. |
| `DELETE /api/v1/crashes/{crashId}/bodies/{bodyId}/locations/{locationKey}/commodities/{commodityKey}` | Remove a commodity from the crash union. Moderators only. |

Commodity writes must match the body's planet type catalogue. Private commodity reports are limited to numbered locations. A player's submitted crash records become crash-owned copies; later changes to the private set do not change the crash union. Members can contribute; only moderators can remove shared entries.

Private report `PUT` requests replace the full set, for example `{"commodities": ["Painite", "Platinum"]}`. Crash contribution `POST` requests accept the same shape. Reject unknown commodities and invalid location keys with `422`.
