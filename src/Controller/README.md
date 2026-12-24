# Controllers and the RhinoSpotter submit contract

This folder contains CakePHP HTTP controllers.

Controllers own routes, request envelopes, HTTP status translation, response rendering, and calls into authorized application workflows. They do not own synchronization, membership, sharing, credential, or external-provider rules. Browser API controllers live in [Api/V1](Api/V1/README.md).

`SubmitController` is the RhinoSpotter compatibility boundary. It authenticates plugin access, delegates upload and feed work to model services, and preserves the existing plugin protocol.

Validate request input and enforce object-level authorization in every browser and plugin endpoint. Public crash discovery never grants bookmark or commodity access.

Browser session identity belongs to CakePHP Authentication middleware. Frontier OAuth and RhinoSpotter access-key authentication remain application integrations.

## RhinoSpotter `/submit` endpoint design

Design for CrashCollective's RhinoSpotter-compatible `/submit` endpoint, based on RhinoSpotter 9.0.0.
RhinoSpotter 9.0.0 keeps the existing `access_key`, `deposits`, `rev`, `after`, `features`, and `deleted` bookmark behavior.

## Upload API

- Implement the configured upload endpoint using RhinoSpotter's existing `POST` JSON shape: `access_key` and `deposits`. The documented team-server path is `/submit`.
- Resolve the plaintext `access_key` to one commander using its keyed digest. The uploaded `commander` value is display data, not an authentication identity.
- Log handled submit outcomes with a request ID, status, error code, account ID, and aggregate counts. Never log access keys, keyed digests, authorization headers, or bookmark payloads.
- Give a rejected access key a non-reversible fingerprint derived with the application key. Use it only to correlate repeated invalid requests.
- Accept the existing batch size (up to 50). Repeated uploads are idempotent by `(commander, plugin bookmark ID)` and update the source record without creating duplicates.
- Preserve uploaded field values and unknown fields. Store typed searchable fields separately from a serialized payload snapshot.
- Do not infer deletions from a missing bookmark or upload batch: RhinoSpotter sends no upload deletion tombstones. Website removal is the explicit path for deleting a player's source bookmark.
- Do not issue an upload token initially; RhinoSpotter continues using its configured access key.
- If a new source upload lacks `system_address`, `body_id`, or `planet_radius`, retain its latest state in `pending_source_deposits` and queue one task for that pending version. Reuploads of an existing source reuse its canonical identity. Do not expose the pending record as a deposit. Return upload success unless the stable system/body identity conflicts, in which case save a failed diagnostic and create no job.
- Resolve a missing system address only through an explicit system-name lookup. Store the complete system and every complete landable body from that dump. Then process all pending uploads that match the resolved system. An upload with no resolvable body becomes `failed`.
- Mark a pending upload `failed` after a completed resolver attempt cannot produce all required identity values. Store a concise, account-safe reason and do not queue another attempt automatically.
- A newer upload for the same `(account, plugin bookmark ID)` replaces the pending state and sets it back to `pending`, allowing one new resolution attempt. An explicit account retry also sets the row to `pending` and queues one job.
- Do not advertise the optional RhinoSpotter 9.0.0 `maps` feature before implementation milestone 9 completes its requirements and design.
- During the location commodities milestone, add support for `seen_owner` and advertise it only after the synchronization path is implemented. The implemented contract is `LocationCommodity\SeenMaterialContract`; it is not yet connected to persistence or response feature discovery. Map RhinoSpotter seen-material records to location-commodity records, not to deposits.

## Download protocol

RhinoSpotter 9.0.0 treats a successful response containing an integer `rev` as support for team downloads. It initializes its cursor to `0`, then sends empty-deposit requests with `after` and `features: ["deleted"]`. It follows pages while `more` is true and sends up to 50 download requests per check.

Responses should use the existing shape:

```json
{"rev": 0, "deposits": [], "more": false}
```

