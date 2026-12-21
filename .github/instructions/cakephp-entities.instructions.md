---
name: "cakephp-entities"
description: "CakePHP Entity responsibilities and mass assignment."
applyTo: "**/Model/Entity/**/*.php"
---


# Entities

## Framework semantics

Entities hold record state, accessibility, accessors/mutators, and virtual properties. They are not Active Record models by default.

## Required behavior

- Keep `_accessible` tight; patch with explicit fields when needed.
- Use accessors/virtual fields for derived values from loaded data.
- Do not issue queries from entities by default.

## Anti-patterns

- Active Record entity
- Mass assignment overexposure

## Review checklist

- [ ] Accessibility justified
- [ ] No hidden queries in accessors unless intentionally documented

<!-- Derived from chrisshick/cakephp-agent v0.9.0. Source: https://github.com/chrisShick/cakephp-agent. License: MIT; see ../THIRD_PARTY_NOTICES.md. -->
