<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Entity;

/**
 * @property int $id
 * @property string $identity_key
 * @property int|null $system_address
 * @property string $system
 * @property int|null $body_id
 * @property string $body
 * @property string|null $planet_type
 * @property int|null $location_count
 * @property \Cake\Chronos\Chronos|null $spansh_checked_at
 */
class Body extends Entity
{
    /**
     * @var array<string, bool>
     */
    protected array $_accessible = [
        '*' => false,
        'id' => false,
        'identity_key' => true,
        'system_address' => true,
        'system' => true,
        'body_id' => true,
        'body' => true,
        'planet_type' => true,
        'location_count' => true,
        'spansh_checked_at' => true,
    ];
}
