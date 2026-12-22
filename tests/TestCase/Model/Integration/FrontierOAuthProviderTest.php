<?php
declare(strict_types=1);

namespace App\Test\TestCase\Model\Integration;

use App\Model\Integration\FrontierIdentityProviderException;
use App\Model\Integration\FrontierOAuthProvider;
use Cake\Core\Configure;
use Cake\Http\Client;
use Cake\Http\Client\Response;
use Cake\TestSuite\TestCase;

class FrontierOAuthProviderTest extends TestCase
{
    private const CODE_VERIFIER =
        'pkce-verifier-1234567890-abcdefghijklmnopqrstuvwxyz';

    private mixed $fullBaseUrl;

    protected function setUp(): void
    {
        parent::setUp();

        $this->fullBaseUrl = Configure::read('App.fullBaseUrl');
        Configure::write(
            'App.fullBaseUrl',
            'https://crashcollective.example.test',
        );
    }

    protected function tearDown(): void
    {
        Client::clearMockResponses();
        Configure::write('App.fullBaseUrl', $this->fullBaseUrl);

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
        $this->assertSame(
            'https://crashcollective.example.test/auth/frontier/callback',
            $query['redirect_uri'],
        );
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
                        && !array_key_exists('client_secret', $body)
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
                    'iss' => 'https://auth.frontierstore.net',
                    'exp' => time() + 300,
                    'usr' => [
                        'customer_id' => '1234567890',
                    ],
                ]),
            ),
        );

        $claims = $this->provider()->exchange(
            'authorization-code',
            'state-value',
            self::CODE_VERIFIER,
        );

        $this->assertSame('1234567890', $claims->subject);
        $this->assertSame(
            ['subject'],
            array_keys(get_object_vars($claims)),
        );
    }

    public function testEmailIsIgnoredWhenReturned(): void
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
                    'iss' => 'https://auth.frontierstore.net',
                    'exp' => time() + 300,
                    'usr' => [
                        'customer_id' => '1234567890',
                        'email' => 'ignored@example.test',
                    ],
                ]),
            ),
        );

        $claims = $this->provider()->exchange(
            'authorization-code',
            'state-value',
            self::CODE_VERIFIER,
        );

        $this->assertSame('1234567890', $claims->subject);
        $this->assertSame(
            ['subject'],
            array_keys(get_object_vars($claims)),
        );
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

    public function testRejectsIdentityFromWrongIssuer(): void
    {
        $this->mockDecodeResponse([
            'iss' => 'https://attacker.example.test',
            'exp' => time() + 300,
            'usr' => [
                'customer_id' => '1234567890',
                'email' => 'verified@example.test',
            ],
        ]);

        $this->expectException(FrontierIdentityProviderException::class);
        $this->expectExceptionMessage(
            'The Frontier identity response has an invalid issuer.',
        );

        $this->provider()->exchange(
            'authorization-code',
            'state-value',
            self::CODE_VERIFIER,
        );
    }

    public function testRejectsExpiredIdentityResponse(): void
    {
        $this->mockDecodeResponse([
            'iss' => 'https://auth.frontierstore.net',
            'exp' => time() - 1,
            'usr' => [
                'customer_id' => '1234567890',
                'email' => 'verified@example.test',
            ],
        ]);

        $this->expectException(FrontierIdentityProviderException::class);
        $this->expectExceptionMessage(
            'The Frontier identity response has expired.',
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
            'https://frontier.example.test/authorize',
            'https://frontier.example.test/token',
            'https://frontier.example.test/identity',
            '/auth/frontier/callback',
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

    /**
     * @param array<string, mixed> $body Decoded identity response.
     * @return void
     */
    private function mockDecodeResponse(array $body): void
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
                (string)json_encode($body),
            ),
        );
    }
}
