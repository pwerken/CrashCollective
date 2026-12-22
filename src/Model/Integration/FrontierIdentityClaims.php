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
     * @param string|null $email Verified email address, when available.
     */
    public function __construct(
        public string $subject,
        public ?string $email,
    ) {
        if (trim($this->subject) === '') {
            throw new InvalidArgumentException('Frontier subject cannot be empty.');
        }
    }

    /**
     * Return a normalized email address for a first sign-in.
     *
     * @return string|null
     */
    public function verifiedEmail(): ?string
    {
        $email = trim($this->email ?? '');

        return $email !== '' ? $email : null;
    }
}
