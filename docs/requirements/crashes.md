# 1 Crash requirements

## 1.1 Crash creation and ownership

- **CR-001** The system shall let a player create a crash. A crash shall contain only bookmarks shared through plugin uploads; players shall not be able to create bookmarks manually.
- **CR-002** The system shall store a name for each crash and shall let its owner set an optional description.
- **CR-013** In the initial release, the system shall require a nonblank commander display name before a player creates or joins a crash.
- **CR-004** The system shall let the crash owner transfer ownership to a moderator.
- **CR-005** The system shall let the crash owner delete a crash only when the crash has no members or moderators other than its owner. Deletion shall remove its memberships, settings, shared deposits, commodity records, and other crash-only data.

## 1.2 Membership and role permissions

- **CR-003** In the initial release, the system shall let the crash owner and designated moderators remove members.
- **CR-010** The system shall not let crash moderators edit bookmark data.
- **CR-011** In the initial release, the system shall not let players search for accounts.
- **CR-012** In the initial release, the system shall not let crash owners or moderators add members directly.

## 1.3 Join methods and discovery

- **CR-006** The system shall let the crash owner and designated moderators enable either or both of these join methods: join codes and public discovery. They shall be able to change these settings after they enable them. A URL may carry a join code for convenient entry. The system shall not provide crash invitations.
- **CR-007** The system shall let the crash owner or a designated moderator set each enabled join code to one-use, time-limited, or permanent. For each enabled join method, they shall also be able to choose immediate membership or moderator approval.
- **CR-008** When a player submits a join request using a one-use join code, the system shall consume it immediately, whether membership is immediate or requires moderator approval.
- **CR-009** The system shall list a publicly discoverable crash only to authenticated players. It shall show the crash's bookmarks and shared location commodity records only to current members; public discovery shall not grant access to either.
