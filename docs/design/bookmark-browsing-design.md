# Bookmark browsing

- Search the account's own bookmarks and crash bookmarks from current memberships only. Public discovery never grants non-members access to crash bookmarks.
- Keep server-side authorization in the query path; filtering the UI is not an access-control boundary.
- Support filtering by uploaded deposit attributes, including system, body, commodity, rig size, and other exposed fields. Multiple selected filters combine with AND.
- Browse through cursor-paged system, body, and location summaries. Load each level only when the player opens it. Keep one open system, body, and location; opening a sibling closes the previous open item.
- Load filter-control values from distinct authorized aggregates. Do not derive controls by downloading bookmark pages.
- Browse by system, body, and the `location` stored on deposits. Present numbered deposit locations as list views. Use `location = 0` as an unassigned bucket. Deposit locations are values on deposits, not separate domain records.
- Use typed fields for filtering and preserve the original uploaded payload for display of other supported fields.
- Keep personal bookmarks and each crash's independent bookmark collection distinguishable in the website, even if RhinoSpotter merges matching downloads locally.

