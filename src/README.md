# Application code

The `src/` tree contains one CakePHP application for the website, browser API, RhinoSpotter API, CLI commands, and background tasks. The Vue application remains in `frontend/`.

Use CakePHP conventions before adding application abstractions:

- [Controller](Controller/README.md) classes own HTTP translation.
- [Model](Model/README.md) classes own persistence, domain workflows, and external integrations.
- [Policy](Policy/README.md) classes own resource authorization decisions.
- [Command](Command/README.md) classes own command-line input and output.
- [Queue](Queue/README.md) classes adapt queue jobs to application services.
- [Middleware](Middleware/README.md), [Error](Error/README.md), and [View](View/README.md) classes own request-pipeline and rendering concerns.
- [Security](Security/README.md) classes own cryptographic operations.
- [Startup](Startup/README.md) classes own process preparation.
- [Console](Console/README.md) classes own Composer installation hooks.

`Application.php` is the composition root. It loads plugins, configures middleware, and registers services for controllers, commands, tasks, and tests.

## Framework use

Do not implement behavior that CakePHP already provides. Use framework conventions and APIs for entity creation, marshalling, persistence, transactions, validation, and request or response handling.

Add custom code only when the product requires behavior that the framework does not provide or the framework behavior is not safe for the product. Check the installed CakePHP version and plugins before choosing an extension point.

## Boundaries

Do not move domain workflow rules into controllers, entities, middleware, or frontend code. Do not add repository wrappers around one Table. Keep operations that share a transaction in one use-case operation.

Table classes own ORM associations, validation, queries, and model events. Entity classes represent records. Services coordinate cross-record workflows. Integration classes isolate external protocols.

The browser API and RhinoSpotter API use the same domain rules. They differ only at the HTTP and protocol boundary. Plugin authentication identifies the account separately from display attribution.

Use the Authentication and Authorization components for browser identity and resource policy checks. Keep ORM access on Tables, validation on Tables, and reusable service injection in the CakePHP container. Do not add repository wrappers around one Table.

Keep code that shares a transaction in one use-case operation. A transaction must not expose a partial lifecycle change. Do not split one lifecycle decision across controllers or model events.

For project-wide architecture and deployment decisions, see [docs/design/architecture.md](../docs/design/architecture.md). For confirmed product behavior, see [functional requirements](../docs/requirements/README.md).


