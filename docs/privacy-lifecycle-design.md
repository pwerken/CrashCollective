# Privacy, authorization, and lifecycle

## Status

Initial design direction based on confirmed requirements and decisions. Keep compact deletion tombstones indefinitely; superseded synchronization updates may be compacted.

## Access boundaries

- Private source deposits and private location commodity records are visible only to their account.
- Crash bookmarks are visible only to current members. A publicly discoverable crash is listed publicly, but discovery never grants non-members access to its bookmarks.
- Use the same authorization rules for website and plugin API operations. Never trust display fields such as the uploaded `commander` value as identity.
- A plugin access key is a bearer credential and identifies its commander. Send it over TLS, encrypt its stored value at rest so the authenticated account owner can view it, and use a keyed digest for authentication lookup. Keep the encryption secret in deployment configuration, never log the key, and invalidate the previous key on rotation. Revocation immediately prevents further API use.
- Sharing is private by default. Attribution is account-wide by default and may be overridden per crash. Preference changes affect future shares only; existing crash attribution is not retroactively changed except to anonymize a deleted account.

## Deletion and membership lifecycle

- Removing a source bookmark from the website deletes it from the player's private collection but does not delete crash copies already shared.
- Disabling a sharing rule stops future propagation from that source but does not remove its existing crash copy. Re-enabling a rule processes the existing source again.
- Leaving or being removed from a crash ends access to that crash's deposit rows. Send `deleted` tombstones for those row IDs while retaining crash-owned records. If matching personal or other-crash rows remain accessible, re-upsert them after the tombstones so RhinoSpotter's locally merged deposit remains active.
- Deleting a crash removes its memberships, settings, shared deposits, commodity aggregates, and related crash-only data.
- Account deletion first validates and applies the required crash ownership transfers, then removes private account data and credentials. Preserve crash-owned data while clearing attribution and contributor identity.

## Operational safeguards

- Do not log plaintext access keys, passwords, or full uploaded bookmark payloads unnecessarily.
- Validate API inputs and enforce object-level authorization on every read and mutation. Public discovery must not imply public bookmark access.
- Use transactions for credential rotation/revocation, membership changes, ownership transfer, and account deletion so partial state is not exposed.

