<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Entity;

/**
 * @property int $id
 * @property string|null $email
 * @property string|null $password_hash
 * @property bool $attribution_enabled
 * @property string|null $commander_display_name
 * @property string|null $plugin_key_ciphertext
 * @property string|null $plugin_key_digest
 * @property \Cake\Chronos\Chronos|null $plugin_key_issued_at
 * @property int $plugin_feed_revision
 * @property \Cake\Chronos\Chronos $created_at
 * @property \Cake\Chronos\Chronos $updated_at
 * @property \App\Model\Entity\FrontierIdentity|null $frontier_identity
 */
class Account extends Entity
{
    /**
     * @var array<string, bool>
     */
    protected array $_accessible = [
        '*' => true,
        'id' => false,
        'plugin_key_ciphertext' => false,
        'plugin_key_digest' => false,
        'plugin_key_issued_at' => false,
        'frontier_identity' => false,
    ];

    /**
     * @var list<string>
     */
    protected array $_hidden = [
        'password_hash',
        'plugin_key_ciphertext',
        'plugin_key_digest',
        'plugin_feed_revision',
        'frontier_identity',
    ];
}
