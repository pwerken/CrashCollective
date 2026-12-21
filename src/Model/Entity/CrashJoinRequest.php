<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Entity;

/**
 * Represents a player's join attempt and its moderation result.
 *
 * Transactional membership creation and approval decisions stay in the crash
 * join workflow.
 */
class CrashJoinRequest extends Entity
{
}
