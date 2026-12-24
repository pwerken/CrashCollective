<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Entity;

/**
 * @property int $id
 * @property string $frontier_subject
 * @property string|null $commander_display_name
 * @property string|null $plugin_key_ciphertext
 * @property string|null $plugin_key_digest
 * @property \Cake\Chronos\Chronos|null $plugin_key_issued_at
 * @property int $plugin_feed_revision
 * @property int $plugin_seen_revision
 * @property bool $plugin_downloads_enabled
 * @property bool $is_admin
 * @property \Cake\Chronos\Chronos $created_at
 * @property \Cake\Chronos\Chronos $updated_at
 */
class Account extends Entity
{
    /**
     * @var array<string, bool>
     */
    protected array $_accessible = [
        '*' => true,
        'id' => false,
        'frontier_subject' => false,
        'plugin_key_ciphertext' => false,
        'plugin_key_digest' => false,
        'plugin_key_issued_at' => false,
        'is_admin' => false,
    ];

    /**
     * @var list<string>
     */
    protected array $_hidden = [
        'frontier_subject',
        'plugin_key_ciphertext',
        'plugin_key_digest',
        'plugin_feed_revision',
        'plugin_seen_revision',
    ];
}
