<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Entity;

class PendingLocationMaterial extends Entity
{
    protected array $_accessible = [
        '*' => false,
        'account_id' => true,
        'system_name' => true,
        'body_name' => true,
        'location_key' => true,
        'payload_snapshot' => true,
        'saved_at' => true,
        'status' => true,
        'processing_job_id' => true,
        'claimed_at' => true,
        'version' => true,
        'last_error' => true,
        'resolution_attempts' => true,
        'received_at' => true,
        'created_at' => true,
        'updated_at' => true,
    ];
}
