<?php
declare(strict_types=1);

namespace App\Startup;

/**
 * Serializes migration runs across concurrent application starts.
 *
 * The lock owns acquisition, renewal, release, and failure rules. Migration
 * execution remains in the startup migrator.
 */
final class MigrationLock
{
}
