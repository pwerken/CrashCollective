<?php
declare(strict_types=1);

namespace App\Test\TestCase\Model\Integration;

use App\Model\Integration\FrontierIdentityProviderException;
use App\Model\Integration\FrontierOAuthProvider;
use Cake\Http\Client;
use Cake\Http\Client\Response;
use Cake\TestSuite\TestCase;

class FrontierOAuthProviderTest extends TestCase
{
    private const CODE_VERIFIER =
        'pkce-verifier-1234567890-abcdefghijklmnopqrstuvwxyz';

    protected function tearDown(): void
    {
        Client::clearMockResponses();

        parent::tearDown();
    }

    public function testBuildsAuthorizationUrl(): void
    {
        $provider = $this->provider();

        $url = $provider->authorizationUrl(
            'state-value',
            self::CODE_VERIFIER,
        );

        $this->assertStringStartsWith(
            'https://frontier.example.test/authorize?',
            $url,
        );
        parse_str((string)parse_url($url, PHP_URL_QUERY), $query);
        $this->assertSame('client-id', $query['client_id']);
        $this->assertSame('state-value', $query['state']);
        $this->assertSame('auth', $query['scope']);
        $this->assertSame('S256', $query['code_challenge_method']);
        $this->assertSame(
            $this->challenge(self::CODE_VERIFIER),
            $query['code_challenge'],
        );
    }

    public function testExchangesVerifiedIdentityClaims(): void
    {
        Client::addMockResponse(
            'POST',
            'https://frontier.example.test/token',
            new Response(
                ['HTTP/1.1 200 OK', 'Content-Type: application/json'],
                (string)json_encode(['access_token' => 'access-token']),
            ),
            [
                'match' => function ($request): bool {
                    parse_str((string)$request->getBody(), $body);

                    return $body['code_verifier'] === self::CODE_VERIFIER
                        && $body['client_secret'] === 'client-secret'
                        && $body['client_id'] === 'client-id';
                },
            ],
        );
        Client::addMockResponse(
            'GET',
            'https://frontier.example.test/identity',
            new Response(
                ['HTTP/1.1 200 OK', 'Content-Type: application/json'],
                (string)json_encode([
                    'sub' => 'frontier-subject',
                    'email' => 'verified@example.test',
                    'email_verified' => true,
                ]),
            ),
        );

        $claims = $this->provider()->exchange(
            'authorization-code',
            'state-value',
            self::CODE_VERIFIER,
        );

        $this->assertSame('frontier-subject', $claims->subject);
        $this->assertSame(
            'verified@example.test',
            $claims->verifiedEmail(),
        );
    }

    public function testUnverifiedEmailIsNotReturned(): void
    {
        Client::addMockResponse(
            'POST',
            'https://frontier.example.test/token',
            new Response(
                ['HTTP/1.1 200 OK', 'Content-Type: application/json'],
                (string)json_encode(['access_token' => 'access-token']),
            ),
        );
        Client::addMockResponse(
            'GET',
            'https://frontier.example.test/identity',
            new Response(
                ['HTTP/1.1 200 OK', 'Content-Type: application/json'],
                (string)json_encode([
                    'sub' => 'frontier-subject',
                    'email' => 'unverified@example.test',
                    'email_verified' => false,
                ]),
            ),
        );

        $claims = $this->provider()->exchange(
            'authorization-code',
            'state-value',
            self::CODE_VERIFIER,
        );

        $this->assertNull($claims->verifiedEmail());
    }

    public function testProviderFailureIsExplicit(): void
    {
        Client::addMockResponse(
            'POST',
            'https://frontier.example.test/token',
            new Response(['HTTP/1.1 502 Bad Gateway'], 'Provider failure'),
        );

        $this->expectException(FrontierIdentityProviderException::class);
        $this->expectExceptionMessage(
            'The Frontier token exchange failed with status 502.',
        );

        $this->provider()->exchange(
            'authorization-code',
            'state-value',
            self::CODE_VERIFIER,
        );
    }

    private function provider(): FrontierOAuthProvider
    {
        return new FrontierOAuthProvider(
            'client-id',
            'client-secret',
            'https://frontier.example.test/authorize',
            'https://frontier.example.test/token',
            'https://frontier.example.test/identity',
            'https://crashcollective.example.test/auth/frontier/callback',
        );
    }

    private function challenge(string $codeVerifier): string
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
}
