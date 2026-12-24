# Model services

This folder contains application workflow coordinators. A service owns one product use case, its transaction boundary, and the collaboration between Tables, policies, integrations, and queue services.

Services do not parse HTTP requests or format HTTP responses. Controllers own those concerns. Services should not wrap a single Table without coordinating behavior.

## Account access

1. Use the Frontier integration to obtain a verified public-client identity.
2. Resolve or create the local account in `FrontierAccountService`.
3. Persist browser identity with CakePHP Authentication.
4. Use the plugin-key service for RhinoSpotter credential lifecycle.

Account deletion first verifies that the account owns no crash. It runs the deletion in one transaction and applies the retention and anonymization rules from the account requirements. It does not transfer ownership or delete crashes implicitly.

## Crash lifecycle

Crash creation persists the crash and owner membership together. Joining supports enabled codes and public discovery. Approval settings determine whether a request creates membership immediately or remains pending.

Membership and ownership services resolve the actor, apply role checks, persist the transition in one transaction, and reconcile plugin access. A duplicate membership is a conflict. One-use join codes are consumed when the request is created.

## Bookmark uploads and sharing

The upload service validates and orders an upload. A complete upload is stored as a source deposit and enters the same feed and sharing path. An incomplete identity upload is stored as a pending row and queues the Spansh system task.

The crash synchronizer finds the source owner's current crash memberships and creates or updates independent crash deposits. RhinoSpotter matching belongs to the matcher service. The access service publishes only records the account can currently access.

The bookmark browser composes authorized ORM queries for cursor pages of systems, bodies, locations, facets, and deposits. Keep authorization in the query path. Do not load an unfiltered collection and filter it in the UI. Pending source rows remain outside these queries until successful resolution promotes them.

Build filter controls from authorized aggregate queries over the current scope and other selected filters. Do not derive facets by loading complete bookmark pages. Each facet omits its own active filter so it can offer another compatible value.

Pending uploads are operational staging records. They remain outside bookmark browsing, sharing, matching, and plugin-feed publication until identity resolution promotes them to source deposits. A failed pending row is not automatically queued again.

A newer upload replaces the pending or failed row for the same account and plugin bookmark ID. Complete newer state removes the pending row. A normal account may remove a failed row but cannot create queue work or read job state. Administrator retry is the only website path that requeues a failed row.

When a source deposit already exists, a newer upload fills missing system address, body ID, and radius from that stable source identity. This keeps the update active instead of placing it in pending state. Each accepted pending version creates its own queue job. A worker claims only the pending row ID and version in its payload. A newer replacement clears the old claim and leaves the old job unable to change the latest state.

## Spansh resolution

Queue one Spansh job for each accepted pending version that needs missing identity data. Plugin uploads, sharing, and account deletion remain synchronous.

`SpanshJobQueue` creates or reuses the job for one pending row ID and version. `SpanshJobWorker` first checks persisted system and body data. It fetches one system dump only when local data cannot resolve the claimed version, then stores canonical data and promotes that version. One unresolved upload does not affect another pending version.

Protocol details remain in [Controller](../../Controller/README.md) and [Integration](../Integration/README.md). Observable behavior remains in [functional requirements](../../../docs/requirements/README.md).

