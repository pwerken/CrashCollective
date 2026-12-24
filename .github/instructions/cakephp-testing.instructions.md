---
name: "cakephp-testing"
description: "CakePHP PHPUnit testing conventions."
applyTo: "**/tests/**/*.php"
---


# Testing

## Framework semantics

CakePHP testing is PHPUnit-oriented with Table tests, integration/controller tests, fixtures, and optional factories when present.

## Required behavior

- Prefer deterministic fixtures/data.
- Use CakePHP fixtures for stable shared database records. Keep scenario-specific records in focused helper methods.
- Choose test type by boundary: pure unit vs Table persistence vs HTTP integration.
- Do not impose Pest unless the project already uses it.

## Anti-patterns

- Tests that require production network services without isolation
- Repeated manual insert/delete setup for records shared by a test class

## Review checklist

- [ ] Stable records use fixtures or a shared fixture helper
- [ ] External providers use deterministic substitutes
- [ ] Tests verify framework safeguards, such as authorization enforcement and validation errors

<!-- Derived from chrisshick/cakephp-agent v0.9.0. Source: https://github.com/chrisShick/cakephp-agent. License: MIT; see ../THIRD_PARTY_NOTICES.md. -->
