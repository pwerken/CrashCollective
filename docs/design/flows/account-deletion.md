# Account deletion flow

## Delete an account

1. Before account deletion, transfer each owned crash through crash role management or delete it through crash management.
2. Apply the ownership preparation rules in AP-015 through AP-017.
3. Run the account deletion service in one transaction.
4. Apply AP-014, AP-007, AP-012, and AP-018 to the deleted account's data.
5. Roll back the complete operation if validation or persistence fails.

This flow does not transfer ownership or delete crashes implicitly.
