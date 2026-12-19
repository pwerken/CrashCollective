# Crash membership and ownership flows

## Status

Draft flow design based on the confirmed requirements.

## Manage membership and ownership

- Owners and moderators can manage membership and join settings. Moderators cannot edit bookmark data.
- Ownership can be transferred only to a current moderator. Transfer ownership and update roles atomically; the former owner remains a moderator.
- Members can leave. Owners and moderators can remove members. Leaving or removal ends access to that crash's deposits on the player's next plugin download without deleting those deposits from the crash. Send `deleted` tombstones for inaccessible row IDs, then re-upsert matching deposits that remain accessible so RhinoSpotter's local merge stays active.
