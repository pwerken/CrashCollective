<?php
declare(strict_types=1);

namespace App\Model\Exception;

use RuntimeException;

/**
 * Reports a Frontier OAuth configuration or protocol failure.
 */
final class FrontierOAuthException extends RuntimeException
{
}
