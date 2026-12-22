<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Entity;

class CrashDepositSource extends Entity
{
    /**
     * @var array<string, bool>
     */
    protected array $_accessible = [
        '*' => false,
        'crash_id' => true,
        'source_deposit_id' => true,
        'crash_deposit_id' => true,
    ];
}
