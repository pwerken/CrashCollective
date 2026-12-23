<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller\Api\V1;

use App\Test\Support\OpenApiContract;
use Cake\Datasource\ConnectionManager;
use Cake\Http\Middleware\CsrfProtectionMiddleware;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;

class AccountSessionControllerTest extends TestCase
{
    use IntegrationTestTrait;

    private const SUBJECT = 'session-controller-subject';
    private OpenApiContract $contract;

    protected function setUp(): void
    {
        parent::setUp();

        $this->contract = OpenApiContract::load();
        $this->removeTestAccounts();
        $connection = ConnectionManager::get('test');
        $connection->insert('accounts', [
            'frontier_subject' => self::SUBJECT,
            'plugin_feed_revision' => 0,
            'created_at' => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s'),
        ]);
    }

    protected function tearDown(): void
    {
        $this->removeTestAccounts();

        parent::tearDown();
    }

    public function testLoggedOutSessionAndApplicationDataStayPrivate(): void
    {
        $this->get('/api/v1/session');

        $this->assertResponseOk();
        $this->assertSame(
            ['authenticated' => false],
            $this->responseBody()['data'],
        );
        $this->assertContractResponse('/session', 'get', 200);

        $this->get('/api/v1/bookmarks');

        $this->assertResponseCode(401);
    }

    public function testLocalSignInEndpointDoesNotExist(): void
    {
        $this->enableCsrfToken();

        $this->post('/api/v1/sessions');

        $this->assertResponseCode(404);
    }

    public function testAccountRegistrationEndpointDoesNotExist(): void
    {
        $this->enableCsrfToken();

        $this->post('/api/v1/accounts');

        $this->assertResponseCode(404);
    }

    public function testSignOutInvalidatesTheSession(): void
    {
        $this->session(['CrashCollective.account_id' => $this->accountId()]);
        $this->enableCsrfToken();

        $this->delete('/api/v1/session');

        $this->assertResponseCode(204);
        $this->assertContractResponse('/session', 'delete', 204);
        $this->assertNull(
            $this->getSession()->read('CrashCollective.account_id'),
        );
    }

    public function testAccountPreferencesAreAuthenticatedAndRestricted(): void
    {
        $this->session(['CrashCollective.account_id' => $this->accountId()]);
        $this->get('/api/v1/account');

        $this->assertResponseOk();
        $this->assertContractResponse('/account', 'get', 200);
        $this->assertTrue(
            $this->responseBody()['data']['plugin_downloads_enabled'],
        );

        $this->enableCsrfToken();
        $update = [
            'commander_display_name' => 'Session Commander',
            'plugin_downloads_enabled' => false,
        ];
        $this->contract->assertRequest($this, '/account', 'patch', $update);
        $this->jsonPatch('/api/v1/account', $update);

        $this->assertResponseOk();
        $this->assertContractResponse('/account', 'patch', 200);
        $this->assertSame(
            'Session Commander',
            $this->responseBody()['data']['commander_display_name'],
        );
        $this->assertFalse(
            $this->responseBody()['data']['plugin_downloads_enabled'],
        );
        $this->jsonPatch('/api/v1/account', [
            'commander_display_name' => ' ',
        ]);

        $this->assertResponseCode(422);
        $this->assertContractResponse('/account', 'patch', 422);
        $account = $this->getTableLocator()
            ->get('Accounts')
            ->get($this->accountId());
        $this->assertSame('Session Commander', $account->commander_display_name);

        $invalidUpdate = [
            'attribution_enabled' => true,
        ];
        $this->contract->assertInvalidRequest(
            $this,
            '/account',
            'patch',
            $invalidUpdate,
        );
        $this->patch('/api/v1/account', $invalidUpdate);

        $this->assertResponseCode(422);
        $this->assertContractResponse('/account', 'patch', 422);
        $account = $this->getTableLocator()
            ->get('Accounts')
            ->get($this->accountId());
        $this->assertSame(
            self::SUBJECT,
            $account->frontier_subject,
        );
    }

    public function testAuthenticatedSessionUsesTheAccountSchema(): void
    {
        $this->session(['CrashCollective.account_id' => $this->accountId()]);

        $this->get('/api/v1/session');

        $this->assertResponseOk();
        $body = $this->responseBody();
        $this->assertTrue($body['data']['authenticated']);
        $this->assertIsBool($body['data']['account']['plugin_downloads_enabled']);
        $this->assertContractResponse('/session', 'get', 200);
    }

    public function testAccountRequiresAuthenticationAndRejectsEmptyUpdates(): void
    {
        $this->get('/api/v1/account');

        $this->assertResponseCode(401);
        $this->assertContractResponse('/account', 'get', 401);

        $this->session(['CrashCollective.account_id' => $this->accountId()]);
        $this->contract->assertInvalidRequest($this, '/account', 'patch', []);
        $this->jsonPatch('/api/v1/account', []);

        $this->assertResponseCode(422);
        $this->assertContractResponse('/account', 'patch', 422);
    }

    /**
     * @return array<string, mixed>
     */
    private function responseBody(): array
    {
        return json_decode(
            (string)$this->_response->getBody(),
            true,
            512,
            JSON_THROW_ON_ERROR,
        );
    }

    private function assertContractResponse(
        string $path,
        string $method,
        int $status,
    ): void {
        $this->contract->assertResponse(
            $this,
            $path,
            $method,
            $status,
            $this->_response->getHeaderLine('Content-Type'),
            (string)$this->_response->getBody(),
        );
    }

    /**
     * @param string $path Request path.
     * @param array<string, mixed> $body JSON body.
     * @return void
     */
    private function jsonPatch(string $path, array $body): void
    {
        $token = (new CsrfProtectionMiddleware())->createToken();
        $this->cookie('csrfToken', $token);
        $this->configRequest([
            'headers' => [
                'Accept' => 'application/json',
                'Content-Type' => 'application/json',
                'X-CSRF-Token' => $token,
            ],
        ]);
        $this->patch(
            $path,
            (string)json_encode($body, JSON_THROW_ON_ERROR),
        );
    }

    private function accountId(): int
    {
        $account = $this->getTableLocator()
            ->get('Accounts')
            ->find()
            ->where(['frontier_subject' => self::SUBJECT])
            ->firstOrFail();

        return $account->id;
    }

    private function removeTestAccounts(): void
    {
        $connection = ConnectionManager::get('test');
        $connection->delete('accounts', [
            'frontier_subject' => self::SUBJECT,
        ]);
    }
}
