# Account deletion flow

## Status

Draft flow design based on the confirmed requirements.

## Delete an account

1. Before account deletion, require ownership transfer for every owned crash. Transfer it through crash role management to an existing moderator.
2. If a crash has no moderator, promote a selected member to moderator through crash role management. Then transfer ownership to that moderator.
3. If the account is the only member of an owned crash, offer deletion of that crash with the account.
4. Validate that no owned crash remains. Also validate every crash marked for deletion. Leave the account intact if validation fails.
5. Apply crash deletion choices and remove the departing account's memberships.
6. Delete private account data, including private deposits, location commodity records, plugin credentials, and linked identity data.
7. Preserve crash-owned deposits, location commodity records, and stored deposit attribution strings. Anonymize location-commodity contributors.

The account deletion operation must not transfer ownership or leave a crash without an owner. It must not partially delete data if validation fails.
