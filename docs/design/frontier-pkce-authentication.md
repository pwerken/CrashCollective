# Frontier public-client PKCE authentication

## 1 Purpose

This document describes the Frontier Developments OAuth 2.0 authorization-code flow with PKCE S256 for a public client. It does not require a client secret.

## 2 Required registration

The client operator shall register the callback URL with Frontier. The callback URL sent in the authorization request and token request shall exactly match the registered URL.

The Frontier public client shall have:

- A client ID issued by Frontier.
- A registered callback URL.
- PKCE support enabled.

The client does not require or use a client secret.

## 3 Endpoints

```text
Authorization: https://auth.frontierstore.net/auth
Token:         https://auth.frontierstore.net/token
Identity:      https://auth.frontierstore.net/decode
```

## 4 Authorization request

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

## 5 Callback validation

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

## 6 Token exchange

The client sends a form-encoded `POST` request to Frontier's token endpoint. The request contains:

- `grant_type=authorization_code`
- `code`
- `redirect_uri`
- `client_id`
- `code_verifier`

The request does not contain `client_secret`.

Frontier shall return an `access_token`. It may also return a refresh token. Store tokens only when the client needs a later authorized request. Protect them as credentials.

The client shall handle standard OAuth error responses. It shall not log authorization codes or tokens.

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

The `auth` scope may return account identity information. CrashCollective shall use only `usr.customer_id`. The integration shall ignore all other personal provider claims and retain access tokens only while the current sign-in exchange requires them.

## 8 Security properties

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

## 9 Rejected alternatives

- A client-secret flow is rejected because a public client cannot keep the secret confidential.
- Plain PKCE is rejected because Frontier supports the stronger S256 method.
- Email-based identity matching is rejected because `usr.customer_id` is the stable Frontier subject.
- The `capi` scope shall not be requested unless Companion API access is required.
