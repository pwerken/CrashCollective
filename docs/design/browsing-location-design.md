# Bookmark browsing and location commodities

## Bookmark browsing

- Search the account's own bookmarks and crash bookmarks from current memberships only. Public discovery never grants non-members access to crash bookmarks.
- Keep server-side authorization in the query path; filtering the UI is not an access-control boundary.
- Support filtering by uploaded deposit attributes, including system, body, commodity, rig size, and other exposed fields. Multiple selected filters combine with AND.
- Browse through cursor-paged system, body, and location summaries. Load each level only when the player opens it. Keep one open system, body, and location; opening a sibling closes the previous open item.
- Load filter-control values from distinct authorized aggregates. Do not derive controls by downloading bookmark pages.
- Browse by system, body, and the `location` stored on deposits. Present list and map views for a numbered deposit location; `location = 0` is an unassigned list-only bucket. Deposit browsing does not use or create rows in the `locations` table.
- Use typed fields for filtering and preserve the original uploaded payload for display of other supported fields.
- Keep personal bookmarks and each crash's independent bookmark collection distinguishable in the website, even if RhinoSpotter merges matching downloads locally.

## Location map

Render a non-interactive static image for a numbered deposit location at a local, zoomed-in scale comparable to RhinoSpotter's map images. Plot deposits with the same body and `location` using their latitude/longitude. Derive the map center and bounds from those coordinates, with padding; do not add separate center/edge fields. Use RhinoSpotter's local flat-earth projection: scale longitude offsets by the cosine of the center latitude and latitude offsets vertically, using planet radius to convert to metres. When planet radius is unavailable, still plot angular coordinates but omit metric scale/distance annotations; records with missing or invalid coordinates remain available in the list view only. The unassigned `location = 0` bucket is list-only because it can contain distant deposits.

RhinoSpotter 9.0.0 can upload recorded map center, border, and drive-point data when a server advertises the optional `maps` feature. CrashCollective defers support to implementation milestone 9. Before that milestone, the website derives map bounds from uploaded bookmarks.

## Body location counts

- Queue one Spansh system job when an upload enters the pending list because system or body identity is missing. Show that job's pending/completed/failed status. Do not refresh a successfully fetched count automatically.
- Use `GET /api/dump/<SystemAddress>` and store every complete landable body from the same response. Resolve an addressless upload by the explicit system-name lookup first. Read planet type from `subType` and the count from `signals.signals["$PlanetaryMiningLocation_Name;"]`.
- A present integer count, including zero, and a valid planet type are required for a successful count lookup. If the count is present without a valid planet type, treat the response as incomplete and do not save either value from it. If the body/count is missing, the endpoint returns 404, the response is malformed, or the request fails, report that the lookup did not provide a count; do not silently store zero.
- Treat planet type, location count, gravity, surface temperature, radius, and optional volcanism as one metadata result.
- Read `system.coords` and body fields `subType`, `signals.signals["$PlanetaryMiningLocation_Name;"]`, `gravity`, `surfaceTemperature`, `volcanismType`, and `radius` from the same dump. Store coordinates in light years. Convert Spansh radius from kilometres to metres. Store gravity in g and temperature in kelvin.
- Persist coordinates on the canonical system record. Persist physical fields and `spansh_checked_at` on the body. Preserve the uploaded `planet_radius` only in the source payload; body radius is the canonical normalized property.
- Preserve an existing complete result when a later lookup is malformed, incomplete, or failed.

## Location commodities

- Use the `locations` table as the parent for location commodity records entered through the website or synchronized from RhinoSpotter; uploaded deposits carry their own `location` and do not reference this table.
- Let players enter the full commodity set through a website multi-select or synchronize it from RhinoSpotter 9.0.0 seen materials. These rows can exist before any deposits have been mapped there; record presence only, not quantities.
- Treat a RhinoSpotter seen-material upload as a replacement of that player's private complete set for the location. Treat an empty material set as removal of the private set.
- Use the body's location count and its numbered deposit `location` values alongside reported locations to help users see where additional scouting or deposit mapping may be useful.
- Keep a player's records private by default, with explicit sharing to selected crashes.
- Represent crash-shared commodities as the union of commodities reported for the same crash location. Preserve report/contributor links so account deletion can anonymize contributors.
- Treat shared entries as crash-owned copies. Later changes or removal of a player's private report do not alter the crash union.
- Synchronize only authorized location commodity data to RhinoSpotter. Define the single plugin view of private data and multiple crash unions before implementing the protocol.
- Maintain a built-in, versioned catalogue of allowed commodities by planet type and validate records against it.
- Restrict editing or removal of crash-shared commodity records to crash moderators.
