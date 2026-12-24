# Operations

This folder records deployment and data-operation decisions. Application code ownership remains under `src/`.

## Container

Package the CakePHP application and built SPA assets in one Docker image. Run the web process and queue worker from the same application codebase.

Use `supervisord` to manage the web and queue-worker processes inside the container. The queue worker runs `bin/cake queue run`.

Run database migrations before the web or worker process starts. Abort startup and report an error if migration fails. Concurrent process starts must not run migrations concurrently.

## Persistence

Store the default SQLite database and other durable application data in a host bind mount. The container image and container filesystem are replaceable. The container must not be the only home for persistent data.

Keep the same logical persistence boundary for MySQL and PostgreSQL deployments. Database configuration may change by environment. Migrations must avoid engine-specific behavior.

## Configuration and secrets

Supply configuration through environment variables. Do not commit database credentials, external-service secrets, or the key-encryption secret.

The production environment shall provide the canonical application URL or explicitly enable trusted-proxy URL derivation. Local development may use `config/.env`. Production processes shall not depend on a development `.env` file.

## Backups

The operator owns backup frequency, retention, storage, and restore tests. Store backups outside the application container.

Use SQLite's online backup facility for SQLite. Use the native backup tools for MySQL and PostgreSQL. Document and test restore procedures for each supported engine. The application does not schedule backups.

## Source startup boundary

Startup classes under `src/Startup` own migration ordering and readiness checks in application code. Deployment files own the image, process supervisor, bind mount, restart policy, and container-level health checks.
