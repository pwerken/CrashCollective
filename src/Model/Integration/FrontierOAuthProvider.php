<?php
declare(strict_types=1);

namespace App\Model\Integration;

use Cake\Core\Configure;
use Cake\Http\Client;
use JsonException;
use Psr\Http\Client\ClientExceptionInterface;

/**
 * Exchanges configured OAuth requests with the Frontier identity provider.
 */
final class FrontierOAuthProvider implements FrontierIdentityProvider
{
    /**
     * @param string $clientId OAuth client ID.
     * @param string $clientSecret OAuth client secret.
     * @param string $authorizationEndpoint Provider authorization URL.
     * @param string $tokenEndpoint Provider token URL.
     * @param string $identityEndpoint Provider identity URL.
     * @param string $redirectUri Application callback URL.
     * @param \Cake\Http\Client $client HTTP client.
     */
    public function __construct(
        private string $clientId,
        private string $clientSecret,
        private string $authorizationEndpoint,
        private string $tokenEndpoint,
        private string $identityEndpoint,
        private string $redirectUri,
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
                $this->clientSecret,
                $this->authorizationEndpoint,
                $this->tokenEndpoint,
                $this->identityEndpoint,
                $this->redirectUri,
            ] as $requiredValue
        ) {
            if ($requiredValue === '') {
                throw new FrontierIdentityProviderException(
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
            (string)Configure::read('CrashCollective.frontier.clientSecret', ''),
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
            (string)Configure::read(
                'CrashCollective.frontier.redirectUri',
                '',
            ),
        );
    }

    /**
     * @inheritDoc
     */
    public function authorizationUrl(string $state): string
    {
        $this->assertConfigured();

        return $this->authorizationEndpoint . '?' . http_build_query([
            'response_type' => 'code',
            'client_id' => $this->clientId,
            'redirect_uri' => $this->redirectUri,
            'scope' => 'openid email profile',
            'state' => $state,
        ], '', '&', PHP_QUERY_RFC3986);
    }

    /**
     * @inheritDoc
     */
    public function exchange(
        string $authorizationCode,
        string $state,
    ): FrontierIdentityClaims {
        $this->assertConfigured();

        try {
            $tokenResponse = $this->client->post($this->tokenEndpoint, [
                'grant_type' => 'authorization_code',
                'code' => $authorizationCode,
                'redirect_uri' => $this->redirectUri,
                'client_id' => $this->clientId,
                'client_secret' => $this->clientSecret,
            ]);
        } catch (ClientExceptionInterface $exception) {
            throw new FrontierIdentityProviderException(
                'The Frontier token exchange failed.',
                previous: $exception,
            );
        }
        if (!$tokenResponse->isOk()) {
            throw new FrontierIdentityProviderException(
                'The Frontier token exchange failed.',
            );
        }
        $token = $this->decodeResponse($tokenResponse->getStringBody());
        $accessToken = $token['access_token'] ?? null;
        if (!is_string($accessToken) || $accessToken === '') {
            throw new FrontierIdentityProviderException(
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
            throw new FrontierIdentityProviderException(
                'The Frontier identity request failed.',
                previous: $exception,
            );
        }
        if (!$identityResponse->isOk()) {
            throw new FrontierIdentityProviderException(
                'The Frontier identity request failed.',
            );
        }
        $identity = $this->decodeResponse($identityResponse->getStringBody());
        $subject = $identity['sub'] ?? $identity['subject'] ?? null;
        if (!is_string($subject) || $subject === '') {
            throw new FrontierIdentityProviderException(
                'The Frontier identity response did not contain a subject.',
            );
        }

        $verified = $identity['email_verified'] ?? false;
        $email = $identity['email'] ?? null;
        if (
            ($verified !== true && $verified !== 1 && $verified !== 'true')
            || !is_string($email)
        ) {
            $email = null;
        }

        return new FrontierIdentityClaims($subject, $email);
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
            throw new FrontierIdentityProviderException(
                'The Frontier provider returned invalid JSON.',
                previous: $exception,
            );
        }

        if (!is_array($decoded)) {
            throw new FrontierIdentityProviderException(
                'The Frontier provider returned an invalid response.',
            );
        }

        return $decoded;
    }
}
