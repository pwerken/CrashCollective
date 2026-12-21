---
name: "php-php"
description: "Modern PHP engineering guidance for CakePHP Agent consumers."
applyTo: "**/*.php"
---


# PHP

Target supported PHP versions with strict typing and clear boundaries.

## Required behavior

- Use `declare(strict_types=1);` in new PHP files.
- Prefer typed properties, parameters, and return types.
- Avoid suppressing type errors to “make it work.”

## Anti-patterns

- Mixing Laravel Eloquent / Artisan mental models into PHP application code.
- Untyped public APIs in new code.

<!-- Derived from chrisshick/cakephp-agent v0.9.0. Source: https://github.com/chrisShick/cakephp-agent. License: MIT; see ../THIRD_PARTY_NOTICES.md. -->
