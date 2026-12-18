# CrashCollective refinement handoff

This document records the current product refinement so the work can resume in a later session. Confirmed requirements and open questions are kept separate; open questions must not be treated as decisions.

## Project goal

Build a website and API for the user and fellow Elite Dangerous players to upload, manage, search, and share bookmarks from the existing EDRhinoSpotter EDMC plugin.

## Agreed project phases

1. **Refinement:** determine the required functionality and capture decisions and open questions.
2. **Prioritization and design:** prioritize the requirements, then create an implementation plan and design.
3. **Coding:** begin implementation only after the plan and design are ready.

The project is currently in phase 1. Prioritization, architecture/design, and implementation have not started.

## Confirmed requirements

### Accounts and plugin API

- Sign-in will use OAuth provided by Frontier Developments. One Frontier login represents one commander.
- CrashCollective must support the existing EDRhinoSpotter upload request format without requiring a plugin change.
- The plugin upload includes an `access_key`, which CrashCollective must check and use to identify the commander, and each bookmark has a unique ID. The same bookmark ID for the same commander identifies the same bookmark.
- Re-uploading a bookmark with the same ID updates the existing bookmark rather than creating a duplicate.
- EDRhinoSpotter already supports downloading bookmarks from its configured server. CrashCollective should make available all bookmarks the player currently has access to: their own and bookmarks from every crash they belong to.
- Players should be able to view, rotate, and revoke their EDRhinoSpotter access key in CrashCollective.

### Bookmarks

- Bookmarks originate from plugin uploads. Users cannot manually create bookmarks.
- Owners do not edit uploaded bookmark data on the website; changes come from the plugin.
- Users can search their own bookmarks and bookmarks available through their crashes. Search should match any or all bookmark attributes, including system, body, mineral type, rig size, and other uploaded fields.
- Keep browsing simple with a list of results; a galactic map is not currently required.
- If an owner deletes a bookmark in the plugin, it is removed from that owner's bookmark list.
- A bookmark shared with a crash remains in that crash when the owner removes it from their own list. A crash moderator should be able to see that the sharer removed it and choose whether to keep or remove the crash copy.
- The same bookmark can be shared with multiple crashes.
- A crash has its own collection. Sharing a bookmark adds/merges it into that collection.
- A shared copy should receive later changes from its owner's bookmark while the owner has not changed that bookmark's sharing permissions.

### Crashes (groups)

- Players can create a group, referred to as a “crash.” A crash's bookmarks come from plugin uploads shared into it; no one can manually enter a bookmark.
- The crash owner or designated moderators can manage membership.
- The owner can enable one or more ways to join: invitation, join link/code, and public discovery. These choices can be changed later.
- Join links/codes can be revoked. Each enabled join method can be configured to add players immediately or require moderator approval.
- A publicly discoverable crash is listed publicly by default, but its bookmarks are not visible to non-members by default. Moderators can change the setting controlling whether non-members can see those bookmarks.
- Only moderators may edit some properties of bookmarks in a crash. The specific editable properties have not been decided.

## Open questions

- Which bookmark properties, if any, can crash moderators edit?
- When a player leaves or is removed from a crash, should that crash's bookmarks disappear from the player's next plugin download? This question was asked but not answered.
- Precisely when should synchronization from an owner's bookmark to a crash copy stop after the owner changes sharing permissions, and what should happen to the existing copy?
- How should the API represent group provenance and handle collisions if different commanders' bookmarks have the same ID in a crash collection?
- What exact request/response details does the existing plugin expect for upload and download? Confirm these against the plugin's current implementation before designing the API.

## Resume point

Continue phase 1 by resolving the open requirements. Once refinement is complete, move to phase 2 to prioritize requirements and produce a plan and design. Do not start coding before that plan and design are ready.
