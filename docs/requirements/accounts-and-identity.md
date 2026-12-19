# 1 Account and identity requirements

## 1.1 Local sign-in and password recovery

- **AP-001** During initial development, the system shall let players who have not linked a Frontier identity sign in with an email address and password.
- **AP-013** During initial development, the system shall handle password resets for accounts that have not linked a Frontier identity through an administrator. It shall not provide a self-service reset email.

## 1.2 Frontier sign-in and identity linking

- **AP-002** After the project obtains a Frontier Developments application key, the system shall let players sign in with a Frontier identity. Each Frontier identity shall represent one commander and shall have an optional one-to-one link to an account.
- **AP-003** On a player's first sign-in with Frontier, the system shall require a verified Frontier email address before it links or creates an account.
- **AP-004** On a player's first sign-in with Frontier and a verified email address, if an account has that email address, the system shall link the Frontier identity to that account and preserve the account's non-authentication data.
- **AP-005** On a player's first sign-in with Frontier and a verified email address, if no account has that email address, the system shall create an account for the Frontier identity.
- **AP-006** After linking or creating an account, the system shall not retain the verified Frontier email address. When it links an existing account, the system shall delete that account's stored email address.
- **AP-007** When the system links an existing account to a Frontier identity, it shall delete that account's stored password credential.
- **AP-008** The system shall let players sign in to a Frontier-linked account only through Frontier.
- **AP-009** If Frontier does not provide a verified email address, the system shall not automatically link or create an account.
- **AP-010** After the first sign-in with Frontier, the system shall recognize future sign-ins as belonging to the account linked to that Frontier identity.
- **AP-011** If a verified Frontier email address matches an account linked to a different Frontier identity, the system shall block automatic linking and direct the player to administrator-assisted recovery. The system shall not merge accounts or replace the linked identity automatically.
- **AP-012** In the initial version, the system shall not let players unlink their Frontier identity. Account deletion or administrator-assisted recovery shall handle exceptional cases.

## 1.3 Account deletion and retained data

- **AP-014** When a player deletes their account, the system shall delete their private data, including private deposits and location commodity records. It shall keep crash-owned deposits and location commodity records, preserve stored deposit attribution strings, and anonymize the account identity on retained location-commodity contributions.
- **AP-015** Before a player deletes their account, the system shall require the player to transfer ownership of each crash they own to a moderator through crash role management.
- **AP-016** If an owned crash has no moderator, the system shall let the owner promote a selected member to moderator. The owner shall then transfer ownership to that moderator through crash role management before account deletion.
- **AP-017** If the deleting player is the only member of an owned crash, the system shall delete that crash and its crash-only records with the account.
