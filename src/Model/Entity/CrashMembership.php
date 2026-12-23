<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Entity;

/**
 * Represents an account's role and join time in one crash.
 *
 * Role transitions and ownership constraints belong to crash workflows.
 *
 * @property int $crash_id
 * @property int $account_id
 * @property string $role
 * @property \Cake\Chronos\Chronos $created_at
 * @property \App\Model\Entity\Account|null $account
 */
class CrashMembership extends Entity
{
    /**
     * @var array<string, bool>
     */
    protected array $_accessible = [
        '*' => false,
        'crash_id' => true,
        'account_id' => true,
        'role' => true,
    ];
}
