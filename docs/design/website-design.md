# Website design

This document defines the browser experience for the Vue 3 single-page application. Functional behavior remains owned by the linked requirements and browser API design.

## 1 Design goals

The website shall help a player complete these tasks without exposing data before authentication:

- Check synchronization status and current plugin access.
- Browse, filter, group, inspect, and remove personal bookmarks.
- Find shared bookmarks from current crashes.
- Create, join, manage, and leave crashes.
- Control bookmark sharing.
- Manage plugin credentials and account preferences.
- Record and inspect location commodity data.
- Request explicit body lookups and monitor their results.

The interface shall use short task-focused workflows. It shall keep personal and crash-owned data distinct. It shall not hide authorization rules or domain state behind presentation.

Each page shall serve one clear purpose. Actions on that page shall support the same purpose and belong to the same workflow. Move unrelated administration, setup, or management actions to a focused page and link to that page.

## 2 Architecture boundary

- CakePHP serves the SPA shell, static assets, browser API, and plugin API from one deployment.
- The browser uses same-origin requests under `/api/v1`.
- Vue owns page composition, interaction state, and client-side navigation.
- The server owns authentication, authorization, validation, pagination, and persistence.
- The SPA shall not edit uploaded bookmark values.
- The SPA shall treat browser responses as untrusted and use server authorization as the access boundary.
- The SPA shall read the CSRF token from the application shell and send it with state-changing requests.

Use Vue Router for URL-backed page and detail navigation. A history route gives a stable entry point for crash details, join codes, browser filters, account settings, and pending work. Avoid a second state store until page-level composition requires it. Vue `ref` values and focused composables can own initial local state.

Rejected alternative: keep the current single component and view enum. That approach is useful for the first milestone, but it creates one ownership point for unrelated workflows and prevents reliable deep links.

## 3 Authentication shell

### 3.1 Signed-out view

The signed-out view shall show:

- The product name and a short description.
- One primary action that starts Frontier sign-in.
- A short privacy statement that the website does not expose application data before sign-in.
- Loading and failure states for the session check and sign-in redirect.

It shall not request protected overview, bookmark, crash, body, or account endpoints before the session check returns `authenticated: true`.

### 3.2 Signed-in application shell

The signed-in shell shall include:

- A compact product header.
- A desktop side navigation or a mobile bottom navigation.
- A page title and current task context.
- The current commander display name.
- A sign-out action.
- A global status indicator for active errors or pending operational work.

Primary navigation:

| Area | Default route | Purpose |
| --- | --- | --- |
| Overview | `/` | Start the next relevant task and review current status. |
| Bookmarks | `/bookmarks` | Search and inspect authorized bookmark data. |
| Crashes | `/crashes` | Open member crashes, discover crashes, and review join requests. |
| Account | `/account` | Manage preferences, plugin access, pending uploads, and account deletion. |

The selected area shall remain visible in the navigation. A nested crash or bookmark view shall not change the primary area.

## 4 Overview

The overview shall answer four questions:

1. Are uploads and plugin access ready?
2. How much personal and crash data is available?
3. Does any pending work require action?
4. What can the player do next?

Use this order:

1. Page heading and commander context.
2. One actionable status panel for work that needs attention. Include pending deposits, lookup failures, and a missing plugin access key in this panel.
3. Summary cards for personal bookmarks, crash bookmarks, crashes, and recent synchronization.
4. Recent bookmarks with links to the full browser.
5. Quick actions for the overview's main tasks: searching bookmarks and opening crashes.

The actionable status panel shall show the most important issue first and shall link to a focused page for the required action. It shall not become a separate form for unrelated tasks.

Do not show a red error panel for a completed empty state. A player with no bookmarks or crashes should see a clear first-use action.

## 5 Bookmark browsing

### 5.1 Route and state

Use `/bookmarks` for the browser. Keep supported filters, the selected scope, and the expanded hierarchy in the URL where practical. Browser reload and back navigation shall restore the current search state.

