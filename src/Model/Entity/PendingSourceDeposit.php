<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Entity;

class PendingSourceDeposit extends Entity
{
    protected array $_accessible = [
        '*' => false,
        'account_id' => true,
        'plugin_deposit_id' => true,
        'system_address' => true,
        'system_name' => true,
        'body_id' => true,
        'body_name' => true,
        'radius' => true,
        'payload_snapshot' => true,
        'status' => true,
        'processing_job_id' => true,
        'claimed_at' => true,
        'version' => true,
        'last_error' => true,
        'resolution_attempts' => true,
        'updated_at' => true,
        'received_at' => true,
        'created_at' => true,
    ];
}
