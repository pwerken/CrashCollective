---
name: "cakephp-controllers"
description: "CakePHP 5 controller and HTTP orchestration guidance."
applyTo: "**/Controller/**/*.php"
---


# Controllers

## Framework semantics

Controllers coordinate request/response flow, interact with components, and delegate persistence to Tables.

## Required behavior

- Keep actions focused on HTTP/application flow.
- Use request/response objects correctly.
- Avoid substantial persistence/domain logic in controllers.
- Prefer components for reusable controller-level concerns when appropriate.
- Keep request-envelope and unsupported-field checks in controllers. Let Table validation own persisted field shape, format, and length rules.
- Translate entity validation errors into field-specific response errors. Do not replace them with one generic error when the entity exposes field errors.
- Use CakePHP action injection for reusable workflow services. Do not construct those services with `new`.

## Anti-patterns

- Persistence concern in controller
- Fat controller
- Inventing FormRequest-style classes (not Laravel)

## Review checklist

- [ ] Action is orchestration, not a Table replacement
- [ ] Validation/rules live on the model layer where appropriate
- [ ] The action uses installed Authentication and Authorization components when it handles identity or policy
- [ ] Reusable workflow dependencies are injected

<!-- Derived from chrisshick/cakephp-agent v0.9.0. Source: https://github.com/chrisShick/cakephp-agent. License: MIT; see ../THIRD_PARTY_NOTICES.md. -->
