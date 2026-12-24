# Queue integration

This folder contains CakePHP Queue task adapters. Queue storage and worker process lifecycle belong to `dereuromark/cakephp-queue`.

Tasks read the plugin payload, obtain application services through the container, and report job progress. They do not own persistence or provider protocols. The one application task, `SpanshSystemTask`, delegates to `SpanshJobWorker` and uses zero automatic retries.

Model code creates one job for each accepted pending ID and version through `SpanshJobQueue`. Provider and database failures remain terminal. A completed run with unresolved identities or incomplete metadata reports an `incomplete` result.

Startup recovery uses the Queue plugin reset API for an unfinished fetched job. The matching pending claim is then cleared and the same pending version is queued through the normal service method.

Store queued jobs in the configured relational database. Do not add a separate queue service.

Queue status is an administrator operation surface. Normal account APIs shall not expose job IDs, queue references, worker state, or queue payloads. Accounts receive only their pending-upload status.

The deployment starts the worker with `bin/cake queue run` and supervises its process. Process management remains in the [operations documentation](../../docs/operations.md).

