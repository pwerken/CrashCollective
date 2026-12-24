# System architecture

This document records the architecture decisions and the boundaries they establish.

## Decisions

- Build one deployable CakePHP application for the website, browser API, RhinoSpotter API, and queue worker. Do not introduce separate application services without a new architecture decision.
- Build the SPA with Vue 3 and TypeScript, using Vite to produce assets served by the CakePHP deployment.
- Use one relational database for application records and durable queue jobs. SQLite is the default. MySQL and PostgreSQL remain supported targets. Manage schema changes through migrations, avoid engine-specific behavior, and test all supported engines.
- Keep persistent data outside the replaceable application deployment.

## Application responsibilities

The application owns account and identity data, crash membership and permissions, plugin access keys, source deposits, per-crash deposit copies, location commodity records, and the website/API behavior described in the [functional requirements](../requirements/README.md).

The plugin API and website use the same authorization and domain rules. Protocol and HTTP details are documented with their [controllers](../../src/Controller/README.md).

## Deployment boundary

The deployment may replace application processes and images without replacing database or other durable data. See the [operations documentation](../operations/README.md) for the container, process, configuration, persistence, and backup boundaries.

Code ownership and source-folder responsibilities are documented beside the application code in [src/README.md](../../src/README.md). The [logical model](../../src/Model/README.md) is documented with the model layer.
