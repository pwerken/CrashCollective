# Design documentation

This index groups the design documents by topic. The requirements remain the source of confirmed product behavior.

## 1 Open design issues

- The [REST API design](../src/Controller/Api/V1/README.md) describes system search as limited to bookmarks, but also includes bodies associated with accessible location records. The [location design](design/browsing-location-design.md) allows commodity records before deposits exist.

## 2 Architecture and data

- [System and deployment architecture](design/architecture.md)
- [Application code map](../src/README.md)
- [Logical data model](../src/Model/README.md)
- [Website design](design/website-design.md)

## 3 Accounts and crashes

- [External integrations and Frontier PKCE](../src/Model/Integration/README.md)
- [Account, crash, and bookmark workflows](../src/Model/Service/README.md)

## 4 API design and plugin compatibility

- [Browser REST API design](../src/Controller/Api/V1/README.md)
- [Controller and RhinoSpotter submit design](../src/Controller/README.md)

## 5 Bookmarks and location commodities

- [Bookmark browsing and location commodities](design/browsing-location-design.md)
