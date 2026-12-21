<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Entity;

/**
 * Represents the enabled join methods and approval rules for one crash.
 *
 * Token validation and request processing belong to the crash join workflow.
 */
class CrashJoinSetting extends Entity
{
}
