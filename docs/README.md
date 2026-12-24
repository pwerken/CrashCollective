# Project overview

CrashCollective is a website and API for Elite Dangerous players to manage and share bookmarks from the EDRhinoSpotter EDMC plugin.

## Implementation

Design and delivery planning are complete. Implementation is in progress. Track the current target and completed checks in the [implementation plan](implementation-plan.md).

### Framework use

- Do not implement behavior that the framework already provides. Use framework conventions and APIs for entity creation, marshalling, persistence, transactions, validation, and request or response handling. Add custom code only when the product requires behavior that the framework does not provide or the framework behavior is not safe for the product.

### Framework review

Before a change is complete, check the installed CakePHP version and plugins. Confirm that the code uses an existing framework extension point before adding a custom replacement.

- Use the Authentication and Authorization components for browser identity and policy checks.
- Keep authorization enforcement enabled. Every action shall authorize a resource or explicitly skip authorization for an intentional public or account-self-scoped operation.
- Let Table validation own persisted field rules. Let controllers own request envelopes, HTTP translation, and field-specific error responses.
- Inject reusable services into controller actions and commands through the CakePHP container.
- Keep ORM access on Tables. Do not add repository wrappers by default.
- Use CakePHP fixtures for stable shared test data.
- Run `composer check` for PHP tests, coding standards, Vue checks, and the production frontend build.
- Run a read-only CakePHP architecture review after major framework or plugin upgrades and after new cross-cutting controller, identity, authorization, validation, or test-data patterns.

## Documentation

- [Functional requirements](requirements/README.md)
- [Glossary](glossary.md)
- [Design documentation](design/README.md)
- [Implementation plan](implementation-plan.md)
