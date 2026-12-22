# 1 Plugin access and synchronization requirements

## 1.1 Uploads, downloads, and availability

- **AP-018** The system shall accept bookmark uploads from the existing EDRhinoSpotter plugin without requiring a plugin change.
- **AP-019** In response to an EDRhinoSpotter download request, the system shall provide each accessible source and crash deposit separately. The system shall not combine matching deposits in the download.
- **AP-020** When a deposit becomes inaccessible, the system shall notify RhinoSpotter that it is no longer available. If a matching deposit remains accessible, the system shall continue to provide it as active.
- **AP-022** After a player leaves or is removed from a crash, the system shall stop providing that crash's deposits as active in the player's next plugin download. This change shall not affect matching deposits that remain accessible to the player.
- **AP-025** When an uploaded source bookmark lacks the identity data required for safe processing, the system shall retain its latest state without exposing it as an active source deposit. The system shall resolve the missing data without requiring a plugin change.
- **AP-026** The system shall mark a pending source bookmark as failed when identity resolution cannot continue. It shall not automatically retry a failed bookmark.
- **AP-027** The system shall show the current player the pending source-bookmark count when it is greater than zero. It shall let the player view failed pending bookmarks, retry a selected failed bookmark explicitly, and remove a failed bookmark.

## 1.2 Plugin access key

- **AP-021** The system shall let a player view, generate, or revoke their EDRhinoSpotter access key. The system shall reject key generation while a current key exists. The player shall revoke the current key before generating another. Revocation shall immediately prevent further API use with that key.

## 1.3 Authorization

- **AP-023** For data exposed through the website or plugin API, the system shall apply the same access rules: only the owner may access a source deposit or private location commodity record, and only current crash members may access that crash's deposits or shared location commodity records.
