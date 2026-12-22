# Frontier public-client PKCE authentication

## 1 Purpose

This document describes the Frontier Developments OAuth 2.0 authorization-code flow with PKCE S256 for a public client. It can guide any application that must sign in a user without a client secret.

In CrashCollective, the CakePHP server performs the protocol exchange. A native or browser-only client can use the same Frontier parameters if it protects the verifier and handles the callback in its own environment.

## 2 Ownership

CrashCollective uses these boundaries:

- `FrontierController` owns redirect and callback translation.
- `FrontierOAuthProvider` owns the Frontier protocol exchange.
- `FrontierIdentityLinker` owns account selection and identity persistence.
- `AccountSessionManager` owns the CrashCollective session.
- CakePHP Tables and Entities own persisted identity data.

The Vue application starts sign-in by navigating to `/auth/frontier`. It does not call Frontier endpoints directly. This is a CrashCollective implementation choice, not a Frontier protocol requirement.

## 3 Configuration

CrashCollective requires these local settings:

- `APP_FULL_BASE_URL`
- `FRONTIER_CLIENT_ID`
- `SECURITY_SALT`

The callback URL is derived from the application base URL:

```text
<APP_FULL_BASE_URL>/auth/frontier/callback
```

Register the selected callback URL with Frontier. The URL must exactly match the value sent in each request. The client registration must support the public PKCE flow and must not require a client secret.

The Frontier endpoints have project defaults:

```text
Authorization: https://auth.frontierstore.net/auth
Token:         https://auth.frontierstore.net/token
Identity:      https://auth.frontierstore.net/decode
```

For another client, derive the callback URL from that application's registered redirect URI.

## 4 Authorization request

The client starts sign-in through a route or action that can open the authorization URL. CrashCollective uses `GET /auth/frontier`.

Generate:

- A cryptographically random `state`.
- A 32-byte cryptographically random value.
- A PKCE `code_verifier` by Base64URL encoding those 32 bytes without padding.

The verifier is 43 URL-safe characters. A server-side client shall store the verifier and state in the browser session. A native or browser-only client shall store them in protected client state for the duration of the flow. Do not expose the verifier in URLs, logs, or page data.

The server calculates the challenge as:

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

The `capi` scope is not requested because CrashCollective sign-in does not use the Companion API.

## 5 Callback validation

Frontier redirects the browser to `/auth/frontier/callback`.

The controller accepts a provider error response and returns a client-safe problem response. It does not expose provider error details in the browser response.

For a successful callback, the controller:

1. Reads `code` and `state`.
2. Reads the expected state and verifier from the current session.
3. Removes the stored state and verifier immediately.
4. Requires an exact `state` match with a constant-time comparison.
5. Requires the authorization code and verifier to be present.
6. Rejects the request if callback data is invalid or expired.

This `state` check protects the login CSRF boundary. PKCE protects the authorization code.

## 6 Token exchange

The client sends a form-encoded `POST` request to Frontier's token endpoint. The request contains:

- `grant_type=authorization_code`
- `code`
- `redirect_uri`
- `client_id`
- `code_verifier`

The request does not contain `client_secret`.

Frontier must return an `access_token`. The application does not store refresh tokens or access tokens. It uses the short-lived access token only to request the decoded identity.

The client shall handle standard OAuth error responses. CrashCollective logs a safe status and OAuth error detail, and returns a generic `502` problem response to its browser. No client shall log authorization codes or tokens.

## 7 Identity request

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

The auth scope returns account identity information, including `usr.email` when Frontier supplies it. Each application shall limit collection and storage of this personal data to what its consent and product flow require.

For CrashCollective, `usr.email` is used only when the subject has no linked local account. It is evidence for first-account creation. CrashCollective does not store that email and does not use it to find or merge an existing account.

## 8 CrashCollective account and session result

The identity linker handles these cases:

- If `usr.customer_id` is already linked, sign in to that linked account.
- If it is new and a non-empty email is present, create a new account and link the subject.
- If it is new and no email is present, reject the sign-in.
- Never merge accounts by email.
- Never replace an existing identity link automatically.

After the identity is linked, the session manager rotates the CakePHP session ID and stores the local account ID. The Frontier access token and refresh token are not stored in the application session.

## 9 Security properties

The Frontier flow requires:

- HTTPS for a deployed callback URL.
- Exact callback URL registration with Frontier and exact matching in requests.
- Cryptographically random state and verifier values.
- Session-bound state and verifier values.
- Single-use callback state.
- PKCE S256, not plain PKCE.
- Server-side authorization-code exchange.
- No client secret in source, browser code, or environment configuration for a public client.
- No storage of Frontier access tokens or refresh tokens.
- No logging of authorization codes, verifier values, access tokens, or refresh tokens.
- Expiry and issuer validation for decoded identity data.

## 10 Rejected alternatives

- A client-secret flow is rejected because the client is public and the secret cannot be protected in every deployment of this project.
- Browser-side token exchange is rejected because the Frontier callback and identity workflow belong to the server.
- Email-based account linking is rejected because email is not a stable Frontier identity.
- `capi` scope is rejected because CrashCollective only needs account identity for sign-in.
