<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Entity;

/**
 * @property int $id
 * @property int $account_id
 * @property int $revision
 * @property int $deposit_id
 * @property string $change_type
 * @property string $payload_snapshot
 * @property \Cake\Chronos\Chronos $created_at
 */
class PluginFeedEvent extends Entity
{
    /**
     * @var array<string, bool>
     */
    protected array $_accessible = [
        '*' => true,
        'id' => false,
    ];
}