The page shall provide:

- Scope selection for all accessible data, personal data, or one crash.
- Search and typed filters for system, body, commodity, density, amount, and rigs.
- A cursor-paged system list. Load all bodies and locations below an opened system or body.
- A flat bookmark list when hierarchy navigation does not fit the task.
- A reset action that clears all active filters.
- A result count and the current scope label.

Apply every selected filter with AND semantics. Load filter values from the facet endpoint. Do not fetch complete bookmark pages to build filter controls.

### 5.2 Hierarchy

The system, body, and location levels shall load when opened. Opening a sibling shall close the previous sibling at that level. Each level shall show a meaningful count and an explicit loading, empty, or failed state.

The children of an opened item shall appear in a full-width region below that item. They shall not be nested through repeated horizontal indentation. The hierarchy shall show depth through labels, separators, and selected state rather than by reducing the available content width.

Show the complete body name. Sort body names naturally so embedded numbers compare by value, such as `System 2` before `System 10`.

Show numbered entries as `Location N`. Show location key `0` as `Unassigned`. Sort locations by number with the unassigned entry first.

Keep one open system, body, and location. Opening a sibling closes the previous open item at that level. Keep personal bookmarks and each crash collection visually distinct, even when RhinoSpotter may merge matching downloaded rows locally.

Numbered locations shall provide:

- Bookmark count.
- Commodity-record indicator.
- Bookmark list.
- Map tab when implementation supports a valid numbered-location map.

The unassigned location bucket shall provide a list only. It shall not show a map or commodity editor.

### 5.3 Bookmark details

A bookmark detail panel or page shall show:

- Deposit source: personal or a named crash.
- System and body.
- Numbered or unassigned location.
- Commodity, density, amount, rigs, depletion state, and attribution when present.
- Other supported uploaded values in a read-only details section.
- Coordinates when valid.
- A removal action only for a personal source bookmark.

Removal shall require confirmation that crash-owned copies remain unchanged. Uploaded values shall not have edit controls.

### 5.4 Location view

For a numbered location, the list and map shall use the same authorized bookmark data. A static map shall plot only records with valid coordinates. Records without valid map data shall remain in the list and show why they are not plotted.

The location view shall also show:

- Known location count and pending Spansh system-job status.
- Body planet type and relevant physical metadata.
- Private commodity record and supported crash commodity data.
- A scouting summary that distinguishes mapped deposits, known locations, and commodity reports.

The website shall show private commodity records read-only. RhinoSpotter remains the only source for private commodity creation, replacement, and removal.

The website shall not provide a galaxy-wide map.

## 6 Crash workflows

### 6.1 Crash list

`/crashes` shall separate:

- Crashes the player belongs to.
- Public discovery.
- Join with a code or a URL that carries the code.
- The player's pending join requests.

Each member crash shall show its name, role, summary counts, and a clear open action. Public discovery shall show summaries only. It shall not imply that discovery grants bookmark access.

If the player has no commander display name, create and join actions shall lead to a focused name-entry step. The website shall preserve the intended crash action and resume it after the player saves a nonblank name. The player shall still be able to browse public crash summaries before setting a name.

### 6.2 Crash details

Use a URL-backed detail route for a selected crash. The detail view shall use role-aware sections:

| Section | Member | Moderator | Owner |
| --- | --- | --- | --- |
| Summary and crash collection | Read | Read | Read |
| Members | Read | Manage allowed roles | Transfer ownership and manage roles |
| Join settings and requests | Read only when allowed | Manage | Manage |
| Shared location commodities | Read and contribute | Edit and remove | Edit and remove |
| Crash settings | Read | Edit | Edit and delete when allowed |

Do not rely on hidden buttons as the only indication of permission. The page shall provide a short role label and explain unavailable actions when the action is important.

### 6.3 Creation and membership

