<?php
declare(strict_types=1);

namespace App\Model\Service;

/**
 * Resolves source and crash bookmarks visible through crash membership.
 *
 * The service owns overlap handling, access removals, and required re-upserts.
 * General browser filtering remains in the browsing boundary.
 */
final class CrashBookmarkAccessService
{
}
