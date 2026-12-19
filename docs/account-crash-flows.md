# Account and crash access flows

## Status

Draft flow design based on the confirmed requirements. Frontier email linking and recovery rules are recorded below.

## Account and identity

### Register and use the plugin

1. A player creates an account using email and password.
2. When enabling plugin access, associate the account with its single commander identity and issue a plugin access key.
3. Account settings allow the player to view the current key, rotate it, or revoke it. Rotation invalidates the previous key.

### Link Frontier

1. The player authenticates with Frontier.
2. If the Frontier subject is already linked, sign in to its linked account regardless of a changed email.
3. For an unlinked subject, require a verified Frontier email; if unavailable, do not automatically link or create an account.
4. Link to the existing account with that email, preserving its data, or create an account if none exists. If the account is already linked to a different Frontier identity, block the link and direct the player to administrator-assisted recovery; do not merge or replace identities automatically.
5. After linking, use the stable Frontier subject for returning logins. Update the account email only when Frontier supplies a verified, unused address.

Frontier OAuth is deferred until the required application key is available.
Players cannot unlink the identity themselves in the initial version; account deletion or administrator-assisted recovery handles exceptional cases.

### Password recovery

During initial development, players request password resets through an administrator-assisted process. The application does not send self-service password-reset emails.

### Delete account

1. Before deletion, collect an ownership-transfer choice for every owned crash: select an existing moderator, promote a selected member when there is no moderator, or delete the crash when the account is its only member.
2. Validate every choice before applying changes. If a required transfer is missing or invalid, explain the problem and leave the account intact.
3. Apply transfers and remove the departing account's memberships.
4. Delete private account data, including private deposits, location commodity records, plugin credentials, and linked identity data.
5. Preserve crash-owned deposits and location commodity records, but clear personal attribution and contributor identity.

The deletion operation must not leave a crash without an owner or partially apply transfers if validation fails.

## Crash access and membership

### Create a crash

1. Create the crash and its owner's membership together.
2. Configure join link/code, public discovery, or both. Invitations are not supported.
3. Configure each enabled method for immediate membership or moderator approval.
4. Public discovery exposes crash listing information only; bookmarks remain accessible only to members.

### Join

1. The player submits a link/code or public-discovery join request.
2. Validate that the method is enabled and that its token, if any, is valid and unexpired.
3. If approval is not required, create membership immediately. Otherwise, create a pending request for moderators to review.
4. For a one-use link requiring approval, consume the link when the request is created—not when it is approved.
5. On approval, create membership; on rejection, record the rejection without restoring a consumed one-use link.

Do not create a duplicate membership when an existing member follows another join path.

### Manage membership and ownership

- Owners and moderators can manage membership and join settings. Moderators cannot edit bookmark fields.
- Ownership can be transferred only to a current moderator. Transfer ownership and update roles atomically; the former owner remains a moderator.
- Members can leave; owners and moderators can remove members. Leaving or removal ends access to that crash's deposits on the player's next plugin download without deleting those deposits from the crash. Send `deleted` tombstones for inaccessible row IDs, then re-upsert any matching deposits that remain accessible so RhinoSpotter's local merge stays active.


