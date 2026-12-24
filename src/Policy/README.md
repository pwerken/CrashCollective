# Authorization policies

This folder contains CakePHP Authorization policies for loaded resources.

Policies answer whether an identified actor may perform an operation. They do not parse requests, coordinate transactions, or provide collection filtering. Tables and services must keep unauthorized rows out of the result before a controller loads a resource.

Every controller action must authorize a resource or explicitly skip authorization when the operation is intentionally public or scoped to the authenticated account.

