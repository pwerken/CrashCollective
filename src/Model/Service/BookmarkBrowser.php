<?php
declare(strict_types=1);

namespace App\Model\Service;

/**
 * Finds bookmarks that the current account may browse.
 *
 * The browser owns filter composition, grouping, cursor paging, and access
 * scope. It does not mutate source or crash bookmarks.
 */
final class BookmarkBrowser
{
}
