# 1 Location commodity requirements

## 1.1 Location counts and scouting

- **LC-001** When an upload needs missing system or body identity, the system shall use persisted system and body identity data when complete. Otherwise, it shall make one Spansh system lookup for the coordinates and every landable body's identity and radius. When a body response contains complete scouting fields, the system shall store its planet type, location count, gravity, surface temperature, and volcanism from the same response. See the [external integration documentation](../../src/Model/Integration/README.md) for the response fields.
- **LC-002** After a successful Spansh system lookup, the system shall keep the fetched metadata without refreshing it automatically.
- **LC-003** If Spansh does not provide the complete body metadata, the system shall show the lookup as incomplete and shall leave both stored values unchanged.
- **LC-004** If Spansh does not provide a valid count or the lookup fails, the system shall not record zero as a successful result. An explicit integer zero in a complete response shall be valid.
- **LC-006** The system shall compare numbered mining locations with the body's known location count and uploaded bookmarks to help players identify locations worth scouting or mapping. See the [logical data model](../../src/Model/README.md) for how the system stores location and commodity records.

## 1.2 Private commodity records

- **LC-005** Because location commodity presence is available in-game but not through the journal or APIs, the system shall let players record the full set through the website or RhinoSpotter's seen-material synchronization. Website records shall use multiple selections from the catalogue for that planet type. The system shall not record quantities.
- **LC-007** The system shall keep location commodity records separate from plugin-uploaded deposits.
- **LC-008** The system shall let players keep location commodity records private or share them with a crash.

## 1.3 Crash-shared commodity records

- **LC-009** Within a crash, the system shall combine location commodity records from multiple players for the same mining location into one list containing the union of reported commodities.
- **LC-010** Only crash moderators shall be able to edit or remove shared location commodity records.
- **LC-011** When a player shares location commodity records with a crash, the system shall create crash-owned location commodity records. Later edits or removal of the player's private records shall not change the crash records. Only crash moderators shall be able to edit or remove them.
