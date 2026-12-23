# System architecture

This document records the architecture decisions and the boundaries they establish.

## Decisions

- Build one deployable CakePHP application for the website and HTTP APIs. Serve a single-page application and its browser-facing REST API from that deployment, alongside the RhinoSpotter-compatible API; separate services are not part of the initial design.
- Build the SPA with Vue 3 and TypeScript, using Vite to produce assets served by the CakePHP deployment.
- Serve the SPA from `/`, its same-origin REST API under `/api/v1`, and keep the RhinoSpotter-compatible endpoint at `/submit`. See [rest-api-design.md](rest-api-design.md) for the browser API contract.
- Package and run the application in Docker.
- Include a background queue and worker in the initial deployment; the worker uses the same application codebase.
- Store queued jobs in the configured relational database with `dereuromark/cakephp-queue`, avoiding a separate queue service. Run `bin/cake queue run` in the web container under a process supervisor.
- Use `supervisord` to manage the web and queue-worker processes in the container.
- Run database migrations once at container startup before starting web/worker processes; abort startup and report an error if migrations fail.
- Queue only explicit Spansh lookups and pending upload identity resolution initially; keep plugin uploads/sharing and account deletion synchronous.
- Use a relational database. SQLite is the initial/default database, stored on a host bind mount when deployed in Docker.
- Bind-mount a host data directory for the SQLite file and other persistent application data.
- Supply configuration parameters through environment variables; do not add a separate application configuration file initially. Keep the application image replaceable without losing database or other persistent state.
- Support SQLite as the default and MySQL and PostgreSQL as alternatives. Manage schema changes through migrations, avoid engine-specific SQL or behavior, and run integration tests against all three engines.
- Keep plugin-facing endpoints compatible with the existing RhinoSpotter request and response contract; implement them as part of the same application.
- Treat Frontier OAuth and Spansh lookups as external integrations, not as dependencies for ordinary website or bookmark operations.
- Backups are operator-managed and stored outside the app container. Use SQLite's online backup facility or the native MySQL/PostgreSQL tools; the operator sets backup frequency and retention. Document and test restore procedures; the application does not schedule backups.
- Encrypt stored plugin access-key values so the account owner can view the current key. Use a keyed digest for authentication lookup. Never log plaintext keys, passwords, or full uploaded bookmark payloads unnecessarily.
- Validate API inputs and enforce object-level authorization in every website and plugin API operation. Public crash discovery does not grant bookmark or commodity access.
- Use CakePHP Authentication middleware for browser session identity. Keep Frontier OAuth exchange and RhinoSpotter access-key authentication as application integrations.
- Use CakePHP Authorization policies for repeatable object permission decisions. Keep collection access restrictions in ORM queries so unauthorized rows are never loaded.
- Use transactions for plugin-key issue and revocation, membership changes, ownership transfer, join-token consumption, and account deletion. A transaction must not expose a partial lifecycle change.

## Application responsibilities

The application owns account and identity data, crash membership and permissions, plugin access keys, source deposits, per-crash deposit copies, location commodity records, and the website/API behavior described in [requirements.md](../requirements.md).

The plugin API and website should use the same authorization and domain rules. In particular, plugin authentication identifies the commander independently of display attribution, and crash membership determines which shared bookmarks are available to a player.

## Code organization

Use CakePHP conventions first. Do not add application classes for behavior that CakePHP provides through controllers, ORM tables and entities, middleware, validation, request and response handling, or migrations.

Use CakePHP's MVC structure for application code:

- Controllers under `App\Controller` own HTTP translation for one resource or route boundary. They read request data, call model services, and translate the result to a response. They do not own synchronization, membership, sharing, or key lifecycle rules.
- Table classes own persistence queries, ORM associations, validation, and model events. They do not decide access policy or coordinate product workflows.
- Entity classes represent persisted data. They contain no workflow orchestration and no external integration access.
- Model service classes under `App\Model\Service` coordinate one product workflow. They own transaction boundaries and call tables, policies, and integrations.
- Policy classes under `App\Policy` decide authorization for request resources. They do not read requests, coordinate transactions, or replace collection filters.
- Model integration classes under `App\Model\Integration` isolate external provider protocols. Keep Frontier exchange details inside its integration boundary.
- Startup classes prepare or verify process requirements. They do not contain domain workflows.
- Vue components remain the browser view layer. CakePHP view classes remain limited to application bootstrap and Ajax rendering that the SPA or framework requires.

Pending legacy uploads are operational staging records. They remain outside bookmark browsing, sharing, matching, and plugin-feed publication until identity resolution promotes them to source deposits. Failed pending rows require explicit player action before another job is queued.

Keep code that shares a transaction in one use-case operation. Do not split one lifecycle decision across controllers or model events.

The milestones create responsibilities in these namespaces:

| Namespace | Responsibility | First planned milestones |
| --- | --- | --- |
| `App\Controller` | HTTP resource boundaries and request or response translation | 1 and 4-6 |
| `App\Model\Entity` | Persisted domain records | 1-6 |
| `App\Model\Table` | CakePHP ORM persistence and queries | 1-6 |
| `App\Model\Service` | Transactions and workflows for synchronization, browsing, crashes, and accounts | 1-6 |
| `App\Policy` | CakePHP Authorization resource policies | 6 |
| `App\Model\Integration` | External provider protocols and response mapping | 5 and 7 |
| `App\Security` | Cryptographic and credential operations | 1 and 5 |
| `App\Startup` | Container and migration startup coordination | 1 and 11 |

Domain model classes under `App\Model` follow the table names and relationships in [data-model.md](data-model.md).

### Placeholder classes

A placeholder class reserves a role before its milestone starts. Its class documentation shall state what the class owns and what stays outside its boundary. A placeholder shall not contain methods, constructor dependencies, framework wiring, or behavior until its milestone starts.

Do not use a placeholder class from production code until its behavior, tests, and required dependencies are part of the current milestone. Remove or merge a placeholder when design work shows that the framework or an existing class already owns its role.

Use CakePHP framework services for pagination, request validation, response envelopes, CSRF, and ORM marshalling. Do not add placeholder wrappers around those services.

Deployment files, migrations, API contract files, Vue components, and test fixtures are not represented by PHP placeholder classes. Keep those concerns in their project-native locations.

## Deployment boundary

The container must not be the only home for persistent data. The host bind mount holds the SQLite database and other durable data. Database credentials, external-service secrets, and the key-encryption secret are supplied through environment variables rather than committed to the repository.
