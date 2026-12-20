<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Entity;

/**
 * @property int $id
 * @property int|null $system_address
 * @property string $system_name
 * @property int|null $body_id
 * @property string $name
 * @property \Cake\Chronos\Chronos $created_at
 * @property \Cake\Chronos\Chronos $updated_at
 */
class Body extends Entity
{
    /**
     * @var array<string, bool>
     */
    protected array $_accessible = [
        '*' => true,
        'id' => false,
    ];
}
