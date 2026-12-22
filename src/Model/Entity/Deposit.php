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
 * @property int $location
 * @property string $commander
 * @property float|null $latitude
 * @property float|null $longitude
 * @property float|null $heading
 * @property float|null $planet_radius
 * @property string|null $material
 * @property int|null $rigs
 * @property string|null $amount
 * @property string|null $density
 * @property string|null $terrain
 * @property bool|null $depleted
 * @property \Cake\Chronos\Chronos|null $depleted_at
 * @property \Cake\Chronos\Chronos|null $mined_again_at
 * @property \Cake\Chronos\Chronos|null $marked_at
 * @property \Cake\Chronos\Chronos|null $updated_at
 * @property \Cake\Chronos\Chronos $received_at
 * @property string|null $payload_snapshot
 * @property \Cake\Chronos\Chronos $created_at
 */
class Deposit extends Entity
{
    /**
     * @var array<string, bool>
     */
    protected array $_accessible = [
        '*' => false,
        'id' => false,
        'deposit_type' => true,
        'account_id' => true,
        'crash_id' => true,
        'plugin_deposit_id' => true,
        'body_record_id' => true,
        'location' => true,
        'commander' => true,
        'latitude' => true,
        'longitude' => true,
        'heading' => true,
        'planet_radius' => true,
        'material' => true,
        'rigs' => true,
        'amount' => true,
        'density' => true,
        'terrain' => true,
        'depleted' => true,
        'depleted_at' => true,
        'mined_again_at' => true,
        'marked_at' => true,
        'updated_at' => true,
        'received_at' => true,
        'payload_snapshot' => true,
        'created_at' => true,
    ];
}
