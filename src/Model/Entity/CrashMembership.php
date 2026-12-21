<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Entity;

/**
 * Represents an account's role and join time in one crash.
 *
 * Role transitions and ownership constraints belong to crash workflows.
 */
class CrashMembership extends Entity
{
}
