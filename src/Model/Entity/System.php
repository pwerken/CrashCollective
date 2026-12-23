<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Entity;

class System extends Entity
{
    /**
     * @var array<string, bool>
     */
    protected array $_accessible = [
        '*' => false,
        'id' => false,
        'system_address' => true,
        'name' => true,
        'coordinate_x' => true,
        'coordinate_y' => true,
        'coordinate_z' => true,
        'spansh_checked_at' => true,
    ];
}