Crash creation shall require a nonblank commander display name, then collect the crash name and optional description. After creation, move directly to the new crash.

Join link handling shall:

1. Require the player to sign in.
2. Require a nonblank commander display name before submission.
3. Show the crash summary before submission when the code and API allow it.
4. Explain that a one-use code is consumed when submitted.
5. Show approval pending as a stable state.
6. Route an immediate approval to the crash.

Do not add invitation or account-search controls.

### 6.4 Sharing

Membership shall explain that all current and future personal bookmarks are
shared with the crash. Do not show sharing controls or per-bookmark Share
actions. RhinoSpotter controls whether an uploaded bookmark includes the
commander name or anonymous attribution.

## 7 Account area

The account area shall group:

- Profile and display preferences.
- RhinoSpotter attribution explanation.
- Plugin access-key view, generation, and revocation.
- Pending and failed plugin deposits.
- Account deletion.

The commander display-name control shall require a nonblank value after the player has set a name. It may allow a name change, but it shall not allow the player to clear an existing value.

### 7.1 Plugin access key

Reveal a plugin access key only after the player explicitly opens it. For a newly generated key, show that the value is sensitive and provide one copy action. Do not write the key to local storage or another durable browser store. The key endpoints shall return `Cache-Control: no-store`.

When a key exists, do not offer generate alongside revoke. The player shall revoke first, then generate a replacement. Revocation shall require confirmation and explain that RhinoSpotter uploads will stop until the player installs a new key.

### 7.2 Pending uploads

Show a pending-upload count on the overview only when the count is greater than zero. The account area shall list the player's pending and failed rows. A failed row shall offer removal. The account area shall not show queue-job IDs, references, worker state, or retry controls.

### 7.3 Administration

Show an administration navigation item only for a site administrator. The administration page shall show sanitized Spansh job and worker status and list pending or failed uploads across accounts. A failed upload shall offer administrator retry or removal. State-changing actions shall require confirmation.

The page shall poll while queued work is pending or running. The server remains the authorization boundary. If administrator access is revoked, the next request shall return `403` and expose no further administration data.

### 7.4 Account deletion

Account deletion shall start with a consequence summary. If the player owns crashes, the website shall list each owned crash and direct the player to transfer ownership or delete it. The deletion request shall remain disabled or return a conflict response until no owned crashes remain.

The confirmation shall require an explicit destructive action. After success, clear client state and return to the signed-out view.

## 8 Interaction and content rules

### 8.1 Data state

Every data region shall handle:

- Initial loading.
- Empty result.
- Successful data.
- Request failure.
- Partial or stale state when a refresh fails.
- Mutating or queued state.

Keep previously loaded data visible during a refresh. Show the refresh failure next to the stale region. Do not replace useful data with a generic empty state.

### 8.2 Errors

Map `application/problem+json` fields to:

| Status | Browser behavior |
| --- | --- |
| `401` | Clear authenticated state and show the signed-out view. |
| `403` | Explain the permission boundary and preserve the current page. |
| `404` | Show a not-found or no-longer-accessible state. |
| `409` | Explain the conflicting state and offer the supported next action. |
| `422` | Show field-level errors and focus the first invalid field. |
| `429` | Preserve entered values and show the retry delay. |
| `5xx` | Preserve entered values and allow a safe retry. |

Do not show raw server errors, secrets, full request payloads, or internal identifiers that do not help the task.

### 8.3 Pagination

Use cursor pagination for collections. Keep current results while the next page loads. Disable a navigation action after the final page. Return the player to a stable point if a refresh invalidates a cursor.

### 8.4 Destructive actions

Confirm:

- Personal bookmark removal.
- Crash ownership transfer.
- Member removal.
- Join-token revocation.
- Plugin-key revocation.
- Crash deletion.
- Shared commodity removal.
- Account deletion.

Use a context-specific explanation and a clearly labelled action. Do not use the same generic confirmation for every operation.

