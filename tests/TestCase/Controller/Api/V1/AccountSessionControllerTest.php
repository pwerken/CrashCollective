<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller\Api\V1;

use Cake\Datasource\ConnectionManager;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;

class AccountSessionControllerTest extends TestCase
{
    use IntegrationTestTrait;

    private const EMAIL = 'session-controller@example.test';

    protected function setUp(): void
    {
        parent::setUp();

        $this->removeTestAccounts();
        $connection = ConnectionManager::get('test');
        $connection->insert('accounts', [
            'email' => self::EMAIL,
            'attribution_enabled' => false,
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
        $this->session(['CrashCollective.account_id' => $this->accountId(self::EMAIL)]);
        $this->enableCsrfToken();

        $this->delete('/api/v1/session');

        $this->assertResponseCode(204);
        $this->assertNull(
            $this->getSession()->read('CrashCollective.account_id'),
        );
    }

    public function testAccountPreferencesAreAuthenticatedAndRestricted(): void
    {
        $this->session(['CrashCollective.account_id' => $this->accountId(self::EMAIL)]);
        $this->enableCsrfToken();

        $this->patch('/api/v1/account', [
            'commander_display_name' => 'Session Commander',
            'attribution_enabled' => true,
        ]);

        $this->assertResponseOk();
        $this->assertSame(
            'Session Commander',
            $this->responseBody()['data']['commander_display_name'],
        );
        $this->assertTrue($this->responseBody()['data']['attribution_enabled']);

        $this->patch('/api/v1/account', [
            'email' => 'replacement@example.test',
        ]);

        $this->assertResponseCode(422);
        $account = $this->getTableLocator()
            ->get('Accounts')
            ->get($this->accountId(self::EMAIL));
        $this->assertSame(self::EMAIL, $account->email);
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

    private function accountId(string $email): int
    {
        $account = $this->getTableLocator()
            ->get('Accounts')
            ->find()
            ->where(['email' => $email])
            ->firstOrFail();

        return $account->id;
    }

    private function removeTestAccounts(): void
    {
        $connection = ConnectionManager::get('test');
        $connection->delete('accounts', [
            'email' => self::EMAIL,
        ]);
    }
}
