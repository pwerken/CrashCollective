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
    /**
     * @var array<string, bool>
     */
    protected array $_accessible = [
        '*' => false,
        'crash_id' => true,
        'account_id' => true,
        'join_method' => true,
        'join_token_id' => true,
        'status' => true,
        'requested_at' => true,
        'decided_at' => true,
        'decided_by' => true,
    ];
}
