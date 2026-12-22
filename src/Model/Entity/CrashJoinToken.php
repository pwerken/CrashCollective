<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Entity;

/**
 * Represents the non-secret metadata for one crash join link or code.
 *
 * Token generation, validation, consumption, and revocation stay in the crash
 * join workflow.
 */
class CrashJoinToken extends Entity
{
    /**
     * @var array<string, bool>
     */
    protected array $_accessible = [
        '*' => false,
        'crash_id' => true,
        'token_type' => true,
        'token_digest' => true,
        'created_by' => true,
        'use_policy' => true,
        'expires_at' => true,
    ];
}
