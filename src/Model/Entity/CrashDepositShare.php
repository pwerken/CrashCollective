<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Entity;

/**
 * Links one source bookmark to the crash copy and rule that share it.
 */
class CrashDepositShare extends Entity
{
    /**
     * @var array<string, bool>
     */
    protected array $_accessible = [
        '*' => false,
        'source_deposit_id' => true,
        'crash_id' => true,
        'crash_deposit_id' => true,
        'share_include_rule_id' => true,
    ];
}
