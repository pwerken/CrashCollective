<?php
declare(strict_types=1);

namespace App\Model\Integration;

use App\Model\Exception\FrontierOAuthException;
use Cake\Core\Configure;
use Cake\Http\Client;
use JsonException;
use Psr\Http\Client\ClientExceptionInterface;

/**
 * Exchanges configured OAuth requests with the Frontier identity provider.
 */
class FrontierOAuthProvider
{
    /**
     * @param string $clientId OAuth client ID.
     * @param string $authorizationEndpoint Provider authorization URL.
     * @param string $tokenEndpoint Provider token URL.
     * @param string $identityEndpoint Provider identity URL.
     * @param string $redirectPath Application callback path.
     * @param \Cake\Http\Client $client HTTP client.
     */
    public function __construct(
        private string $clientId,
        private string $authorizationEndpoint,
        private string $tokenEndpoint,
        private string $identityEndpoint,
        private string $redirectPath,
        private Client $client = new Client(),
    ) {
    }

    /**
     * Check that the provider settings allow a request.
     *
     * @return void
     */
    private function assertConfigured(): void
    {
        foreach (
            [
                $this->clientId,
                $this->authorizationEndpoint,
                $this->tokenEndpoint,
                $this->identityEndpoint,
                $this->redirectUri(),
            ] as $requiredValue
        ) {
            if ($requiredValue === '') {
                throw new FrontierOAuthException(
                    'Frontier sign-in is not configured.',
                );
            }
        }
    }

    /**
     * Build a provider from application configuration.
     *
     * @return self
     */
    public static function fromConfig(): self
    {
        return new self(
            (string)Configure::read('CrashCollective.frontier.clientId', ''),
            (string)Configure::read(
                'CrashCollective.frontier.authorizationEndpoint',
                '',
            ),
            (string)Configure::read(
                'CrashCollective.frontier.tokenEndpoint',
                '',
            ),
            (string)Configure::read(
                'CrashCollective.frontier.identityEndpoint',
                '',
            ),
            (string)Configure::read('CrashCollective.frontier.redirectPath', ''),
        );
    }

    /**
     * Build the provider authorization URL.
     *
     * @param string $state Opaque authorization state.
     * @param string $codeVerifier PKCE code verifier.
     * @return string
     */
    public function authorizationUrl(string $state, string $codeVerifier): string
    {
        $this->assertConfigured();
        $this->assertCodeVerifier($codeVerifier);

        return $this->authorizationEndpoint . '?' . http_build_query([
            'response_type' => 'code',
            'client_id' => $this->clientId,
            'redirect_uri' => $this->redirectUri(),
            'scope' => 'auth',
            'state' => $state,
            'code_challenge' => $this->codeChallenge($codeVerifier),
            'code_challenge_method' => 'S256',
        ], '', '&', PHP_QUERY_RFC3986);
    }

