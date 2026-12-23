<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Entity;

/**
 * Links one source bookmark to its crash copy.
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
    ];
}
