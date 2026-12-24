<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Entity;

class Material extends Entity
{
    protected array $_accessible = [
        '*' => false,
        'name' => true,
        'abbreviation' => true,
        'category' => true,
        'sort_order' => true,
    ];
}
