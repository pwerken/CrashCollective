# Functional requirements

This document records confirmed product behavior and unresolved requirements. Open questions are not decisions. See [project-overview.md](project-overview.md) for the project goal and phases, and [plugin-integration.md](plugin-integration.md) for verified RhinoSpotter protocol details.

## Confirmed requirements

### Crashes (groups)

- Players can create a group, referred to as a “crash.” A crash's bookmarks come from plugin uploads shared into it; no one can manually enter a bookmark.
- Each crash has a name and may have an optional description.
- The crash owner or designated moderators can manage membership.
- The crash owner can transfer ownership to a moderator.
- The crash owner can delete a crash only when no other members or moderators remain.
- The crash owner and designated moderators can enable one or both ways to join: join link/code and public discovery. These choices can be changed later. Crash invitations are not supported.
- Join links/codes can be revoked and configured as one-use, time-limited, or permanent. Each enabled join method can be configured to add players immediately or require moderator approval.
- A one-use join link that requires approval is consumed when a player submits a join request, even if the request is later rejected.
- A publicly discoverable crash is listed publicly, but its bookmarks are accessible only to crash members. Non-members can never view its bookmarks.
- Crash moderators cannot edit any bookmark fields.

### Accounts and plugin access

- During initial development, users sign in with email and password. Frontier Developments OAuth will be added once the required application key has been obtained; each Frontier identity represents one commander and has an optional one-to-one relationship with an account. An account can link at most one Frontier identity, and a Frontier identity can be linked to at most one account.
- On the first Frontier login, require a verified Frontier email address. Use it to find an existing account and link the Frontier identity to it, preserving the account's data. If no account exists for that email address, create one for the Frontier identity. If Frontier does not provide a verified email, do not automatically link or create an account. After linking, identify returning logins by the stable Frontier subject; a changed verified email updates the account email only if it is unused.
- If a verified Frontier email matches an account already linked to a different Frontier identity, block automatic linking and direct the player to administrator-assisted recovery; never merge accounts or replace the linked identity automatically.
- Players cannot unlink a Frontier identity themselves in the initial version; account deletion or administrator-assisted recovery handles exceptional cases.
- During initial development, password resets are administrator-assisted; there is no self-service reset email.
- Players can delete their account and private data, including private deposits and location commodity records. Records already shared into crashes remain there, but their attribution changes to anonymous.
- When a player deletes their account, they can select a moderator to receive ownership of each crash they own.
- If an owned crash has no moderator, the deleting player can select another member to be promoted to moderator and receive ownership.
- If the deleting player is the only member of an owned crash, the crash and its crash-only records are deleted with the account.
- CrashCollective must support the existing EDRhinoSpotter upload request format without requiring a plugin change.
- EDRhinoSpotter downloads deposits from its configured server. CrashCollective should return each source deposit and each crash deposit the player currently has access to as a separate entry, using the deposit row's stable ID. RhinoSpotter may merge matching entries locally.
- When a deposit row becomes inaccessible, send a `deleted` tombstone for its ID. If other accessible deposits match that local deposit, send their active records after the tombstone so RhinoSpotter does not leave the merged local deposit marked deleted.
- Players can view, rotate, or revoke their EDRhinoSpotter access key in CrashCollective.
- When a player leaves or is removed from a crash, that crash's deposits are no longer returned as active in the player's next plugin download. Send RhinoSpotter's supported `deleted` tombstone for those deposit IDs; if matching deposits remain accessible, send them as active records after the tombstones. RhinoSpotter flags deleted records locally rather than hard-removing them, and the player may remove flagged bookmarks through the plugin's existing setting.

### Bookmarks

#### Hierarchy

- Each deposit belongs to a body and stores its RhinoSpotter mining-location number as `location_key`; `0` represents an unassigned location, while positive values identify numbered locations.
- Deposits are grouped for browsing by body and `location_key`. This does not create or require a row in the `locations` table.

#### Origin and website behavior

