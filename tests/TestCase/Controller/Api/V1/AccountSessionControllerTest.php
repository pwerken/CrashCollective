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
    private const LINKED_EMAIL = 'session-linked@example.test';
    private const PASSWORD = 'correct horse battery staple';

    protected function setUp(): void
    {
        parent::setUp();

        $this->removeTestAccounts();
        $connection = ConnectionManager::get('test');
        $connection->insert('accounts', [
            'email' => self::EMAIL,
            'password_hash' => password_hash(self::PASSWORD, PASSWORD_DEFAULT),
            'attribution_enabled' => false,
            'plugin_feed_revision' => 0,
            'created_at' => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s'),
        ]);
        $connection->insert('accounts', [
            'email' => self::LINKED_EMAIL,
            'password_hash' => password_hash(self::PASSWORD, PASSWORD_DEFAULT),
            'attribution_enabled' => false,
            'plugin_feed_revision' => 0,
            'created_at' => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s'),
        ]);
        $connection->insert('frontier_identities', [
            'account_id' => $this->accountId(self::LINKED_EMAIL),
            'subject' => 'session-linked-subject',
            'created_at' => date('Y-m-d H:i:s'),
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

    public function testLocalSignInCreatesAuthenticatedSession(): void
    {
        $this->enableCsrfToken();

        $this->post('/api/v1/sessions', [
            'email' => self::EMAIL,
            'password' => self::PASSWORD,
        ]);

        $this->assertResponseOk();
        $body = $this->responseBody();
        $this->assertTrue($body['data']['authenticated']);
        $this->assertSame($this->accountId(self::EMAIL), $body['data']['account']['id']);
        $this->assertSame(
            $this->accountId(self::EMAIL),
            $this->getSession()->read('CrashCollective.account_id'),
        );
    }

    public function testInvalidCredentialsAndLinkedAccountsCannotSignInLocally(): void
    {
        $this->enableCsrfToken();

        $this->post('/api/v1/sessions', [
            'email' => self::EMAIL,
            'password' => 'wrong-password',
        ]);

        $this->assertResponseCode(401);

        $this->post('/api/v1/sessions', [
            'email' => self::LINKED_EMAIL,
            'password' => self::PASSWORD,
        ]);

        $this->assertResponseCode(401);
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

    public function testRegistrationDoesNotExposeTheCreatedAccount(): void
    {
        $this->enableCsrfToken();

        $this->post('/api/v1/accounts', [
            'email' => 'new-session-controller@example.test',
            'password' => self::PASSWORD,
        ]);

        $this->assertResponseCode(201);
        $this->assertSame(
            ['authenticated' => false],
            $this->responseBody()['data'],
        );
        $this->assertHeader('Location', '/api/v1/session');

        /** @var \App\Model\Entity\Account $account */
        $account = $this->getTableLocator()
            ->get('Accounts')
            ->find()
            ->where(['email' => 'new-session-controller@example.test'])
            ->firstOrFail();
        $this->assertNotSame(self::PASSWORD, $account->password_hash);
        $this->assertTrue(password_verify(self::PASSWORD, $account->password_hash));
    }

    public function testDuplicateRegistrationReturnsConflict(): void
    {
        $this->enableCsrfToken();

        $this->post('/api/v1/accounts', [
            'email' => self::EMAIL,
            'password' => self::PASSWORD,
        ]);

        $this->assertResponseCode(409);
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
        $connection->delete('frontier_identities', [
            'subject' => 'session-linked-subject',
        ]);
        $connection->delete('accounts', [
            'email IN' => [
                self::EMAIL,
                self::LINKED_EMAIL,
                'new-session-controller@example.test',
            ],
        ]);
    }
}
