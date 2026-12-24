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

## Boundaries

Do not move domain workflow rules into controllers, entities, middleware, or frontend code. Do not add repository wrappers around one Table. Keep operations that share a transaction in one use-case operation.

Table classes own ORM associations, validation, queries, and model events. Entity classes represent records. Services coordinate cross-record workflows. Integration classes isolate external protocols.

## Temporary classes

Mark a placeholder directly in its class PHPDoc. State that it is temporary, name the future responsibility, define what remains outside its boundary, and identify the milestone that permits implementation.

Do not keep a placeholder inventory in this README. A placeholder shall not contain behavior, constructor dependencies, or framework wiring before implementation starts. Remove or merge it when CakePHP or an existing application class already owns the planned role.

Do not create placeholder wrappers for framework pagination, validation, response envelopes, CSRF, or ORM marshalling.

For project-wide architecture and deployment decisions, see [docs/design/architecture.md](../docs/design/architecture.md). For confirmed product behavior, see [docs/requirements.md](../docs/requirements.md).


