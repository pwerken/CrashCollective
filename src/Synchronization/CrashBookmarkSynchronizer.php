<?php
declare(strict_types=1);

namespace App\Synchronization;

/**
 * Synchronizes eligible source deposits into independent crash copies.
 *
 * The synchronizer owns matching, update-order, attribution, and feed side
 * effects for one affected crash. It does not manage membership or rules.
 */
final class CrashBookmarkSynchronizer
{
}
