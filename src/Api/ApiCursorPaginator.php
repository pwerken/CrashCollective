<?php
declare(strict_types=1);

namespace App\Api;

/**
 * Applies shared opaque cursor pagination rules to browser collections.
 *
 * The paginator owns limit validation and cursor boundaries. Resource queries
 * remain responsible for authorized and filtered results.
 */
final class ApiCursorPaginator
{
}
