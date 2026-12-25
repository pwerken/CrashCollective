# External integrations

This folder isolates external protocols and response mapping. Integration classes do not own local transactions or HTTP controller responses. Services decide when to call a provider and how provider results affect local records.

Frontier OAuth and Spansh lookups are optional external integrations. Ordinary website and bookmark operations do not depend on the providers being available.

## Frontier public-client PKCE authentication

### Purpose

This document describes the Frontier Developments OAuth 2.0 authorization-code flow with PKCE S256 for a public client. It does not require a client secret.

### Required registration

The client operator shall register the callback URL with Frontier. The callback URL sent in the authorization request and token request shall exactly match the registered URL.

The Frontier public client shall have:

- A client ID issued by Frontier.
- A registered callback URL.
- PKCE support enabled.

The client does not require or use a client secret.

### Endpoints

```text
Authorization: https://auth.frontierstore.net/auth
Token:         https://auth.frontierstore.net/token
Identity:      https://auth.frontierstore.net/decode
```

### Authorization request

The client starts sign-in by sending the user to the authorization endpoint.

Generate:

- A cryptographically random `state`.
- A 32-byte cryptographically random value.
- A PKCE `code_verifier` by Base64URL encoding those 32 bytes without padding.

The verifier is 43 URL-safe characters. Store the verifier and state in protected temporary client state for the duration of the flow. Do not expose the verifier in URLs, logs, or page data.

Calculate the challenge as:

```text
BASE64URL(SHA256_BINARY(code_verifier))
```

The authorization redirect contains:

- `response_type=code`
- `client_id`
- `redirect_uri`
- `scope=auth`
- `state`
- `code_challenge`
- `code_challenge_method=S256`

Request `capi` in addition to `auth` only when the client also needs Companion API access.

### Callback validation

Frontier redirects the user agent to the registered callback URL.

The callback may contain an OAuth error instead of an authorization code. The client shall handle those error responses without exposing provider credentials or tokens.

For a successful callback, the client shall:

1. Read `code` and `state`.
2. Read the expected state and verifier from protected temporary client state.
3. Remove the stored state and verifier immediately.
4. Require an exact `state` match.
5. Require the authorization code and verifier to be present.
6. Reject the request if callback data is invalid or expired.

This `state` check protects the login CSRF boundary. PKCE protects the authorization code.

### Token exchange

The client sends a form-encoded `POST` request to Frontier's token endpoint. The request contains:

- `grant_type=authorization_code`
- `code`
- `redirect_uri`
- `client_id`
- `code_verifier`

The request does not contain `client_secret`.

Frontier shall return an `access_token`. It may also return a refresh token. Store tokens only when the client needs a later authorized request. Protect them as credentials.

The client shall handle standard OAuth error responses. It shall not log authorization codes or tokens.

### Identity request

The client sends a `GET` request to Frontier's decode endpoint. It sets:

```text
Authorization: Bearer <access_token>
```

The decoded data must contain:

- `iss` equal to `https://auth.frontierstore.net`.
- A future numeric `exp`.
- A nested `usr` object.
- `usr.customer_id`.

The stable Frontier subject is `usr.customer_id`. Other clients can use this ID as their Frontier account key.

The `auth` scope may return account identity information. CrashCollective shall use only `usr.customer_id`. The integration shall ignore all other personal provider claims and retain access tokens only while the current sign-in exchange requires them.

### Security properties

The Frontier flow requires:

- HTTPS for a deployed callback URL.
- Exact callback URL registration with Frontier and exact matching in requests.
- Cryptographically random state and verifier values.
- Client-state-bound state and verifier values.
- Single-use callback state and verifier values.
- PKCE S256, not plain PKCE.
- No client secret in source, browser code, or environment configuration for a public client.
- Protected storage for any retained Frontier tokens.
- No logging of authorization codes, verifier values, access tokens, or refresh tokens.
- Expiry and issuer validation for decoded identity data.

### Rejected alternatives

- A client-secret flow is rejected because a public client cannot keep the secret confidential.
- Plain PKCE is rejected because Frontier supports the stronger S256 method.
- Email-based identity matching is rejected because `usr.customer_id` is the stable Frontier subject.
- The `capi` scope shall not be requested unless Companion API access is required.

## RhinoSpotter protocol findings

These notes record compatibility findings for RhinoSpotter 9.0.0. The plugin contract is implemented by the submit controller and model services.

The inspected plugin contains the contract in `docs/UPLOAD.md` and `docs/API.md`. Its relevant implementation is in `rs_core/upload.py`, `rs_core/team.py`, `rs_core/database.py`, and `rs_api.py`. Verify these notes when the supported plugin version changes.

### Bookmark identity

