# REST API design

## Status

Proposed contract for the website API. It maps the confirmed requirements and data model to REST resources. Resolve the open decisions at the end of this document before implementation.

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
- Return errors as `application/problem+json` with `type`, `title`, `status`, and `detail`. Include field errors when validation fails.
- Return `401` when authentication is missing or invalid, `403` when an authenticated player lacks permission for a known resource, `404` when a resource does not exist or is not visible to that player, `409` for a state conflict, and `422` for valid JSON with invalid domain values.
- Use an `HttpOnly`, `Secure`, `SameSite` session cookie for browser authentication. Protect state-changing requests against CSRF. Do not use the plugin access key as browser authentication.

Successful single-resource responses use `{"data": ...}`. Collection responses use `{"data": [...], "meta": {"next_cursor": ...}}`. Include a `Location` header when a `POST` creates a resource.

The main representations are:

- **Account:** `id`, local `email` when present, `commander_display_name`, and `attribution_enabled`. Never return password credentials, Frontier subjects, or stored plugin-key material.
- **Crash:** `id`, `name`, `description`, `is_public`, and the current player's role when authenticated.
- **Membership:** `account_id`, `role`, and `created_at`.
- **Bookmark:** stable `id`, `deposit_type`, optional `crash_id`, system and body identity, `location_key`, typed bookmark fields, and display attribution. Keep source and crash deposits separate.
- **Join request:** `id`, `crash_id`, `join_method`, `status`, request time, and decision fields when applicable. Never return token digests.
- **Location commodity report:** `body_id`, positive `location_key`, and the complete selected commodity set. Shared crash responses contain the crash-owned union, not the player's private set.

## 3 Authentication and account resources

| Method and path | Purpose |
|---|---|
| `GET /api/v1/session` | Return the current authenticated account and session state. |
| `POST /api/v1/sessions` | Sign in with email and password. Set the session cookie. |
| `DELETE /api/v1/session` | Sign out and invalidate the current session. |
| `POST /api/v1/accounts` | Register with email and password. |
| `GET /api/v1/account` | Return the current player's account profile and preferences. |
| `PATCH /api/v1/account` | Update allowed profile fields, including the account-wide attribution preference. |
| `GET /api/v1/account/plugin-access-key` | Return the current plugin access key. Return `404` when no key exists. |
| `POST /api/v1/account/plugin-access-key` | Issue a key when none exists, or rotate the current key. Return the plaintext key only in this response. |
| `DELETE /api/v1/account/plugin-access-key` | Revoke the current key. |
| `POST /api/v1/account-deletions` | Validate ownership choices and delete the authenticated account and its data. |

`GET /api/v1/session` returns `{"data": {"authenticated": false}}` when no session exists. `POST /api/v1/sessions` and `POST /api/v1/accounts` accept `email` and `password`. Registration returns `201 Created`; invalid credentials return `401`.

Return `409 Conflict` if registration uses an existing email. Return plugin key responses with `Cache-Control: no-store`. `POST /api/v1/account-deletions` accepts `{"crashes": [{"crash_id": 1, "action": "transfer", "account_id": 2}]}` with one choice for each owned crash. Transfer to a current moderator, or to a selected member if the crash has no moderator. Allow `action: "delete"` only when the deleting account is the crash's only member. Validate all choices before applying any change. Apply transfers and deletion in one transaction. On success, return `204` and invalidate the session. On validation failure, return `422` and leave the account unchanged.

Password reset remains administrator-assisted in the initial version and has no public self-service endpoint. Frontier sign-in uses redirect routes outside the JSON API.

## 4 Crash resources and membership

| Method and path | Purpose |
|---|---|
| `GET /api/v1/crashes` | List crashes where the current player is a member. |
| `POST /api/v1/crashes` | Create a crash and its owner's membership together. |
| `GET /api/v1/crashes/{crashId}` | Read a crash visible to the player. |
| `PATCH /api/v1/crashes/{crashId}` | Update the name or description. |
| `DELETE /api/v1/crashes/{crashId}` | Delete a crash when the owner-only deletion rule is met. |
| `GET /api/v1/public/crashes` | List public crash summaries. Do not include bookmarks or shared commodity records. |
| `GET /api/v1/public/crashes/{crashId}` | Read one public crash summary. |
| `GET /api/v1/crashes/{crashId}/members` | List crash members and their roles. |
| `POST /api/v1/crashes/{crashId}/members` | Add a member. |
| `PATCH /api/v1/crashes/{crashId}/members/{accountId}` | Change a member's role. |
| `DELETE /api/v1/crashes/{crashId}/members/{accountId}` | Remove a member. |
| `DELETE /api/v1/crashes/{crashId}/members/current` | Let the current player leave. The owner must transfer ownership or delete the crash first. |
| `PUT /api/v1/crashes/{crashId}/owner` | Transfer ownership to a current moderator. The former owner remains a moderator. |

