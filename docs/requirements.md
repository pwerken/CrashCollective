# Functional requirements

This document records confirmed product behavior and unresolved requirements. Open questions are not decisions. See [project-overview.md](project-overview.md) for the project goal and phases, and [plugin-integration.md](plugin-integration.md) for verified RhinoSpotter protocol details.

## Confirmed requirements

### Crashes (groups)

- Players can create a group, referred to as a “crash.” A crash's bookmarks come from plugin uploads shared into it; no one can manually enter a bookmark.
- Each crash has a name and may have an optional description.
- The crash owner or designated moderators can manage membership.
- The crash owner can transfer ownership to a moderator.
- The crash owner can delete a crash only when no other members or moderators remain.
- The crash owner and designated moderators can enable one or more ways to join: invitation, join link/code, and public discovery. These choices can be changed later.
- Join links/codes can be revoked and configured as one-use, time-limited, or permanent. Each enabled join method can be configured to add players immediately or require moderator approval.
- A one-use join link that requires approval is consumed when a player submits a join request, even if the request is later rejected.
- A publicly discoverable crash is listed publicly by default, but its bookmarks are not visible to non-members by default. The crash owner and designated moderators can change whether non-members can see those bookmarks.
- Crash moderators cannot edit any bookmark fields.

### Accounts and plugin access

- During initial development, users sign in with email and password. Frontier Developments OAuth will be added once the required application key has been obtained; each Frontier login represents one commander.
- Existing players can link their Frontier identity to their account by authenticating both identities; linking preserves their existing account data.
- Players can delete their account and private data, including private bookmarks and location resource records. Records already shared into crashes remain there, but their attribution changes to anonymous.
- When a player deletes their account, they can select a moderator to receive ownership of each crash they own.
- If an owned crash has no moderator, the deleting player can select another member to be promoted to moderator and receive ownership.
- If the deleting player is the only member of an owned crash, the crash and its crash-only records are deleted with the account.
- CrashCollective must support the existing EDRhinoSpotter upload request format without requiring a plugin change.
- EDRhinoSpotter downloads bookmarks from its configured server. CrashCollective should make available all bookmarks the player currently has access to: their own and bookmarks from every crash they belong to.
- Players should be able to view, rotate, and revoke their EDRhinoSpotter access key in CrashCollective.
- When a player leaves or is removed from a crash, crash bookmarks disappear immediately from the player's next plugin download.

### Bookmarks

#### Hierarchy

- A system can contain multiple bodies, a body multiple locations, and a location multiple bookmarks.

#### Origin and website behavior

- Bookmarks originate from plugin uploads. Users cannot manually create bookmarks.
- Each uploaded bookmark is stored unchanged in the player's own collection. Sharing rules determine whether it is also added to or merged into each crash's collection.
- Players cannot edit their uploaded bookmark data on the website; changes come from the plugin.
- Players can remove their own bookmarks from CrashCollective on the website.
- RhinoSpotter does not notify CrashCollective when a player deletes a bookmark in the plugin, so the player must remove it from the website instead.

#### Discovery

- Players can search their own bookmarks and bookmarks available through their crashes.
- Search should support filtering by bookmark attributes, including system, body, mineral type, rig size, and other uploaded fields. When multiple attributes are selected, all must match.
- Browsing should offer a list and a map view showing all bookmarks in a selected location. The map should be similar to the zoomed-in map images RhinoSpotter can render; a galaxy-wide map is not currently required.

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
- Match bookmarks using the same rules as RhinoSpotter: body and material must match, and deposits must be less than 100 m apart. Use RhinoSpotter's documented coordinate fallback when radius data is unavailable; otherwise, add a new crash bookmark.

#### Updates and removal

- For each crash, evaluate each player's effective sharing rule for existing bookmarks and for updates.
- If sharing is allowed, add the bookmark or update/merge the matching crash entry.
- If sharing is no longer allowed for a crash, do not propagate the player's updates, but keep any existing crash copy in that crash.
- If rules later allow sharing again, process the existing bookmark as an add/update using the same crash matching rules.
- A bookmark shared with a crash remains in that crash when the player removes it from their own list.

### Location resources

- A player can explicitly request a body's location count from the Spansh.co.uk search API. Keep a successfully fetched count without refreshing it. If the API cannot provide a count, allow manual entry; a manually entered count can later be replaced by one explicit API lookup.
- The website should let players record which resources are present at a location; RhinoSpotter does not provide this data. Available resource types depend on the planet type, and quantities are not recorded.
- Location resource records are separate from plugin-uploaded bookmarks.
- Players can keep location resource records private or share them with a crash.
- Within a crash, reports from multiple players for the same location combine into one list containing the union of reported resource types. Only crash moderators can edit or remove shared location-resource records.