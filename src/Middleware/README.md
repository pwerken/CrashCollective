# Middleware

This folder contains concerns that must run across the HTTP request pipeline.

`HostHeaderMiddleware` validates the configured production host or derives a canonical URL from explicitly trusted proxy headers. It runs before controller dispatch.

Keep domain workflow, authorization policy, and response-resource mapping outside middleware. Use a component for reusable controller collaboration and a policy for resource permissions.

