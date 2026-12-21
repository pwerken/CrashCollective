---
name: "cakephp-associations"
description: "CakePHP association configuration and loading implications."
applyTo: "**/Model/Table/**/*.php"
---


# Associations

## Framework semantics

Support `belongsTo`, `hasOne`, `hasMany`, `belongsToMany` with foreign/binding keys, strategies, and save options.

## Required behavior

- Configure associations on Tables with correct keys.
- Choose loading strategy consciously (`join` vs `select`).
- Understand cascading/dependent delete implications before enabling them.

## Anti-patterns

- Over-eager contain
- Incorrect foreign key assumptions

## Review checklist

- [ ] Keys and class names correct
- [ ] Loading strategy matches use case

<!-- Derived from chrisshick/cakephp-agent v0.9.0. Source: https://github.com/chrisShick/cakephp-agent. License: MIT; see ../THIRD_PARTY_NOTICES.md. -->