Create a crash with `{"name": "...", "description": null}`. Add a member with `{"account_id": 123}`. Change a role with `{"role": "member"}` or `{"role": "moderator"}`. Transfer ownership with `{"account_id": 123}`.

Owners and moderators can add or remove members. Only the owner can transfer ownership. Member removal ends access to the removed member's crash data, but does not delete crash-owned records.

## 5 Join settings, tokens, and requests

| Method and path | Purpose |
|---|---|
| `GET /api/v1/crashes/{crashId}/join-settings` | Read enabled join methods and their approval settings. |
| `PUT /api/v1/crashes/{crashId}/join-settings` | Replace join settings, including public discovery visibility. |
| `GET /api/v1/crashes/{crashId}/join-tokens` | List token metadata. Never return token digests. |
| `POST /api/v1/crashes/{crashId}/join-tokens` | Create a link or code with its use and expiry policy. Return its secret once. |
| `DELETE /api/v1/crashes/{crashId}/join-tokens/{tokenId}` | Revoke a token. |
| `POST /api/v1/crashes/{crashId}/join-requests` | Submit a request using an enabled public method or a valid token. |
| `GET /api/v1/account/join-requests` | List the current player's requests and their status. |
| `GET /api/v1/crashes/{crashId}/join-requests` | List requests for moderators to review. |
| `GET /api/v1/crashes/{crashId}/join-requests/{requestId}` | Read one request visible to the player or crash moderators. |
| `PATCH /api/v1/crashes/{crashId}/join-requests/{requestId}` | Approve or reject a pending request. |

Join-request creation consumes a one-use token in the same transaction. The response represents the request and its status. When approval is not required, create membership immediately and return the request with an approved status. Do not create duplicate memberships.

Join settings accept `link_enabled`, `link_requires_approval`, `public_join_enabled`, and `public_join_requires_approval`. Token creation accepts `token_type`, `use_policy`, and `expires_at` when required.

Join requests accept `{"method": "public"}` or `{"method": "token", "token": "..."}`. A player must have an authenticated session for either method. A new request returns `201 Created`; a duplicate membership returns `409 Conflict`.

## 6 Bookmark browsing and sharing

| Method and path | Purpose |
|---|---|
| `GET /api/v1/bookmarks` | List accessible source and crash bookmarks as separate records. |
| `GET /api/v1/bookmarks/{depositId}` | Read one accessible bookmark. |
| `DELETE /api/v1/bookmarks/{depositId}` | Remove the current player's source bookmark. Do not allow this method on crash bookmarks. |
| `GET /api/v1/crashes/{crashId}/sharing` | Read the current player's sharing settings for that crash. |
| `PUT /api/v1/crashes/{crashId}/sharing` | Replace the current player's `share_everything` and attribution override settings. |
| `GET /api/v1/crashes/{crashId}/sharing/include-rules` | List the current player's include rules for that crash. |
| `POST /api/v1/crashes/{crashId}/sharing/include-rules` | Add a system, body, location, or source-bookmark include rule. |
| `DELETE /api/v1/crashes/{crashId}/sharing/include-rules/{ruleId}` | Remove an include rule. |

`GET /api/v1/bookmarks` supports `scope=all|personal|crash`, `crash_id`, `system_address`, `system_name`, `body_id`, `location_key`, `commodity`, and `rigs`. Only expose bookmarks the player can access. Combine selected filters with AND. Browsing and maps use the same accessible data; the API does not provide a galaxy-wide map.

An include-rule request has `target_type` and the matching target field: system identity, `body_id`, `body_id` plus `location_key`, or `source_deposit_id`. Sharing settings accept `share_everything` and `attribution_override`.

