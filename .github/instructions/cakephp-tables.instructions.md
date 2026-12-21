---
name: "cakephp-tables"
description: "CakePHP Table responsibilities and lifecycle."
applyTo: "**/Model/Table/**/*.php"
---


# Tables

## Framework semantics

Tables are the primary persistence/query interface. Configure associations, validation, application rules, finders, and behaviors in `initialize()` / `buildRules()` / `validation*` methods.

## Required behavior

- Put repository/query access on Tables, not Entities.
- Use `buildRules()` for stateful invariants.
- Prefer behaviors for reusable cross-table persistence features.
- Obtain tables via locator/`fetchTable` conventions used by the project.

## Anti-patterns

- Fat table
- HTTP concerns in model
- Repository-over-table by default

## Review checklist

- [ ] Associations and rules configured on Table
- [ ] Callbacks used for side effects, not as a substitute for RulesChecker when rules fit