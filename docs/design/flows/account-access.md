# Account access flows

## Sign in and use the plugin

1. Use the [Frontier PKCE design](../frontier-pkce-authentication.md) to obtain a verified identity.
2. Link the identity and create or load the account through the account identity workflow.
3. Persist browser identity through CakePHP Authentication middleware.
4. Manage RhinoSpotter credentials through the plugin-key lifecycle service.

## Link Frontier

1. Resolve the stable Frontier subject.
2. Return the linked account when one exists.
3. For an unlinked subject, apply the verification and creation rules in [accounts and identity requirements](../../requirements/accounts-and-identity.md).
4. Start the CakePHP browser session with the resulting account.

## Recovery

Use the account recovery behavior in AP-013. Keep recovery outside the self-service browser flow.
