# Model exceptions

This folder contains typed failures that callers must translate or handle.

Exceptions describe invalid workflow state, permission failures, invalid cursors, upload failures, or external provider failures. Controllers translate these exceptions into the correct HTTP status and problem response. Services must not replace typed failures with silent defaults.

Keep framework HTTP exceptions in the HTTP boundary. Keep provider wire-format details in the integration class, but expose a typed exception when the caller needs a stable failure category.

