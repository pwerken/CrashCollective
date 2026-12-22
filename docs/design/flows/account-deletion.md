# Account deletion flow

## Delete an account

1. Before account deletion, transfer each owned crash through crash role management or delete it through crash management.
2. Apply the ownership preparation rules in AP-015 through AP-017.
3. Run the account deletion service in one transaction.
4. Delete private data and memberships, while applying the preservation rules in AP-014.
5. Roll back the complete operation if validation or persistence fails.

This flow does not transfer ownership or delete crashes implicitly.
