# Entities

This folder contains CakePHP entities for persisted and detached domain records.

Entities own field representation and small value-level behavior. They do not query the database, coordinate workflows, or access external providers. Keep mass assignment control in each entity.

Detached `System` and `Body` entities are the return type of Spansh extraction. The upload service may attach a detached `System` as `Body::system_record` before a Table persists the record.

