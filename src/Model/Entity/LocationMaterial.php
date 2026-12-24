<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Entity;

class LocationMaterial extends Entity
{
    protected array $_accessible = [
        '*' => false,
        'account_id' => true,
        'body_record_id' => true,
        'location_key' => true,
        'material_key' => true,
        'material' => true,
        'saved_at' => true,
        'revision' => true,
        'deleted' => true,
        'created_at' => true,
        'updated_at' => true,
    ];
}