## 9 Visual design

### 9.1 Product direction

Use a restrained dark interface that fits Elite Dangerous without copying game UI assets. Orange represents urgent or destructive attention. Blue represents navigation, selection, and active data. Neutral slate colors form the base hierarchy.

Keep atmospheric gradients in the page background. Use solid, high-contrast surfaces for controls and data so the visual treatment does not reduce readability.

### 9.2 Typography and spacing

- Use one sans-serif UI family.
- Reserve large display type for signed-out and overview headings.
- Use consistent sentence case for page and section labels.
- Use a 4 px-based spacing scale.
- Keep line length near 70 characters for explanatory content.
- Use tabular numerals for counts, distances, coordinates, and pagination.

### 9.3 Components

Build these shared components:

- Application shell and navigation.
- Page header.
- Status and problem banners.
- Loading, empty, and stale-data states.
- Data card and summary card.
- Form field with validation text.
- Paginated list.
- Confirm dialog.
- Role and state badge.
- Bookmark row and detail.
- Crash summary card.
- System, body, and location tree nodes.
- Static location map.

Use one semantic component API for loading, error, disabled, and busy states. Avoid feature-specific copies of basic controls.

## 10 Responsive design

- Support a minimum viewport width of 320 px.
- On narrow screens, replace the side navigation with labelled bottom navigation or a compact menu.
- Stack page actions below headings.
- Convert wide data tables to labelled rows or horizontal regions with an explicit overflow cue.
- Keep forms to one column below the mobile breakpoint.
- Keep destructive actions away from repeated tap targets.
- Do not require hover to expose an action or explanation.
- Keep bookmark filters usable without loading all filter values into one large menu.

## 11 Accessibility

The initial implementation shall target WCAG 2.2 AA:

- Maintain visible keyboard focus.
- Provide labels for every input and status icon.
- Use native buttons, links, forms, and dialogs where possible.
- Keep color secondary to text or icons for state.
- Announce route changes and important asynchronous status changes.
- Move focus to a new page heading after navigation.
- Return focus to the trigger when a dialog closes.
- Associate field errors with the correct control.
- Keep touch targets at least 44 by 44 CSS pixels for primary actions.
- Respect reduced-motion preferences.

## 12 Frontend code organization

Use this initial structure:

```text
frontend/src/
  app/
  api/
  components/
  composables/
  pages/
  types/
```

- `app` owns the router, application shell, and session bootstrap.
- `api` owns typed request functions and problem mapping.
- `components` owns shared presentation components.
- `composables` owns reusable loading, polling, pagination, and form state.
- `pages` owns feature flows such as bookmarks, crashes, and account.
- `types` mirrors supported API response shapes.

Keep domain rules on the server. Do not duplicate sharing, authorization, membership, or matching decisions in frontend code.

Split the current large SPA component by page first. Extract shared controls only after at least two pages use the same behavior.

Rejected alternative: introduce Pinia as the initial state layer. The current product has server-owned data and page-local interactions, so a global client store adds a second source of truth before the application needs it.

## 13 Delivery sequence

Deliver website work with the milestones in the implementation plan:

1. Extract the signed-in shell, navigation, and reusable status patterns.
2. Refine the implemented overview, bookmark browser, crashes, and account flows.
3. Add account pending-upload status and the admin-only Spansh job page.
4. Add location commodities and scouting views.
5. Add coverage maps and numbered-location map interactions.
6. Verify account deletion, role edge cases, and release hardening.

Each increment shall include browser tests for its critical path, permission boundary, responsive layout, and failure state.

## 14 Related requirements and design

- [Functional requirements](../requirements/README.md)
- [REST API design](../../src/Controller/Api/V1/README.md)
- [System architecture](architecture.md)
- [Account, crash, and bookmark workflows](../../src/Model/Service/README.md)
- [Frontier PKCE authentication](../../src/Model/Integration/README.md)
