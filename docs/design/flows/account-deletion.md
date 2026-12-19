# Account deletion flow

## Status

Draft flow design based on the confirmed requirements.

## Delete an account

1. Before deletion, collect an ownership-transfer choice for every owned crash: select an existing moderator, promote a selected member when there is no moderator, or delete the crash when the account is its only member.
2. Validate every choice before applying changes. If a required transfer is missing or invalid, explain the problem and leave the account intact.
3. Apply transfers and remove the departing account's memberships.
4. Delete private account data, including private deposits, location commodity records, plugin credentials, and linked identity data.
5. Preserve crash-owned deposits, location commodity records, and stored deposit attribution strings. Anonymize location-commodity contributors.

The deletion operation must not leave a crash without an owner or partially apply transfers if validation fails.
