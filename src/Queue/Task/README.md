# Queue tasks

This folder contains entry points for `dereuromark/cakephp-queue`.

A task validates only the plugin task boundary, obtains its application service through the container, and reports task progress. Payload semantics and job creation belong in `Model/Service`. Persistence and provider calls also stay outside tasks.

`SpanshSystemTask` is the only application queue task. It uses a pending row ID, pending version, and system identity. It has no automatic retries.

