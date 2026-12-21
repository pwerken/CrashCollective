<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Entity;

/**
 * Represents one stable Frontier login identity linked to one account.
 *
 * This entity stores identity data only. Account linking and provider calls
 * belong to the account workflow.
 */
class FrontierIdentity extends Entity
{
}
