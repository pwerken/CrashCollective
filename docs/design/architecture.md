# System architecture

This document records the architecture decisions and the boundaries they establish.

## Decisions

- Build one deployable CakePHP application for the website and HTTP APIs. Serve a single-page application and its browser-facing REST API from that deployment, alongside the RhinoSpotter-compatible API; separate services are not part of the initial design.
- Build the SPA with Vue 3 and TypeScript, using Vite to produce assets served by the CakePHP deployment.
- Serve the SPA from `/`, its same-origin REST API under `/api/v1`, and keep the RhinoSpotter-compatible endpoint at `/submit`. See the [browser API contract](../../src/Controller/Api/V1/README.md).
- Package and run the application in Docker.
- Include a background queue and worker in the initial deployment; the worker uses the same application codebase.
- Store queued jobs in the configured relational database with `dereuromark/cakephp-queue`, avoiding a separate queue service. Run `bin/cake queue run` in the web container under a process supervisor.
- Use `supervisord` to manage the web and queue-worker processes in the container.
- Run database migrations once at container startup before starting web/worker processes; abort startup and report an error if migrations fail.
- Queue one Spansh system-resolution task when an upload needs missing identity data; keep plugin uploads/sharing and account deletion synchronous.
- Use a relational database. SQLite is the initial/default database, stored on a host bind mount when deployed in Docker.
- Bind-mount a host data directory for the SQLite file and other persistent application data.
- Supply configuration parameters through environment variables; do not add a separate application configuration file initially. Keep the application image replaceable without losing database or other persistent state.
- Support SQLite as the default and MySQL and PostgreSQL as alternatives. Manage schema changes through migrations, avoid engine-specific SQL or behavior, and run integration tests against all three engines.
- Keep plugin-facing endpoints compatible with the existing RhinoSpotter request and response contract; implement them as part of the same application.
- Backups are operator-managed and stored outside the app container. Use SQLite's online backup facility or the native MySQL/PostgreSQL tools; the operator sets backup frequency and retention. Document and test restore procedures; the application does not schedule backups.

## Application responsibilities

The application owns account and identity data, crash membership and permissions, plugin access keys, source deposits, per-crash deposit copies, location commodity records, and the website/API behavior described in the [functional requirements](../requirements/README.md).

The plugin API and website should use the same authorization and domain rules. In particular, plugin authentication identifies the commander independently of display attribution, and crash membership determines which shared bookmarks are available to a player.

## Deployment boundary

The container must not be the only home for persistent data. The host bind mount holds the SQLite database and other durable data. Database credentials, external-service secrets, and the key-encryption secret are supplied through environment variables rather than committed to the repository.

Code ownership and source-folder responsibilities are documented beside the application code in [src/README.md](../../src/README.md). The [logical model](../../src/Model/README.md) is documented with the model layer.
