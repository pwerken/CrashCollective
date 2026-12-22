# Account access flows

## Sign in and use the plugin

1. A player creates an account through Frontier sign-in.
2. When enabling plugin access, associate the account with its single commander identity and issue a plugin access key.
3. Account settings let the player view the current key, rotate it, or revoke it. Rotation invalidates the previous key.

## Link Frontier

1. The player authenticates with Frontier.
2. If the Frontier subject is already linked, sign in to its linked account regardless of a changed email.
3. For an unlinked subject, require a verified Frontier email. If no verified email is available, do not automatically link or create an account.
4. Use the verified email only as evidence that the first sign-in can create an account. Do not use the email to find, merge, or migrate an existing account. Create a new account without storing the email.
5. After linking, use the stable Frontier subject for returning sign-ins. Do not replace linked identities automatically.

The system does not use an email address to identify or merge accounts. A different Frontier subject therefore results in a separate account.

Frontier sign-in uses the authorization-code flow with PKCE S256 as a public client. The token exchange does not use a client secret. Frontier OAuth remains disabled until the client ID and callback URL are available. Players cannot unlink the identity themselves in the initial version. Account deletion or administrator-assisted recovery handles exceptional cases.

## Recovery

Account recovery requires administrator assistance. The initial version does not provide self-service recovery.
