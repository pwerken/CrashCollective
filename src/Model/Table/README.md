# Tables

This folder contains CakePHP Table classes.

Tables own associations, validation, ORM queries, application rules, and persistence callbacks for their record type. Collection authorization is enforced in query methods so unauthorized rows are not loaded.

Transactions that span workflows or multiple entry points belong in a model service. Controllers and entities do not issue ORM queries. The logical schema and relationships are documented in the parent [Model README](../README.md).

Add a custom finder when query semantics are reusable and belong to one Table. Do not wrap a Table in a repository by default.