- Bookmarks originate from plugin uploads. Users cannot manually create bookmarks.
- Each uploaded bookmark is stored unchanged in the player's own collection. Sharing rules determine whether it is also added to or merged into each crash's collection.
- Players cannot edit their uploaded bookmark data on the website; changes come from the plugin.
- Players can remove their own bookmarks from CrashCollective on the website.
- RhinoSpotter does not notify CrashCollective when a player deletes a bookmark in the plugin, so the player must remove it from the website instead.

#### Discovery

- Players can search their own bookmarks and bookmarks available through their crashes.
- Search should support filtering by deposit attributes, including system, body, commodity, rig size, and other uploaded fields. When multiple attributes are selected, all must match.
- Browsing should offer a list and a map view showing all bookmarks in a selected location. The map should be similar to the zoomed-in map images RhinoSpotter can render; a galaxy-wide map is not currently required. A body’s unassigned-location bucket remains list-only because it may contain geographically distant bookmarks.

#### Sharing scope and rules

- Players configure sharing separately for each crash, choosing to share everything or add include rules at the system, body, location, or individual-bookmark level.
- Players share without attribution by default, using an account-wide preference that can be overridden per crash. Preference changes apply only to future shares.
- Bookmarks are private by default; sharing requires an include rule or share-everything enabled for that crash.
- Include rules apply to bookmarks already present and to future uploads in the selected scope.

#### Crash collection behavior

- A crash has its own collection of bookmarks. Sharing a bookmark adds/merges it into that collection.
- The same bookmark can be shared with multiple crashes.
- Each crash maintains its own bookmarks; sharing the same bookmark into multiple crashes creates a distinct copy in each crash.
- The first eligible share creates a bookmark-shaped crash entry, attributed to the first contributing player if they opted in for that crash; otherwise, it has no player attribution.
- Later matching shares, including shares from other players, update the crash entry using the source bookmark with the newest `updated_at` timestamp, including its depletion state; older uploads must not overwrite newer state.
- Match deposits using the same rules as the supported RhinoSpotter version: body and commodity (the wire field is `material`) must match, and deposits within its matching distance are the same deposit (120 m for version 8.2.6). Use RhinoSpotter's documented coordinate fallback when radius data is unavailable; otherwise, add a new crash deposit. Re-verify the threshold when changing the supported plugin version.

#### Updates and removal

- For each crash, evaluate each player's effective sharing rule for existing bookmarks and for updates.
- If sharing is allowed, add the bookmark or update/merge the matching crash entry.
- If sharing is no longer allowed for a crash, do not propagate the player's updates, but keep any existing crash copy in that crash.
- If rules later allow sharing again, process the existing bookmark as an add/update using the same crash matching rules.
- A bookmark shared with a crash remains in that crash when the player removes it from their own list.

### Location commodities

- A player can explicitly request a body's location count from Spansh using `GET /api/dump/<SystemAddress>`. Match the body by `bodyId`; read planet type from `subType` and the count from `signals.signals["$PlanetaryMiningLocation_Name;"]`. Reuse that response for both values; do not make automatic extra requests. Keep a successfully fetched count without refreshing it. If the API cannot provide a count or planet type, allow manual entry; a manually entered count can later be replaced by one explicit API lookup. Missing data, 404, malformed responses, and network errors must not be treated as a successful zero count.
- Commodity presence at a location is available in-game but not through the journal or APIs, so players must manually record the full set by selecting multiple commodities from the catalogue for that planet type. Quantities are not recorded.
- The `locations` table exists only for these manually recorded commodity-presence entries; deposit uploads do not create or reference its rows. Compare numbered locations with the body's known location count and uploaded deposits to help identify locations worth scouting or mapping.
- Location commodity records are separate from plugin-uploaded deposits.
- Players can keep location commodity records private or share them with a crash.
- Within a crash, reports from multiple players for the same location combine into one list containing the union of reported commodities. Only crash moderators can edit or remove shared location-commodity records.
- Sharing creates crash-owned commodity entries: later edits or removal of a player's private records do not change the crash union. Only crash moderators can edit or remove those shared entries.