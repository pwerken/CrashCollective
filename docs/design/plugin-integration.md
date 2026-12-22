# RhinoSpotter integration notes

These notes summarize the current RhinoSpotter implementation and its implications for CrashCollective. They are technical compatibility findings, not a proposed CrashCollective architecture. Verify them against the plugin version in use before designing the API.

Version basis: RhinoSpotter `9.0.0` (`VERSION` in `rs_core/update.py`).

The inspected plugin documents the contract in `docs/UPLOAD.md` and `docs/API.md`; relevant implementation is in `rs_core/upload.py`, `rs_core/team.py`, `rs_core/database.py`, and `rs_api.py`.

## Bookmark identity and IDs

- Uploads contain an integer `id` assigned by the commander's local RhinoSpotter database. It is stable while the bookmark exists, but is not globally unique across commanders.
- Identify an uploaded source bookmark by `(authenticated commander, plugin bookmark ID)`. The authenticated `access_key` identifies the commander; the display `commander` field may be anonymous.
- A repeated upload of the same source identity updates that source bookmark.
- A shared crash copy has a new identity within its crash and retains its source identity and owner separately. IDs sent as downloaded deposits must be integers and unique across the CrashCollective server: RhinoSpotter's local hide list identifies downloaded bookmarks by server ID alone.
- For RhinoSpotter 9.0.0, matching uses body and commodity (the API wire field is `material`) and considers deposits within 120 m the same bookmark.
- The download field `spotted_by` is display attribution and may be anonymous. The plugin stores downloaded bookmarks as team bookmarks, assigns its own local row ID, and does not retain a crash/group ID. Crash membership and authoritative provenance must therefore remain server-side.

## Upload and download contract

- Uploads are `POST` requests to the configured endpoint (the documented team server uses `/submit`) with `{"access_key": ..., "deposits": [...]}`. The plugin sends new or changed bookmarks in batches of up to 50. Each deposit includes its local integer `id` and `commander`.
- A successful response may advertise team downloads with an integer `rev`. The plugin then polls with `{"access_key": ..., "deposits": [], "after": rev, "features": ["deleted"]}`. Responses carry `rev`, `deposits`, and optionally `more`; downloaded deposits include a server-assigned integer `id` and `spotted_by`.
- RhinoSpotter saves the downloaded `id` as `server_id` and uses it to hide a team bookmark deleted locally. It merges incoming deposits by matching body and commodity (the API wire field is `material`) within 120 m, not by the incoming ID.
- If planet-radius data is unavailable, the plugin uses a radius from another bookmark on that body if available; otherwise it matches the same latitude and longitude rounded to four decimal places.
- The plugin uploads new and changed records, not deletion tombstones. Deleting a bookmark only in RhinoSpotter therefore does not notify CrashCollective.

## Bookmark fields

`rs_api.bookmarks()` exposes the following fields:

| Category | Fields |
|---|---|
| System and body | `system`, `system_address`, `body`, `body_id` |
| Location | `location`, `latitude`, `longitude`, `heading`, `planet_radius` |
| Deposit | `material`, `rigs`, `amount`, `density`, `terrain` |
| State and times | `depleted`, `depleted_at`, `mined_again_at`, `marked_at`, `updated_at` |
| Source identity | `commander`, `id` |
| Team-download metadata | `team`, `server_id`, `depleted_by`, `deleted_on_server` |

This is the plugin's exposed bookmark shape. It includes fields used only for downloaded team bookmarks as well as fields in uploaded bookmarks.
RhinoSpotter stores this value locally as `commodity`; its API and upload format expose it as `material`. CrashCollective stores the uploaded field as `material` and preserves the original wire payload.

## 9.0.0 seen materials and maps

RhinoSpotter 9.0.0 adds two optional team protocol extensions:

- Seen materials: RhinoSpotter can upload and download location material records when the server advertises the `seen_owner` feature. These records are the plugin representation of CrashCollective's location commodity records.
- Coverage maps: RhinoSpotter can upload and download drive points and location center and border values when the server advertises the `maps` feature.

Seen-material synchronization belongs to the existing location commodities milestone. Until that milestone implements it, CrashCollective shall not advertise `seen_owner`. Once implemented, the endpoint shall map RhinoSpotter `seen` records to player-owned private commodity records and authorized crash commodity data.

Coverage-map synchronization is outside the current product scope. CrashCollective shall not advertise `maps`. Coverage points and center or border values are separate from `rs_api.bookmarks()`. They do not become bookmark fields or change bookmark matching. Support for coverage maps requires a separate requirements and design decision.

RhinoSpotter's seen-material protocol does not include crash IDs. The location-commodities implementation must define how CrashCollective combines the player's private records and authorized crash unions into the plugin's single location-material view without weakening access control.

## Website coverage maps

The local map projects coordinates to a flat surface around its center: longitude offsets are scaled by the cosine of the center latitude, latitude offsets are vertical, and planet radius converts degrees to metres. CrashCollective's static map uses the same projection, with its center derived from the uploaded bookmark coordinates.
