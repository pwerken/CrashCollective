<?php
declare(strict_types=1);

namespace App\Test\Support;

use App\Model\Integration\FrontierIdentityClaims;
use App\Model\Integration\FrontierIdentityProvider;

final class SubstituteFrontierIdentityProvider implements FrontierIdentityProvider
{
    /**
     * @var list<array{0: string, 1: string, 2: string}>
     */
    public array $exchanges = [];

    public function __construct(
        private FrontierIdentityClaims $claims,
    ) {
    }

    public function authorizationUrl(string $state, string $codeVerifier): string
    {
        return 'https://frontier.example.test/authorize?state=' . $state;
    }

    public function exchange(
        string $authorizationCode,
        string $state,
        string $codeVerifier,
    ): FrontierIdentityClaims {
        $this->exchanges[] = [$authorizationCode, $state, $codeVerifier];

        return $this->claims;
    }
}
