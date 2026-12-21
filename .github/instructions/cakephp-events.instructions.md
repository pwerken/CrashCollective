---
name: "cakephp-events"
description: "CakePHP event system ownership."
applyTo: "**/*.php"
---


# Events

## Framework semantics

CakePHP has application events, controller callbacks, ORM/table callbacks, listeners, and plugin-emitted events. Similarly named events are not interchangeable ownership boundaries.

## Required behavior

- Choose listeners based on the lifecycle that owns the concern.
- Prefer explicit listener classes for substantial behavior over anonymous closures.
- Do not move persistence invariants solely into HTTP-layer events.

## Anti-patterns

- Event-chain obscurity
- Callback side-effect explosion