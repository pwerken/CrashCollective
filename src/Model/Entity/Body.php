<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Entity;

/**
 * @property int $id
 * @property int $system_address
 * @property string $identity_key
 * @property int $body_id
 * @property string $body
 * @property string|null $planet_type
 * @property int|null $location_count
 * @property \Cake\Chronos\Chronos|null $spansh_checked_at
 * @property float|null $gravity
 * @property float|null $surface_temperature
 * @property string|null $volcanism
 * @property float $radius
 * @property \App\Model\Entity\System $system_record
 */
class Body extends Entity
{
    /**
     * @var array<string, bool>
     */
    protected array $_accessible = [
        '*' => false,
        'id' => false,
        'system_address' => true,
        'identity_key' => true,
        'body_id' => true,
        'body' => true,
        'planet_type' => true,
        'location_count' => true,
        'spansh_checked_at' => true,
        'gravity' => true,
        'surface_temperature' => true,
        'volcanism' => true,
        'radius' => true,
        'system_record' => true,
    ];

    /**
     * Check whether Spansh returned complete scouting data for this body.
     *
     * @return bool
     */
    public function hasCompleteSpanshData(): bool
    {
        return $this->planet_type !== null
            && $this->location_count !== null
            && $this->gravity !== null
            && $this->surface_temperature !== null;
    }
}
