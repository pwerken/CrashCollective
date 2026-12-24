# Queue integration

This folder contains CakePHP Queue task adapters. Queue storage and worker process lifecycle belong to `dereuromark/cakephp-queue`.

Tasks read the plugin payload, obtain application services through the container, and report job progress. They do not own persistence or provider protocols. The one application task, `SpanshSystemTask`, delegates to `SpanshJobWorker` and uses zero automatic retries.

Model code creates and deduplicates jobs through `SpanshJobQueue`. Provider and database failures remain terminal. A completed run with unresolved identities or incomplete metadata reports an `incomplete` result.

