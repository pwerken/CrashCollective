---
name: "cakephp-architecture"
description: "CakePHP 5 application architecture ownership boundaries."
applyTo: "**/*.php"
---


# Architecture

## Framework semantics

CakePHP applications compose `Application` bootstrap, middleware, routing, controllers/components, Tables/Entities/behaviors, events, commands, and plugins.

## Required behavior

- Keep HTTP orchestration in controllers.
- Keep persistence and query configuration on Tables; record state on Entities.
- Prefer existing CakePHP extension points (behaviors, components, middleware, events) before new layers.
- Do not recommend plugin APIs unless Composer metadata shows they are present.

## Decision rules

1. Identify the lifecycle that owns the concern (HTTP vs persistence vs CLI).
2. Prefer the narrowest framework extension point that fits.
3. Only then introduce a project service or package.

## Anti-patterns

- Fat controllers and fat tables
- Framework-replacement abstractions
- Premature service layers

## Review checklist

- [ ] Lifecycle ownership clear
- [ ] Table/Entity boundary respected
- [ ] No absent plugin APIs recommended

<!-- Derived from chrisshick/cakephp-agent v0.9.0. Source: https://github.com/chrisShick/cakephp-agent. License: MIT; see ../THIRD_PARTY_NOTICES.md. -->