When an include rule is added or removed, apply the resulting sharing decision to existing source bookmarks as well as future uploads. If sharing stops, retain any crash deposit already created.

Uploaded bookmark fields are read-only through this API. Players can remove only their own source bookmarks. Crash moderators cannot edit bookmark data.

## 7 Systems, bodies, and locations

| Method and path | Purpose |
|---|---|
| `GET /api/v1/systems` | Search systems represented by bookmarks the player can access. |
| `GET /api/v1/bodies` | List bodies, optionally filtered by system identity. |
| `GET /api/v1/bodies/{bodyId}` | Read a body and its known location metadata. |
| `PATCH /api/v1/bodies/{bodyId}` | Set a missing planet type or manually entered location count. |
| `GET /api/v1/bodies/{bodyId}/locations` | List numbered locations and their known bookmark and commodity data. |
| `POST /api/v1/bodies/{bodyId}/location-count-lookups` | Queue one explicit Spansh lookup for location count and planet type. |
| `GET /api/v1/jobs/{jobId}` | Read the status and result of a lookup requested by the current player. |

Manual body updates may change only the fields the player entered. Clients cannot set the Spansh source or lookup timestamp. A successful explicit lookup can replace a manual count once, according to the location-data design. Return `202 Accepted` and a job resource from the lookup endpoint.

`GET /api/v1/systems` accepts a text `query`. `GET /api/v1/bodies` accepts `system_address` or `system_name`. Both return only entries associated with bookmarks or location records the current player can access. System results are grouped from body records; they do not grant access to deposits. A location list includes known numbered locations, available bookmark counts, and commodity-record presence. It may include `location_key=0` for unassigned bookmarks, but no commodity report is available for that key.

## 8 Location commodity resources

| Method and path | Purpose |
|---|---|
| `GET /api/v1/commodity-catalogue?planet_type={type}` | List allowed commodities for a planet type. |
| `GET /api/v1/bodies/{bodyId}/locations/{locationKey}/commodity-report` | Read the current player's private commodity set. |
| `PUT /api/v1/bodies/{bodyId}/locations/{locationKey}/commodity-report` | Replace the current player's complete private commodity set. |
| `DELETE /api/v1/bodies/{bodyId}/locations/{locationKey}/commodity-report` | Remove the current player's private commodity set. |
| `GET /api/v1/crashes/{crashId}/bodies/{bodyId}/locations/{locationKey}/commodities` | Read the crash-owned union, for current members only. |
| `POST /api/v1/crashes/{crashId}/bodies/{bodyId}/locations/{locationKey}/commodities` | Add selected commodities to the crash-owned union and record the contributor. |
| `DELETE /api/v1/crashes/{crashId}/bodies/{bodyId}/locations/{locationKey}/commodities/{commodityKey}` | Remove a commodity from the crash union. Moderators only. |

Commodity writes must match the body's planet type catalogue. Private commodity reports are limited to numbered locations. A player's submitted crash records become crash-owned copies; later changes to the private set do not change the crash union. Members can contribute; only moderators can remove shared entries.

Private report `PUT` requests replace the full set, for example `{"commodities": ["Painite", "Platinum"]}`. Crash contribution `POST` requests accept the same shape. Reject unknown commodities and invalid location keys with `422`.

## 9 Authorization and status behavior

- Require an authenticated session for account, bookmark, body, location, and private crash operations.
- Allow anonymous access only to public crash summaries and the authentication routes.
- Require current crash membership to read that crash's bookmarks or shared commodity records. Require the owner or moderator role for the corresponding management operations.
- Return `404` for private resources that the caller cannot discover. Return `403` when the caller can see the resource but lacks permission to change it.
- Return `409` for conflicts such as duplicate membership, invalid ownership transfer, or a crash that cannot be deleted.
- Treat validation and authorization as server-side requirements. Never rely on client-side filtering.

## 10 Decisions to confirm before implementation

- Confirm that crash owners can promote members to moderators and change a moderator back to a member. The member-role endpoint assumes this permission; the current requirements do not state it directly.
- Define how owners and moderators find the accounts they can add to a crash. The current requirements do not define a player directory or account-search behavior.
- Confirm whether public crash searches need sorting or additional filters beyond a text query.
- Define how the system resolves conflicting manual body values entered by different players.
- Define exact request and response schemas, maximum page size, rate limits, and authentication throttling during implementation planning.
