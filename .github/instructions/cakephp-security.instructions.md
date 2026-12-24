---
name: "cakephp-security"
description: "CakePHP-focused security review guidance."
applyTo: "**/*.php"
---


# Security

## Required behavior

- Keep Entity mass assignment tight.
- Enforce authorization on the server; never only in the UI.
- Distinguish authentication (identity) from authorization (permission).
- Use the installed Authentication component for controller identity reads, persistence, and logout. Do not call the authentication service directly from controllers.
- Keep `requireAuthorizationCheck` enabled. Every controller action shall authorize a resource or explicitly call `skipAuthorization()` for an intentional public or self-scoped action.
- Use Authorization policies for repeatable role and visibility decisions. Keep transaction-specific state invariants in the workflow service.
- Avoid unsafe raw SQL concatenation; prefer ORM expressions/bindings.
- Do not leak secrets in logs or serialized outputs.

## Anti-patterns

- Mass assignment overexposure
- Authorization only in UI
- Serialization overexposure
- Manual session identity persistence in controllers
- Globally disabling authorization checks

<!-- Derived from chrisshick/cakephp-agent v0.9.0. Source: https://github.com/chrisShick/cakephp-agent. License: MIT; see ../THIRD_PARTY_NOTICES.md. -->
