# Design documentation

This index groups the design documents by topic. The requirements remain the source of confirmed product behavior.

## 1 Open design issues

- The [browser API contract](../../src/Controller/Api/V1/README.md) defines bookmark query and response behavior. The [website design](website-design.md) defines bookmark browsing presentation.

## 2 Architecture and data

- [System and deployment architecture](architecture.md)
- [Application code map](../../src/README.md)
- [Logical data model](../../src/Model/README.md)
- [Website design](website-design.md)

## 3 Accounts and crashes

- [External integrations and Frontier PKCE](../../src/Model/Integration/README.md)
- [Account, crash, and bookmark workflows](../../src/Model/Service/README.md)

## 4 API design and plugin compatibility

- [Browser REST API design](../../src/Controller/Api/V1/README.md)
- [Controller and RhinoSpotter submit design](../../src/Controller/README.md)

## 5 Bookmark browsing

The browser API owns query and response behavior. The website design owns presentation and interaction behavior.
