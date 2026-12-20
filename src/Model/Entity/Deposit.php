<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Entity;

/**
 * @property int $id
 * @property string $deposit_type
 * @property int|null $account_id
 * @property int|null $crash_id
 * @property int|null $plugin_deposit_id
 * @property int $body_record_id
 * @property int $location_key
 * @property string $attribution
 * @property float|null $latitude
 * @property float|null $longitude
 * @property float|null $heading
 * @property int|null $planet_radius
 * @property string|null $commodity
 * @property int|null $rigs
 * @property string|null $amount
 * @property string|null $density
 * @property string|null $terrain
 * @property bool|null $depleted
 * @property \Cake\Chronos\Chronos|null $depleted_at
 * @property \Cake\Chronos\Chronos|null $mined_again_at
 * @property \Cake\Chronos\Chronos|null $marked_at
 * @property \Cake\Chronos\Chronos|null $source_updated_at
 * @property \Cake\Chronos\Chronos $received_at
 * @property string|null $payload_snapshot
 * @property \Cake\Chronos\Chronos|null $removed_at
 * @property \Cake\Chronos\Chronos $created_at
 */
class Deposit extends Entity
{
    /**
     * @var array<string, bool>
     */
    protected array $_accessible = [
        '*' => true,
        'id' => false,
    ];
}
