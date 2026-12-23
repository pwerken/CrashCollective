<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Entity;

/**
 * Represents one account's sharing setting in one crash.
 *
 * Eligibility evaluation and crash copy updates belong to sharing workflows.
 */
class CrashShareSetting extends Entity
{
    /**
     * @var array<string, bool>
     */
    protected array $_accessible = [
        '*' => false,
        'crash_id' => true,
        'account_id' => true,
        'share_everything' => true,
    ];
}
