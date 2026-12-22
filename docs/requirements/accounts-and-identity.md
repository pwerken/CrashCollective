# 1 Account and identity requirements

## 1.1 Browser access

- **AP-001** The system shall require a Frontier identity for browser access.
- **AP-013** The system shall handle exceptional account recovery through an administrator. It shall not provide self-service recovery.
- **AP-024** Before a visitor signs in, the system shall not provide application data to that visitor.

## 1.2 Frontier sign-in and identity linking

- **AP-002** After the project obtains a Frontier Developments application key, the system shall let players sign in with a Frontier identity. Each Frontier identity shall represent one commander and shall have an optional one-to-one link to an account.
- **AP-003** On a player's first sign-in, the system shall create an account from the stable Frontier subject.
- **AP-004** The system shall use the stable Frontier subject for account lookup and shall not use an email address or another provider claim to find or merge accounts.
- **AP-005** A different Frontier subject shall result in a separate account.
- **AP-006** The system shall not request or retain a Frontier email address.
- **AP-007** The system shall not accept local password credentials for a Frontier-linked account.
- **AP-008** The system shall let players sign in to a Frontier-linked account only through Frontier.
- **AP-009** If Frontier does not provide the stable subject, the system shall not link or create an account.
- **AP-010** After the first sign-in with Frontier, the system shall recognize future sign-ins as belonging to the account linked to that Frontier identity.
- **AP-011** During Frontier sign-in, the system shall not merge accounts or replace a linked Frontier identity automatically.
- **AP-012** In the initial version, the system shall not let players unlink their Frontier identity. Account deletion or administrator-assisted recovery shall handle exceptional cases.

## 1.3 Account deletion and retained data

- **AP-014** When a player deletes their account, the system shall delete their private data, including private deposits and location commodity records. It shall keep crash-owned deposits and location commodity records, preserve stored deposit attribution strings, and anonymize the account identity on retained location-commodity contributions.
- **AP-015** When a player requests account deletion, the system shall reject the request if the player owns any crashes.
- **AP-016** Before account deletion, if an owned crash has other members but no moderator, the system shall let the owner promote a member to moderator and transfer ownership to that moderator.
- **AP-017** Before account deletion, if the owner is the only member of an owned crash, the system shall let the owner delete that crash and its crash-only records.
