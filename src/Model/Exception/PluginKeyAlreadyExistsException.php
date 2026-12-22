<?php
declare(strict_types=1);

namespace App\Model\Exception;

use RuntimeException;

class PluginKeyAlreadyExistsException extends RuntimeException
{
    /**
     * Create an exception for duplicate key issuance.
     */
    public function __construct()
    {
        parent::__construct('The account already has a plugin access key.');
    }
}
