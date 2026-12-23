# 1 Account and identity requirements

## 1.1 Browser access

- **AP-001** The system shall require a Frontier identity for browser access.
- **AP-013** The system shall handle exceptional account recovery through an administrator.
- **AP-004** The system shall not provide self-service account recovery.
- **AP-024** Before a visitor signs in, the system shall not provide application data to that visitor.

## 1.2 Frontier sign-in and identity linking

- **AP-002** The system shall associate each account with exactly one stable Frontier subject.
- **AP-005** The system shall associate different Frontier subjects with different accounts.
- **AP-003** On a player's first sign-in, the system shall create an account from the stable Frontier subject.
- **AP-010** After the first sign-in with Frontier, the system shall recognize future sign-ins as belonging to the account linked to that Frontier identity.
- **AP-009** If Frontier does not provide the stable subject, the system shall not link or create an account.
- **AP-008** The system shall let players sign in to a Frontier-linked account only through Frontier.
- **AP-006** The system shall not request or retain personal information from Frontier other than the stable Frontier subject and information required to complete the current sign-in exchange.
- **AP-011** During Frontier sign-in, the system shall not replace a linked Frontier identity automatically.

## 1.3 Commander display name

- **AP-025** In the initial release, the system shall let a player set their commander display name.
- **AP-026** Once set, the system shall not let a player make their commander display name blank.

## 1.4 Account deletion and retained data

- **AP-014** When a player deletes their account, the system shall delete their private data, including private deposits and location commodity records.
- **AP-007** When a player deletes their account, the system shall keep crash-owned deposits and location commodity records.
- **AP-012** When a player deletes their account, the system shall preserve stored deposit attribution strings.
- **AP-018** When a player deletes their account, the system shall anonymize the account identity on retained location-commodity contributions.
- **AP-015** When a player requests account deletion, the system shall reject the request if the player owns any crashes.
- **AP-016** Before account deletion, if an owned crash has other members but no moderator, the system shall let the owner promote a member to moderator.
- **AP-019** Before account deletion, if an owned crash has other members and a moderator, the system shall let the owner transfer ownership to that moderator.
- **AP-017** Before account deletion, if the owner is the only member of an owned crash, the system shall let the owner delete that crash and its crash-only records.
