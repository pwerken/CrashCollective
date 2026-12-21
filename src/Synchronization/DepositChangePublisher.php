<?php
declare(strict_types=1);

namespace App\Synchronization;

/**
 * Publishes upload, removal, and access changes to plugin feed events.
 *
 * The publisher owns upsert and tombstone event creation. Feed paging and
 * compaction stay in separate feed responsibilities.
 */
final class DepositChangePublisher
{
}
