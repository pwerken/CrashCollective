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
- Avoid unsafe raw SQL concatenation; prefer ORM expressions/bindings.
- Do not leak secrets in logs or serialized outputs.

## Anti-patterns

- Mass assignment overexposure
- Authorization only in UI
- Serialization overexposure