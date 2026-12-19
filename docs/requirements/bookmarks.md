# 1 Bookmark requirements

## 1.1 Uploaded bookmarks and editing

- **OR-001** The system shall create bookmarks from plugin uploads only. Players shall not be able to create bookmarks manually.
- **OR-002** The system shall store each uploaded bookmark unchanged in the player's own collection.
- **WB-001** The website shall not let players edit uploaded bookmark data. The plugin shall supply bookmark changes.
- **WB-002** Because RhinoSpotter does not notify CrashCollective when a player deletes a bookmark in the plugin, the website shall let the player remove their own bookmarks from CrashCollective.

## 1.2 Sharing rules

- **SR-001** For each crash, the system shall let players choose to share everything or add include rules at the system, body, location, or individual-bookmark level.
- **SR-002** The system shall default to sharing bookmarks without attribution. A player shall be able to set an account-wide attribution preference and override it for each crash. A preference change shall affect future shares only.
- **SR-003** The system shall keep bookmarks private unless the player adds an include rule or enables share-everything for that crash.
- **SR-004** The system shall apply include rules to bookmarks already present and to future uploads within the selected scope.

## 1.3 Crash collections

- **CC-001** The system shall maintain a separate bookmark collection for each crash. When a player shares a bookmark, the system shall add or merge it into that crash's collection.
- **CC-002** The system shall allow the same bookmark to be shared with multiple crashes. It shall create a separate crash deposit in each crash.
- **CC-003** On the first eligible share, the system shall create a separate crash deposit. It shall store the uploaded commander name as attribution only if that player enabled attribution for the crash; otherwise, it shall store `anonymous`.
- **CC-004** When a later matching share is received, the system shall update the crash deposit with the latest source data, including its depletion state. An older upload shall not overwrite newer data. See [rhino-spotter-submit-endpoint-design.md](../design/rhino-spotter-submit-endpoint-design.md) for the update-ordering rules.
- **CC-005** The system shall use the supported RhinoSpotter version's matching behavior to decide whether uploads refer to the same deposit. See [rhino-spotter-submit-endpoint-design.md](../design/rhino-spotter-submit-endpoint-design.md) for the version-specific matching rules.
- **CC-006** If no existing crash deposit matches an upload under those rules, the system shall add a new crash deposit. The project shall review the matching rules when it changes the supported RhinoSpotter version.

## 1.4 Sharing updates and removal

- **UR-001** For each crash, the system shall evaluate each player's effective sharing rule for existing bookmarks and for each update.
- **UR-002** If sharing is allowed, the system shall add the bookmark or update the matching crash deposit.
- **UR-003** If sharing is no longer allowed for a crash, the system shall not propagate that player's updates. It shall keep any existing crash deposit.
- **UR-004** If sharing rules later allow sharing again, the system shall process the existing bookmark as an add or update using the same crash matching rules.
- **UR-005** When a player removes a bookmark from their own list, the system shall keep any crash deposit already shared with a crash.

## 1.5 Bookmark browsing

- **BR-001** The system shall let players search their own bookmarks and bookmarks available through their crashes.
- **BR-002** The search shall support filters for bookmark attributes, including system, body, commodity, rig size, and other fields supplied with the bookmark. When the player selects multiple attributes, every selected attribute shall match.
- **BR-003** Browsing shall provide a list and a map of all bookmarks in a selected numbered mining location. The system shall not provide a galaxy-wide map.
- **BR-004** The system shall show bookmarks at unassigned mining locations in a list only because they may be geographically distant.
- **BR-005** Browsing shall let players group bookmarks by body and mining location.
