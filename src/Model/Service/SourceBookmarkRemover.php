<?php
declare(strict_types=1);

namespace App\Model\Service;

/**
 * Removes one account-owned source bookmark through the browser workflow.
 *
 * The service owns authorization and feed tombstone publication. Uploaded
 * values remain immutable, and crash copies remain available.
 */
final class SourceBookmarkRemover
{
}