- An upload `id` belongs to the commander's local RhinoSpotter database. It is not globally unique.
- Identify a source bookmark by `(authenticated account, plugin bookmark ID)`.
- A shared crash copy has an independent server identity.
- Download IDs must be globally unique server integers for the life of a deposit.
- RhinoSpotter 9.0.0 matches body and commodity within 120 m.
- `spotted_by` is display attribution. Server-side authorization and provenance remain in CrashCollective.

### Wire representation

Uploads use `POST /submit` with `access_key` and a `deposits` batch of up to 50. A successful response advertises downloads with integer `rev`. Download probes use empty `deposits`, the previous `after` cursor, and requested features.

The exposed bookmark fields are:

| Category | Fields |
| --- | --- |
| System and body | `system`, `system_address`, `body`, `body_id` |
| Location | `location`, `latitude`, `longitude`, `heading`, `planet_radius` |
| Deposit | `material`, `rigs`, `amount`, `density`, `terrain` |
| State and times | `depleted`, `depleted_at`, `mined_again_at`, `marked_at`, `updated_at` |
| Source identity | `commander`, `id` |
| Download data | `team`, `server_id`, `depleted_by`, `deleted_on_server` |

RhinoSpotter calls the commodity field `material` in its API and upload format. The local plugin database calls it `commodity`.

### Plugin merge behavior

RhinoSpotter merges downloaded deposits by body, commodity, and proximity. It may retain one server ID for a locally merged bookmark. The server therefore returns each accessible source or crash deposit separately and re-upserts accessible matches after deletion tombstones.

RhinoSpotter does not upload deletion tombstones. Website removal is the authoritative source-deposit deletion path.

RhinoSpotter 8.7.3 and later can synchronize seen materials through `seen_owner`. Coverage maps use `maps` from version 9.0.0. Do not advertise either optional feature before its CrashCollective milestone implements the full authorized synchronization behavior.

### Seen-material contract

`RhinoSpotterSeenMaterialService` owns the RhinoSpotter 8.7.3 upload shape. A `seen` upload contains at most 50 sets. Each set has exactly `system`, `body`, `location`, `materials`, and `saved_at`. `location` is an integer from 1 through 50. `materials` is a complete list and may be empty to remove the private set. The service rejects duplicate locations within one batch, unsupported or duplicate material names, and timestamps that are not UTC ISO 8601 values.

The service orders complete sets with `saved_at`. A newer set replaces the stored state. An older set is stale. An identical set is idempotent. A different set with the same timestamp is rejected because its order is ambiguous.

`materials` stores the RhinoSpotter material name, display abbreviation, and direct category label. `MaterialsTable` returns alphabetical catalogue order and validates complete selections. The catalogue has no planet-type relation.

Step 8.3 stores each unresolved `saved_at` state in its own `pending_location_materials` row and queues one Spansh job for it. A newer unresolved upload never replaces an older pending row. A job can process matching rows for the same system in descending `saved_at` order. A direct upload whose identity is already known goes to `location_materials` and clears only older or equal pending state.

Promotion and direct uploads compare `saved_at` against stored private state. An older pending row cannot replace a newer set. An empty set marks existing material rows as deleted. If no material rows exist, the upload stores nothing. A later set reactivates matching deleted rows and updates their state fields. Missing bodies, invalid locations, and failed Spansh requests leave the pending row failed without changing active private data.

The local map uses a flat projection. Longitude offsets are scaled by the cosine of the center latitude. Latitude offsets remain vertical. Planet radius converts angular offsets to metres.

## Spansh

`SpanshProvider` is the abstraction for enabled and disabled providers. `HttpSpanshProvider` reads endpoint configuration from CakePHP `Configure`. `SpanshSystemExtractor` maps one system dump into regular detached `System` and `Body` entities.

Keep HTTP details, field names, and unit conversion inside this boundary. Services and Tables consume domain entities rather than provider-specific data objects.

An upload with missing system or body identity creates one job for that pending version. Seen-material jobs use the system-name endpoint because their RhinoSpotter contract has no system address. Deposit jobs keep their existing address behavior. The worker first checks persisted system and body data. Resolve an addressless upload through the system-name endpoint only when local data are insufficient. Fetch `GET /api/dump/<SystemAddress>` and extract every resolvable landable body from that response.

Read planet type from `subType` and location count from `signals.signals["$PlanetaryMiningLocation_Name;"]`. A present integer count, including zero, is valid only with a valid planet type. Treat the count and planet type as part of the same metadata result.

Read system coordinates from `system.coords`. Read `subType`, location count, `gravity`, `surfaceTemperature`, `volcanismType`, and `radius` from the same body response. Store coordinates in light years, gravity in g, temperature in kelvin, and convert radius from kilometres to metres.

Treat incomplete, malformed, or failed responses as unsuccessful results. Preserve a previous complete result. Do not map a missing value to zero. Persist canonical system coordinates, physical body fields, and `spansh_checked_at` only from a complete extraction.
