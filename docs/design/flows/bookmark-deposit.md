# Bookmark and deposit flow

## Upload a bookmark

1. Send the authenticated upload request to the RhinoSpotter upload service.
2. Validate and order the upload, then store it as a source or pending source deposit.
3. Promote a resolved pending row through the same source persistence and feed path.
4. Hand eligible source state to the crash synchronization service.

## Share a bookmark

1. The crash synchronization service finds every crash the source owner belongs to.
2. It uses the RhinoSpotter matcher to create or update an independent crash deposit.
3. The access service publishes the accepted crash row to current members.

## Browse and download bookmarks

1. The bookmark browser composes one authorized ORM query for source and crash scope.
2. Controllers return cursor pages for systems, bodies, locations, facets, or deposits.
3. RhinoSpotter probes the account feed after its upload or download cursor.

## Change access

1. Membership and sharing services finish their state change in a transaction.
2. The access service reconciles the account's feed after that transaction.

Protocol details, matching rules, and feed semantics are owned by the [RhinoSpotter /submit design](../rhinospotter-submit-endpoint-design.md). Observable bookmark behavior remains in the [bookmark requirements](../../requirements/bookmarks.md) and [plugin synchronization requirements](../../requirements/plugin-access-and-synchronization.md).
