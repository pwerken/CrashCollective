<?php
declare(strict_types=1);

namespace App\Model\Exception;

use InvalidArgumentException;

class InvalidUploadException extends InvalidArgumentException
{
    /**
     * @param int $index Invalid deposit array index.
     * @param string $message Error message.
     */
    public function __construct(public readonly int $index, string $message)
    {
        parent::__construct($message);
    }
}
