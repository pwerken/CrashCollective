<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Entity;

/**
 * Represents a crash and its public discovery information.
 *
 * Membership, joining, and ownership rules stay in crash workflow classes.
 *
 * @property int $id
 * @property string $name
 * @property string|null $description
 * @property bool $is_public
 * @property \Cake\Chronos\Chronos $created_at
 * @property \Cake\Chronos\Chronos $updated_at
 */
class Crash extends Entity
{
    /**
     * @var array<string, bool>
     */
    protected array $_accessible = [
        '*' => false,
        'name' => true,
        'description' => true,
        'is_public' => true,
    ];
}
