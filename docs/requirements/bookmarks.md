# 1 Bookmark requirements

## 1.1 Uploaded bookmarks and editing

- **OR-001** The system shall create bookmarks from plugin uploads only. Players shall not be able to create bookmarks manually.
- **OR-002** The system shall store each uploaded bookmark unchanged in the player's own collection.
- **WB-001** The website shall not let players edit uploaded bookmark data. The plugin shall supply bookmark changes.
- **WB-002** Because RhinoSpotter does not notify CrashCollective when a player deletes a bookmark in the plugin, the website shall let the player remove their own bookmarks from CrashCollective.

## 1.2 Automatic crash sharing

- **SR-001** While a player belongs to a crash, the system shall share all of that player's existing and future source bookmarks with that crash.
- **SR-002** The system shall use the attribution value uploaded by RhinoSpotter for each shared bookmark.
- **SR-003** When a player joins a crash, the system shall process all existing source bookmarks for that player.
- **SR-004** When a player leaves or is removed from a crash, the system shall stop linking future and existing source bookmarks to new crash contributions for that crash.
- **SR-005** The system shall show each crash member the number of their source bookmarks currently shared with that crash and the latest uploaded update time among those bookmarks.

## 1.3 Crash collections

- **CC-001** The system shall maintain a separate bookmark collection for each crash. When a player shares a bookmark, the system shall add or merge it into that crash's collection.
- **CC-002** The system shall allow the same bookmark to be shared with multiple crashes. It shall create a separate crash deposit in each crash.
- **CC-003** On the first eligible share, the system shall create a separate crash deposit. It shall store the uploaded commander attribution without changing it.
- **CC-004** When a later matching share is received, the system shall update the crash deposit with the latest source data, including its depletion state. An older upload shall not overwrite newer data. The protocol ordering is defined in the [RhinoSpotter submit design](../design/rhinospotter-submit-endpoint-design.md).
- **CC-005** The system shall use the supported RhinoSpotter version's matching behavior to decide whether uploads refer to the same deposit. The [RhinoSpotter submit design](../design/rhinospotter-submit-endpoint-design.md) owns the version-specific rule.
- **CC-006** If no existing crash deposit matches an upload under those rules, the system shall add a new crash deposit. The project shall review the matching rules when it changes the supported RhinoSpotter version.

## 1.4 Sharing updates and removal

- **UR-001** For every current crash membership, the system shall add or update the matching crash deposit when a source bookmark is uploaded.
- **UR-002** When a player leaves or is removed from a crash, the system shall not propagate later source updates to that crash.
- **UR-003** When a player removes a bookmark from their own list, the system shall keep any crash deposit already shared with a crash.

## 1.5 Bookmark browsing

- **BR-001** The system shall let players search their own bookmarks and bookmarks available through their crashes.
- **BR-002** The search shall support filters for bookmark attributes, including system, body, commodity, rig size, and other fields supplied with the bookmark. When the player selects multiple attributes, every selected attribute shall match.
- **BR-003** Browsing shall provide a list and a map of all bookmarks in a selected numbered mining location. The system shall not provide a galaxy-wide map.
- **BR-004** The system shall show bookmarks at unassigned mining locations in a list only because they may be geographically distant.
- **BR-005** Browsing shall let players group bookmarks by body and mining location.
