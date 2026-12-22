# Bookmark and deposit flow

## Upload a bookmark

1. Authenticate the RhinoSpotter request with the account's plugin key.
2. Validate the batch and preserve the original bookmark payload.
3. Apply update ordering by plugin bookmark ID. Keep the newer state and ignore an older retry.
4. If system address, body ID, or radius is missing, store the latest state as a pending source deposit and queue identity resolution.
5. Keep pending deposits out of bookmark browsing, sharing, crash matching, and plugin feed events.
6. Mark an unresolved pending deposit as failed. Do not retry it automatically. Let the owner inspect, retry, or remove it.
7. Promote a resolved pending deposit to a source deposit and allocate its stable server ID.
8. Store the uploaded body identity separately from the source deposit. Preserve typed matching fields and the original payload.
9. Publish one active feed event for the account's source deposit.

## Share a bookmark

1. Evaluate the player's share setting and include rules for each crash where the player is a member.
2. Keep the bookmark private when no rule allows sharing.
3. If sharing is allowed, match the source state against crash deposits by body and material, then by RhinoSpotter's coordinate rules.
4. Create an independent crash deposit when no match exists.
5. Merge newer source state into a matching crash deposit. Do not replace newer crash state with an older upload.
6. Store display attribution as a string. Apply the account default or per-crash override only to the accepted new or future share.
7. Publish the crash deposit separately to each current crash member's plugin feed.
8. Keep the crash deposit when the source bookmark is later removed or when the sharing rule stops future updates.

## Browse and download bookmarks

1. Apply account ownership to source deposits and current crash membership to crash deposits.
2. Return source and crash deposits as separate records, including separate stable IDs.
3. Reuse the same authorized bookmark query for systems, bodies, locations, facets, and bookmark pages.
4. Never expose pending deposits through bookmark browsing.
5. Return each accessible source or crash row separately to RhinoSpotter. The plugin may merge matching rows locally.

## Change access

1. When membership or sharing access is removed, identify deposit IDs that are no longer accessible to the affected account.
2. Publish deleted tombstones for those IDs.
3. Re-upsert every accessible row that remains after the tombstone phase.
4. Keep crash-owned deposits intact when a player leaves, is removed, removes a source bookmark, or stops sharing future updates.
