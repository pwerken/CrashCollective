<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller;

use App\Security\PluginKeyDigest;
use Cake\Datasource\ConnectionManager;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;

class SubmitControllerTest extends TestCase
{
    use IntegrationTestTrait;

    private const ACCOUNT_EMAIL = 'submit-development@example.test';
    private const PLUGIN_KEY = 'submit-development-test-key';

    protected function setUp(): void
    {
        parent::setUp();

        $connection = ConnectionManager::get('test');
        $connection->delete('accounts', ['email' => self::ACCOUNT_EMAIL]);
        $connection->insert('accounts', [
            'email' => self::ACCOUNT_EMAIL,
            'attribution_enabled' => false,
            'commander_display_name' => 'Development Commander',
            'plugin_key_digest' => PluginKeyDigest::hash(self::PLUGIN_KEY),
            'plugin_key_issued_at' => '2026-12-20 00:00:00',
            'created_at' => '2026-12-20 00:00:00',
            'updated_at' => '2026-12-20 00:00:00',
        ]);
    }

    protected function tearDown(): void
    {
        ConnectionManager::get('test')->delete('accounts', ['email' => self::ACCOUNT_EMAIL]);

        parent::tearDown();
    }

    public function testValidAccessKeyCanUpload(): void
    {
        $payload = [
            'access_key' => self::PLUGIN_KEY,
            'deposits' => [
                [
                    'id' => 7,
                    'commander' => 'Anonymous',
                ],
            ],
        ];
        $this->requestAsJson();
        $this->post('/submit', (string)json_encode($payload, JSON_THROW_ON_ERROR));

        $this->assertResponseOk();
        $this->assertContentType('application/json');
        $this->assertHeader('Cache-Control', 'no-store');
        $this->assertJsonStringEqualsJsonString(
            '{"rev":0,"deposits":[],"more":false}',
            (string)$this->_response->getBody(),
        );
    }

    public function testInvalidAccessKeyCannotUpload(): void
    {
        $this->post('/submit', [
            'access_key' => 'invalid-key',
            'deposits' => [],
        ]);

        $this->assertResponseCode(401);
        $this->assertResponseNotContains('invalid-key');
        $this->assertJsonStringEqualsJsonString(
            '{"error":{"code":"invalid_access_key","message":"The access key is not valid."}}',
            (string)$this->_response->getBody(),
        );
    }

    public function testValidAccessKeyRequiresDepositArray(): void
    {
        $this->post('/submit', [
            'access_key' => self::PLUGIN_KEY,
        ]);

        $this->assertResponseCode(400);
        $this->assertJsonStringEqualsJsonString(
            '{"error":{"code":"invalid_deposits","message":"The deposits field shall be an array."}}',
            (string)$this->_response->getBody(),
        );
    }

    public function testUploadRejectsMoreThanFiftyDeposits(): void
    {
        $this->post('/submit', [
            'access_key' => self::PLUGIN_KEY,
            'deposits' => array_fill(0, 51, ['id' => 1]),
        ]);

        $this->assertResponseCode(400);
        $this->assertJsonStringEqualsJsonString(
            '{"error":{"code":"too_many_deposits",'
            . '"message":"An upload shall contain at most 50 deposits."}}',
            (string)$this->_response->getBody(),
        );
    }
}
