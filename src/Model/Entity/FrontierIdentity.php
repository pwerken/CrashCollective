<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Entity;

/**
 * Represents one stable Frontier login identity linked to one account.
 *
 * This entity stores identity data only. Account linking and provider calls
 * belong to the account workflow.
 *
 * @property int $id
 * @property int $account_id
 * @property string $subject
 * @property \Cake\Chronos\Chronos $created_at
 * @property \App\Model\Entity\Account $account
 */
class FrontierIdentity extends Entity
{
    /**
     * @var array<string, bool>
     */
    protected array $_accessible = [
        'subject' => true,
        '*' => false,
    ];

    /**
     * @var list<string>
     */
    protected array $_hidden = [
        'subject',
    ];
}
