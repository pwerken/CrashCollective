---
name: "cakephp-conventions"
description: "CakePHP 5 convention-first architecture guidance."
applyTo: "**/*.php"
---


# CakePHP conventions

Prefer CakePHP conventions and extension points before inventing framework replacements.

## Framework semantics

- Tables own query/persistence configuration; Entities own record state.
- Validation checks request/data shape; application rules check persistence-state invariants.
- Controllers orchestrate HTTP flow; keep substantial domain/persistence logic out of controllers.

## Required behavior

- Inspect `composer.json` / installed plugins before recommending plugin APIs.
- Follow existing project folder and naming conventions.
- Do not invent Laravel concepts (not Laravel: FormRequest, Eloquent, ServiceProvider, artisan, Blade, Gate).

## Anti-patterns

- Active Record Entities that query the database by default.
- Wrapping every Table in a repository without architectural value.
- Adding a service solely to shorten a controller.

## Review checklist

- [ ] Conventions inspected
- [ ] Plugin APIs only when present
- [ ] Table/Entity/validation/rules boundaries correct

<!-- Derived from chrisshick/cakephp-agent v0.9.0. Source: https://github.com/chrisShick/cakephp-agent. License: MIT; see ../THIRD_PARTY_NOTICES.md. -->
