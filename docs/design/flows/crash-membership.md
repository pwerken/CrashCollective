# Crash membership and ownership flows

## Manage membership and ownership

1. Resolve the crash and actor membership.
2. Apply role permissions and transition checks in the membership or ownership service.
3. Persist the membership change in one transaction.
4. Reconcile plugin access after removal or leaving.

The observable permissions are in [crash requirements](../../requirements/crashes.md). Feed reconciliation follows the [RhinoSpotter /submit design](../rhinospotter-submit-endpoint-design.md).
