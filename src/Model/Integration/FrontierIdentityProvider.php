<?php
declare(strict_types=1);

namespace App\Model\Integration;

/**
 * Isolates the Frontier identity provider protocol.
 *
 * The provider owns authorization redirects and verified identity exchange.
 * It does not create, link, or recover CrashCollective accounts.
 */
interface FrontierIdentityProvider
{
    /**
     * Build the provider authorization URL.
     *
     * @param string $state Opaque authorization state.
     * @param string $codeVerifier PKCE code verifier.
     * @return string
     */
    public function authorizationUrl(string $state, string $codeVerifier): string;

    /**
     * Exchange a provider callback for verified identity claims.
     *
     * @param string $authorizationCode Provider authorization code.
     * @param string $state Opaque authorization state.
     * @param string $codeVerifier PKCE code verifier.
     * @return \App\Model\Integration\FrontierIdentityClaims
     */
    public function exchange(
        string $authorizationCode,
        string $state,
        string $codeVerifier,
    ): FrontierIdentityClaims;
}
