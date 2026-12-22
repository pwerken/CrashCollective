<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Entity;

/**
 * Represents one explicit source bookmark include target.
 *
 * Rule interpretation and synchronization effects belong to the sharing
 * workflow.
 */
class ShareIncludeRule extends Entity
{
    /**
     * @var array<string, bool>
     */
    protected array $_accessible = [
        '*' => false,
        'crash_id' => true,
        'account_id' => true,
        'target_type' => true,
        'system_address' => true,
        'system_name' => true,
        'body_record_id' => true,
        'location_key' => true,
        'source_deposit_id' => true,
    ];
}
