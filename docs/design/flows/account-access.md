# Account access flows

## Status

Draft flow design based on the confirmed requirements. Frontier email linking and recovery rules are recorded below.

## Register and use the plugin

1. A player creates an account using email and password.
2. When enabling plugin access, associate the account with its single commander identity and issue a plugin access key.
3. Account settings let the player view the current key, rotate it, or revoke it. Rotation invalidates the previous key.

## Link Frontier

1. The player authenticates with Frontier.
2. If the Frontier subject is already linked, sign in to its linked account regardless of a changed email.
3. For an unlinked subject, require a verified Frontier email. If no verified email is available, do not automatically link or create an account.
4. Use the verified email only to find an existing account. Link to that account, preserving its non-authentication data, or create an account if none exists. Do not store the email. If the account is already linked to a different Frontier identity, block the link and direct the player to administrator-assisted recovery. Do not merge or replace identities automatically.
5. After linking, use the stable Frontier subject for returning sign-ins. For an existing account, delete its stored email and password credential. Create a new Frontier account without an email address or password credential.

Frontier OAuth is deferred until the required application key is available. Players cannot unlink the identity themselves in the initial version. Account deletion or administrator-assisted recovery handles exceptional cases.

## Password recovery

During initial development, players request password resets through an administrator-assisted process. The application does not send self-service password-reset emails.
