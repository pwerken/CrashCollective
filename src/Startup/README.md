# Startup coordination

This folder prepares the application before web and worker processes accept work.

Startup classes own migration ordering, production configuration validation, and recovery work that must finish before process supervision reports readiness. They propagate failures. Deployment files still own image assembly and process supervision.

Run migrations once before the web and worker processes start. Abort startup when a migration fails. The application shall not report readiness before startup coordination completes.

Do not place normal request workflows in startup code. Call model services only for explicit startup reconciliation work.

Container startup order and process supervision are documented in [operations](../../docs/operations/README.md).