    /**
     * Exchange a callback for verified Frontier identity claims.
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
    ): FrontierIdentityClaims {
        $this->assertConfigured();
        $this->assertCodeVerifier($codeVerifier);

        try {
            $tokenResponse = $this->client->post($this->tokenEndpoint, [
                'grant_type' => 'authorization_code',
                'code' => $authorizationCode,
                'redirect_uri' => $this->redirectUri(),
                'client_id' => $this->clientId,
                'code_verifier' => $codeVerifier,
            ]);
        } catch (ClientExceptionInterface $exception) {
            throw new FrontierOAuthException(
                'The Frontier token exchange failed.',
                previous: $exception,
            );
        }
        if (!$tokenResponse->isOk()) {
            throw new FrontierOAuthException(
                sprintf(
                    'The Frontier token exchange failed with status %d%s.',
                    $tokenResponse->getStatusCode(),
                    $this->providerErrorDetail($tokenResponse->getStringBody()),
                ),
            );
        }
        $token = $this->decodeResponse($tokenResponse->getStringBody());
        $accessToken = $token['access_token'] ?? null;
        if (!is_string($accessToken) || $accessToken === '') {
            throw new FrontierOAuthException(
                'The Frontier token response did not contain an access token.',
            );
        }

        try {
            $identityResponse = $this->client->get(
                $this->identityEndpoint,
                [],
                [
                    'headers' => [
                        'Authorization' => 'Bearer ' . $accessToken,
                    ],
                ],
            );
        } catch (ClientExceptionInterface $exception) {
            throw new FrontierOAuthException(
                'The Frontier identity request failed.',
                previous: $exception,
            );
        }
        if (!$identityResponse->isOk()) {
            throw new FrontierOAuthException(
                sprintf(
                    'The Frontier identity request failed with status %d%s.',
                    $identityResponse->getStatusCode(),
                    $this->providerErrorDetail($identityResponse->getStringBody()),
                ),
            );
        }
        $identity = $this->decodeResponse($identityResponse->getStringBody());
        $issuer = $identity['iss'] ?? null;
        if (
            !is_string($issuer)
            || $issuer !== 'https://auth.frontierstore.net'
        ) {
            throw new FrontierOAuthException(
                'The Frontier identity response has an invalid issuer.',
            );
        }
        $expiresAt = $identity['exp'] ?? null;
        if (
            (!is_int($expiresAt) && !is_numeric($expiresAt))
            || (int)$expiresAt <= time()
        ) {
            throw new FrontierOAuthException(
                'The Frontier identity response has expired.',
            );
        }
        $user = $identity['usr'] ?? null;
        if (!is_array($user)) {
            throw new FrontierOAuthException(
                'The Frontier identity response did not contain user details.',
            );
        }
        $customerId = $user['customer_id'] ?? null;
        if (
            (!is_string($customerId) && !is_int($customerId))
            || trim((string)$customerId) === ''
        ) {
            throw new FrontierOAuthException(
                'The Frontier identity response did not contain a customer ID.',
            );
        }

        return new FrontierIdentityClaims((string)$customerId);
    }

    /**
     * Validate a PKCE verifier before using it.
     *
     * @param string $codeVerifier PKCE code verifier.
     * @return void
     */
    private function assertCodeVerifier(string $codeVerifier): void
    {
        if (
            preg_match(
                '/\A[A-Za-z0-9._~-]{43,128}\z/',
                $codeVerifier,
            ) !== 1
        ) {
            throw new FrontierOAuthException(
                'The PKCE code verifier is invalid.',
            );
        }
    }

    /**
     * Build an RFC 7636 S256 code challenge.
     *
     * @param string $codeVerifier PKCE code verifier.
     * @return string
     */
    private function codeChallenge(string $codeVerifier): string
    {
        return rtrim(
            strtr(
                base64_encode(hash('sha256', $codeVerifier, true)),
                '+/',
                '-_',
            ),
            '=',
        );
    }

    /**
     * Build the callback URL from the configured application origin.
     *
     * @return string
     */
    private function redirectUri(): string
    {
        $fullBaseUrl = (string)Configure::read('App.fullBaseUrl', '');
        if ($fullBaseUrl === '') {
            throw new FrontierOAuthException(
                'The application base URL is not configured.',
            );
        }

        return rtrim($fullBaseUrl, '/') . $this->redirectPath;
    }

    /**
     * Extract an OAuth error without logging provider response contents.
     *
     * @param string $body Provider response body.
     * @return string
     */
    private function providerErrorDetail(string $body): string
    {
        try {
            $decoded = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return '';
        }
        if (!is_array($decoded)) {
            return '';
        }

        $error = $decoded['error'] ?? null;
        $description = $decoded['error_description'] ?? null;
        if (!is_string($error) && !is_string($description)) {
            return '';
        }

        $detail = is_string($error) ? $error : '';
        if (is_string($description) && $description !== '') {
            $detail .= $detail === '' ? $description : ': ' . $description;
        }

        return $detail === '' ? '' : ' (' . $detail . ')';
    }

    /**
     * Decode a provider response and require an object.
     *
     * @param string $body Response body.
     * @return array<string, mixed>
     */
    private function decodeResponse(string $body): array
    {
        try {
            $decoded = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new FrontierOAuthException(
                'The Frontier provider returned invalid JSON.',
                previous: $exception,
            );
        }

        if (!is_array($decoded)) {
            throw new FrontierOAuthException(
                'The Frontier provider returned an invalid response.',
            );
        }

        return $decoded;
    }
}
