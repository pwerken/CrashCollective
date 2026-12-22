<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller;

use Cake\Core\Configure;
use Cake\Datasource\ConnectionManager;
use Cake\Http\Client;
use Cake\Http\Client\Response;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;

class FrontierControllerTest extends TestCase
{
    use IntegrationTestTrait;

    private mixed $frontierConfig;

    protected function setUp(): void
    {
        parent::setUp();

        $this->frontierConfig = Configure::read('CrashCollective.frontier');
        $this->removeCallbackData();
    }

    protected function tearDown(): void
    {
        Configure::write('CrashCollective.frontier', $this->frontierConfig);
        Client::clearMockResponses();
        $this->removeCallbackData();

        parent::tearDown();
    }

    public function testUnconfiguredProviderReturnsUnavailable(): void
    {
        Configure::write('CrashCollective.frontier', []);

        $this->get('/auth/frontier');

        $this->assertResponseCode(503);
        $this->assertContentType('application/problem+json');
    }

    public function testCallbackRejectsMissingOrInvalidState(): void
    {
        $this->get('/auth/frontier/callback?code=code&state=wrong');

        $this->assertResponseCode(400);
        $this->assertContentType('application/problem+json');
    }

    public function testCallbackHandlesProviderErrorResponse(): void
    {
        $this->session([
            'CrashCollective.frontier_state' => 'expected-state',
            'CrashCollective.frontier_code_verifier' =>
                'pkce-verifier-1234567890-abcdefghijklmnopqrstuvwxyz',
        ]);

        $this->get(
            '/auth/frontier/callback?error=access_denied'
            . '&error_description=Sign-in%20cancelled'
            . '&state=expected-state',
        );

        $this->assertResponseCode(400);
        $this->assertContentType('application/problem+json');
        $this->assertNull(
            $this->getSession()->read('CrashCollective.frontier_state'),
        );
    }

    public function testStartStoresPkceVerifierAndRequestsS256(): void
    {
        $this->configureProvider();

        $this->get('/auth/frontier');

        $location = $this->_response->getHeaderLine('Location');
        parse_str((string)parse_url($location, PHP_URL_QUERY), $query);
        $verifier = $this->getSession()->read(
            'CrashCollective.frontier_code_verifier',
        );
        $this->assertIsString($verifier);
        $this->assertSame(
            43,
            strlen($verifier),
        );
        $this->assertMatchesRegularExpression(
            '/\A[A-Za-z0-9_-]{43}\z/',
            $verifier,
        );
        $this->assertSame('S256', $query['code_challenge_method']);
        $this->assertNotSame('', $query['code_challenge']);
    }

    public function testCallbackReportsProviderFailure(): void
    {
        $this->configureProvider();
        $this->session([
            'CrashCollective.frontier_state' => 'expected-state',
            'CrashCollective.frontier_code_verifier' =>
                'pkce-verifier-1234567890-abcdefghijklmnopqrstuvwxyz',
        ]);
        Client::addMockResponse(
            'POST',
            'https://frontier.example.test/token',
            new Response(['HTTP/1.1 502 Bad Gateway'], 'Provider failure'),
        );

        $this->get(
            '/auth/frontier/callback?code=code&state=expected-state',
        );

        $this->assertResponseCode(502);
        $this->assertContentType('application/problem+json');
    }

    public function testCallbackLinksIdentityAndStartsSession(): void
    {
        $this->configureProvider();
        $this->session([
            'CrashCollective.frontier_state' => 'expected-state',
            'CrashCollective.frontier_code_verifier' =>
                'pkce-verifier-1234567890-abcdefghijklmnopqrstuvwxyz',
        ]);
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
                        'customer_id' => 'controller-frontier-subject',
                        'email' => 'controller-frontier@example.test',
                    ],
                ]),
            ),
        );

        $this->get(
            '/auth/frontier/callback?code=code&state=expected-state',
        );

        $this->assertRedirect('/');
        $accountId = $this->getSession()->read('CrashCollective.account_id');
        $this->assertIsInt($accountId);
        $this->assertTrue(
            $this->getTableLocator()
                ->get('FrontierIdentities')
                ->exists([
                    'account_id' => $accountId,
                    'subject' => 'controller-frontier-subject',
                ]),
        );
    }

    private function configureProvider(): void
    {
        Configure::write('CrashCollective.frontier', [
            'clientId' => 'client-id',
            'authorizationEndpoint' => 'https://frontier.example.test/authorize',
            'tokenEndpoint' => 'https://frontier.example.test/token',
            'identityEndpoint' => 'https://frontier.example.test/identity',
            'redirectUri' => 'http://localhost/auth/frontier/callback',
        ]);
    }

    private function removeCallbackData(): void
    {
        $connection = ConnectionManager::get('test');
        $rows = $connection
            ->selectQuery()
            ->select(['account_id'])
            ->from('frontier_identities')
            ->where(['subject' => 'controller-frontier-subject'])
            ->execute()
            ->fetchAll('assoc');
        $accountIds = array_column($rows, 'account_id');
        $connection->delete('frontier_identities', [
            'subject' => 'controller-frontier-subject',
        ]);
        if ($accountIds !== []) {
            $connection->delete('accounts', ['id IN' => $accountIds]);
        }
    }
}
