<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller\Api\V1;

use App\Model\Entity\Account;
use App\Model\Service\PluginKeyManager;
use App\Security\PluginKeyProtection;
use App\Test\Support\OpenApiContract;
use Cake\Datasource\ConnectionManager;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;

class PluginAccessKeysControllerTest extends TestCase
{
    use IntegrationTestTrait;

    private const SUBJECT = 'plugin-key-controller-subject';
    private const OTHER_SUBJECT = 'plugin-key-other-subject';
    private OpenApiContract $contract;

    protected function setUp(): void
    {
        parent::setUp();

        $this->contract = OpenApiContract::load();
        $this->removeTestAccounts();
        ConnectionManager::get('test')->insert(
            'accounts',
            $this->account(self::SUBJECT),
        );
        $this->session(['CrashCollective.account_id' => $this->accountId(self::SUBJECT)]);
    }

    protected function tearDown(): void
    {
        $this->removeTestAccounts();

        parent::tearDown();
    }

    public function testPlayerCanIssueViewAndRevokeAKey(): void
    {
        $this->get('/api/v1/account/plugin-access-key');

        $this->assertResponseCode(404);
        $this->assertContractResponse('/account/plugin-access-key', 'get', 404);

        $this->enableCsrfToken();
        $this->post('/api/v1/account/plugin-access-key');

        $this->assertResponseCode(201);
        $this->assertHeader('Cache-Control', 'no-store');
        $this->assertHeader('Location', '/api/v1/account/plugin-access-key');
        $this->assertContractResponse('/account/plugin-access-key', 'post', 201);
        $firstKey = $this->responseBody()['data']['access_key'];
        $this->assertMatchesRegularExpression('/\Acc_[0-9a-f]{64}\z/', $firstKey);

        $stored = $this->accountEntity(self::SUBJECT);
        $this->assertNotSame($firstKey, $stored->plugin_key_ciphertext);
        $this->assertStringNotContainsString($firstKey, $stored->plugin_key_ciphertext);
        $this->assertSame(
            PluginKeyProtection::digest($firstKey),
            $stored->plugin_key_digest,
        );

        $this->get('/api/v1/account/plugin-access-key');

        $this->assertResponseOk();
        $this->assertContractResponse('/account/plugin-access-key', 'get', 200);
        $this->assertSame($firstKey, $this->responseBody()['data']['access_key']);

        $this->post('/api/v1/account/plugin-access-key');

        $this->assertResponseCode(409);
        $this->assertContractResponse('/account/plugin-access-key', 'post', 409);
        $this->assertSame(
            $this->accountId(self::SUBJECT),
            $this->getTableLocator()->get('Accounts')
                ->findByPluginKey($firstKey)
                ?->id,
        );

        $this->delete('/api/v1/account/plugin-access-key');

        $this->assertResponseCode(204);
        $this->assertHeader('Cache-Control', 'no-store');
        $this->assertContractResponse(
            '/account/plugin-access-key',
            'delete',
            204,
        );
        $this->assertNull(
            $this->getTableLocator()->get('Accounts')->findByPluginKey($firstKey),
        );

        $this->get('/api/v1/account/plugin-access-key');

        $this->assertResponseCode(404);
    }

    public function testRevokedKeysCannotUseThePluginEndpoint(): void
    {
        $manager = new PluginKeyManager();
        $account = $this->accountEntity(self::SUBJECT);
        $key = $manager->issue($account);

        $this->assertPluginKeyAccepted($key['access_key']);

        $manager->revoke($account);

        $this->assertPluginKeyRejected($key['access_key']);
    }

    public function testPlayerCanGenerateANewKeyOnlyAfterRevocation(): void
    {
        $this->enableCsrfToken();
        $this->post('/api/v1/account/plugin-access-key');
        $firstKey = $this->responseBody()['data']['access_key'];

        $this->delete('/api/v1/account/plugin-access-key');
        $this->assertResponseCode(204);

        $this->post('/api/v1/account/plugin-access-key');

        $this->assertResponseCode(201);
        $secondKey = $this->responseBody()['data']['access_key'];
        $this->assertNotSame($firstKey, $secondKey);
        $this->assertNull(
            $this->getTableLocator()->get('Accounts')->findByPluginKey($firstKey),
        );
        $this->assertNotNull(
            $this->getTableLocator()->get('Accounts')->findByPluginKey($secondKey),
        );
    }

    public function testPluginKeyRoutesRequireAuthentication(): void
    {
        $this->session(['CrashCollective.account_id' => 999999]);

        $this->get('/api/v1/account/plugin-access-key');

        $this->assertResponseCode(401);
        $this->assertContractResponse('/account/plugin-access-key', 'get', 401);

        $this->enableCsrfToken();
        $this->post('/api/v1/account/plugin-access-key');

        $this->assertResponseCode(401);
        $this->assertContractResponse('/account/plugin-access-key', 'post', 401);

        $this->delete('/api/v1/account/plugin-access-key');

        $this->assertResponseCode(401);
        $this->assertContractResponse(
            '/account/plugin-access-key',
            'delete',
            401,
        );
    }

    public function testPluginDigestIsUniqueAcrossAccounts(): void
    {
        ConnectionManager::get('test')->insert(
            'accounts',
            $this->account(self::OTHER_SUBJECT),
        );
        $accounts = $this->getTableLocator()->get('Accounts');
        $account = $accounts->get($this->accountId(self::OTHER_SUBJECT));
        $digest = PluginKeyProtection::digest('duplicate-plugin-key');
        $account->set('plugin_key_digest', $digest);
        $accounts->saveOrFail($account);

        $duplicate = $accounts->get($this->accountId(self::SUBJECT));
        $duplicate->set('plugin_key_digest', $digest);

        $this->assertFalse($accounts->save($duplicate));
        $this->assertNotEmpty(
            $duplicate->getError('plugin_key_digest'),
        );
    }

    private function assertPluginKeyAccepted(string $key): void
    {
        $this->requestAsJson();
        $this->post('/submit', (string)json_encode([
            'access_key' => $key,
            'deposits' => [],
        ], JSON_THROW_ON_ERROR));

        $this->assertResponseOk();
    }

    private function assertPluginKeyRejected(string $key): void
    {
        $this->requestAsJson();
        $this->post('/submit', (string)json_encode([
            'access_key' => $key,
            'deposits' => [],
        ], JSON_THROW_ON_ERROR));

        $this->assertResponseCode(401);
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
     * @return array<string, mixed>
     */
    private function responseBody(): array
    {
        return json_decode(
            (string)$this->_response->getBody(),
            true,
            flags: JSON_THROW_ON_ERROR,
        );
    }

    /**
     * @param string $subject Frontier subject.
     * @return array<string, bool|int|string>
     */
    private function account(string $subject): array
    {
        return [
            'frontier_subject' => $subject,
            'attribution_enabled' => false,
            'plugin_feed_revision' => 0,
            'created_at' => '2026-12-22 10:00:00',
            'updated_at' => '2026-12-22 10:00:00',
        ];
    }

    private function accountId(string $subject): int
    {
        $account = $this->getTableLocator()
            ->get('Accounts')
            ->find()
            ->where(['frontier_subject' => $subject])
            ->firstOrFail();

        return $account->id;
    }

    private function accountEntity(string $subject): Account
    {
        return $this->getTableLocator()
            ->get('Accounts')
            ->get($this->accountId($subject));
    }

    private function removeTestAccounts(): void
    {
        ConnectionManager::get('test')->delete('accounts', ['frontier_subject IN' => [
            self::SUBJECT,
            self::OTHER_SUBJECT,
        ]]);
    }
}
