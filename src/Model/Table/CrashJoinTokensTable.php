<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\Table;

/**
 * Provides ORM access to crash join token metadata.
 *
 * Secret generation, expiry checks, consumption, and revocation stay outside
 * this table.
 */
class CrashJoinTokensTable extends Table
{
}
