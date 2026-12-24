# Error rendering

This folder customizes framework error presentation at the application boundary.

`ExceptionRenderer` translates the CSRF failure into the browser API problem response. Controller actions should throw or return normal framework errors and should not duplicate this rendering logic.

Domain exceptions belong in `Model/Exception`. External provider exceptions also belong there when callers need typed failure handling.

