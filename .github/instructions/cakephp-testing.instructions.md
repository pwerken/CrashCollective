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
- Choose test type by boundary: pure unit vs Table persistence vs HTTP integration.
- Do not impose Pest unless the project already uses it.

## Anti-patterns

- Tests that require production network services without isolation

<!-- Derived from chrisshick/cakephp-agent v0.9.0. Source: https://github.com/chrisShick/cakephp-agent. License: MIT; see ../THIRD_PARTY_NOTICES.md. -->
