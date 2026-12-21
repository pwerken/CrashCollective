<?php
declare(strict_types=1);

namespace App\Synchronization;

/**
 * Compacts superseded active plugin feed events.
 *
 * The retainer preserves required tombstones and delayed-cursor correctness.
 * It does not create new domain changes or paginate a response.
 */
final class PluginFeedRetainer
{
}