- Return `rev` on successful upload/probe responses to enable downloads.
- Scope the change cursor to the authenticated commander. It must be monotonic and stable across pages; a page must not advance past changes it has not returned.
- Limit each page to at most 50 deposits. Set `more` while unreturned changes remain.
- Support a cursor of `0` for initial downloads and the plugin's “reload team bookmarks” action.
- Treat an empty `deposits` array as a download probe. If `after` is omitted, use cursor `0`. Reject negative, non-integer, and future cursors.
- Return the current upload's source rows in its successful response. Return each row with its stable server ID as `id` and its display attribution as `spotted_by`.
- Record a change event in the same transaction as each new or changed source row. An exact upload retry shall not create another event. Each account has an independent revision sequence.
- On a probe, return source change events after `after` in revision order. Return at most 50 events. Keep only the latest event for each stable deposit ID. When `more` is true, set `rev` to the last returned event revision. Otherwise set `rev` to the last returned event revision, or preserve `after` when no events were returned.
- Create feed events in the same transaction as every source deposit change. Do not create missing events during a download probe.
- Include the `deposits.id` integer and `spotted_by` on downloadable deposits. IDs must be unique across the server, stable for the lifetime of a deposit row, and never reused.
- Return deletion tombstones with the same `id` and `"deleted": true` when that deposit row is no longer available to the commander, including after leaving or being removed from a crash. Tombstone each inaccessible row even if a matching row remains accessible.
- Since RhinoSpotter merges matching downloads locally and retains only one `server_id` on the merged bookmark, follow a tombstone with active upserts for any still-accessible matching rows. This lets the plugin restore the merged bookmark to active state.
- Retain the latest compact event for each server deposit. Keep a current tombstone until a later active upsert replaces it. Do not retain superseded tombstones or active upserts.
- The plugin requests tombstones with `features: ["deleted"]`; do not rely on upload requests to communicate removals.
- Send deletion tombstones only when a probe requests the `deleted` feature. For an older client that omits the feature, skip the tombstone but advance the response cursor past it so that the client cannot receive it later or remain stuck on the revision.

The download feed must include the player's own source deposits and the deposits available through current crash memberships. Return each accessible `deposits` row separately, using its primary key as the downloadable ID; do not build a per-commander aggregate entry. Source and crash rows remain distinct and retain independent access. RhinoSpotter may merge matching rows locally.

## Sharing and matching

Apply the sharing and persistence outcomes in SR-001 through SR-004, CC-001 through CC-006, and UR-001 through UR-005. The protocol-specific matching rule is body and commodity (`material`) within 120 m for version 9.0.0. Use a body or candidate radius when the source radius is missing; otherwise compare latitude and longitude rounded to four decimals.

Compare `updated_at` before `received_at` for crash copy updates. A non-null timestamp outranks null, and receipt time breaks ties.

For system/body identity, match corresponding external IDs when both records have them. Use names only when both records lack the corresponding ID; do not bridge a record with an ID to one without it, and keep conflicting IDs distinct.

## Plugin limitations to account for

- RhinoSpotter merges downloaded deposits by body, commodity (the wire field is `material`), and proximity, not by server ID. It does not retain a crash ID and may keep only the latest incoming `server_id` on a locally merged deposit. The server sends each accessible row under its own stable ID and must re-upsert matching rows that remain accessible after sending a tombstone.
- A `deleted` tombstone marks a known local bookmark as `deleted_on_server`; RhinoSpotter does not immediately hard-delete it. The requirement is to stop returning it as active and send the supported tombstone; players can remove flagged bookmarks through the plugin's settings.
- RhinoSpotter 9.0.0 can synchronize seen materials only when the server advertises `seen_owner`. This existing CrashCollective feature is planned for the location commodities milestone. Before implementation, define the mapping between private records, per-crash unions, and RhinoSpotter's single local material set for a location.
- RhinoSpotter 9.0.0 can synchronize coverage maps only when the server advertises `maps`. CrashCollective defers this feature until implementation milestone 9.
- Deletion and membership changes must be tested with deposits that match across multiple crashes and with a personal deposit matching a crash copy, because the plugin may merge them locally.
