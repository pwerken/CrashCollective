<?php
declare(strict_types=1);

namespace App\Model\Service;

use DomainException;

/**
 * Reports a Frontier identity linking failure that cannot be recovered
 * automatically.
 */
final class FrontierIdentityLinkingException extends DomainException
{
    /**
     * Create a failure for a first sign-in without a verified email.
     *
     * @return self
     */
    public static function verifiedEmailRequired(): self
    {
        return new self(
            'A verified email address is required to link a new Frontier identity.',
        );
    }

    /**
     * Create a failure when linking would replace an existing identity.
     *
     * @return self
     */
    public static function accountAlreadyLinked(): self
    {
        return new self(
            'The account is already linked to a different Frontier identity.',
        );
    }
}
