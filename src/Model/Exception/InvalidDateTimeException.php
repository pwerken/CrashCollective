<?php
declare(strict_types=1);

namespace App\Model\Exception;

use InvalidArgumentException;

class InvalidDateTimeException extends InvalidArgumentException
{
    /**
     * @param string $field Invalid field name.
     */
    public function __construct(public readonly string $field)
    {
        parent::__construct(sprintf('The %s field shall be a valid date and time.', $field));
    }
}
