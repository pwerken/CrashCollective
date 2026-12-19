# Account deletion flow

## Status

Draft flow design based on the confirmed requirements.

## Delete an account

1. Before account deletion, transfer each owned crash through crash role management or delete it through crash management.
2. To transfer a crash that has members but no moderator, first promote a selected member to moderator. Then transfer ownership to that moderator.
3. If the account is the only member of an owned crash, the owner can delete that crash before account deletion.
4. In the account deletion transaction, check that the player owns no crashes. If any remain, leave the account intact.
5. Remove the departing account's memberships and private data, including private deposits, location commodity records, plugin credentials, and linked identity data.
6. Preserve crash-owned deposits, location commodity records, and stored deposit attribution strings. Anonymize location-commodity contributors.

The account deletion operation must not transfer ownership, delete crashes, or leave a crash without an owner. It must not partially delete data if validation fails.
