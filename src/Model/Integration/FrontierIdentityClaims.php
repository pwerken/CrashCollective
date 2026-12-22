<?php
declare(strict_types=1);

namespace App\Model\Integration;

use InvalidArgumentException;

/**
 * Contains the stable identity claims returned by a Frontier provider.
 */
final readonly class FrontierIdentityClaims
{
    /**
     * @param string $subject Stable Frontier identity identifier.
     */
    public function __construct(
        public string $subject,
    ) {
        if (trim($this->subject) === '') {
            throw new InvalidArgumentException('Frontier subject cannot be empty.');
        }
    }
}
