# 1 Plugin access and synchronization requirements

## 1.1 Plugin access key

- **PS-001** The system shall let a player view, generate, or revoke their EDRhinoSpotter access key. The system shall reject key generation while a current key exists. The player shall revoke the current key before generating another. Revocation shall immediately prevent further plugin API use with that key.

## 1.2 Uploads and downloads

- **PS-002** The system shall accept bookmark uploads from the existing EDRhinoSpotter plugin without requiring a plugin change.
- **PS-003** In response to an EDRhinoSpotter download request, the system shall provide each accessible source and crash deposit separately. The system shall not combine matching deposits in the download.
- **PS-004** When a deposit becomes inaccessible, the system shall notify RhinoSpotter that it is no longer available. If a matching deposit remains accessible, including through a different crash or personal source, the system shall continue to provide it as active.

## 1.3 Pending uploads

- **PS-005** When an uploaded source bookmark lacks the identity data required for safe processing, the system shall retain its latest state without exposing it as an active source deposit. The system shall replace pending state with a newer upload for the same account and plugin bookmark ID. The system shall resolve the missing data without requiring a plugin change.
- **PS-006** The system shall mark a pending source bookmark as failed when identity resolution cannot continue. It shall not automatically retry a failed bookmark.
- **PS-007** The system shall show the current player the pending-upload count when it is greater than zero. It shall let the player view their pending or failed uploads and remove a failed upload. The player shall not see queue-job state or create queue work through the website.

## 1.4 Authorization

- **PS-008** For data exposed through the website or plugin API, the system shall apply the same access rules: only the owner may access a source deposit or private location commodity record, and only current crash members may access that crash's deposits or shared location commodity records.

## 1.5 Download control

- **PS-009** The system shall let a player disable RhinoSpotter feed downloads. Downloads shall default to enabled, and uploads shall remain enabled while downloads are disabled.

## 1.6 Administration

- **PS-010** The system shall give site administrators a website page for sanitized Spansh job status and pending-upload operations. Only a site administrator shall inspect queue jobs or explicitly retry a failed pending upload. The system shall create or reuse one system-resolution job for that retry.
