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
        $connection = ConnectionManager::get('test');
        $connection->delete('accounts', ['email' => self::ACCOUNT_EMAIL]);
        $connection->delete('bodies', ['system_name' => 'Test System']);

        parent::tearDown();
    }

    public function testValidAccessKeyCanUpload(): void
    {
        $fixturePath = dirname(__DIR__, 2) . '/Fixture/files/rhinospotter-single-user-upload.json';
        $fixture = file_get_contents($fixturePath);
        $this->assertNotFalse($fixture);
        $deposit = json_decode($fixture, true, flags: JSON_THROW_ON_ERROR);
        $payload = [
            'access_key' => self::PLUGIN_KEY,
            'deposits' => [$deposit],
        ];
        for ($attempt = 0; $attempt < 2; $attempt++) {
            $this->requestAsJson();
            $this->post(
                '/submit',
                (string)json_encode(
                    $payload,
                    JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION,
                ),
            );

            $this->assertResponseOk();
            $this->assertContentType('application/json');
            $this->assertHeader('Cache-Control', 'no-store');
            $this->assertJsonStringEqualsJsonString(
                '{"rev":0,"deposits":[],"more":false}',
                (string)$this->_response->getBody(),
            );
        }

        $connection = ConnectionManager::get('test');
        $stored = $connection->selectQuery()
            ->select('*')
            ->from('deposits')
            ->where([
                'deposit_type' => 'source',
                'plugin_deposit_id' => $deposit['id'],
            ])
            ->execute()
            ->fetchAll('assoc');
        $this->assertCount(1, $stored);
        $this->assertSame(3, (int)$stored[0]['location_key']);
        $this->assertSame('Monazite', $stored[0]['commodity']);
        $this->assertSame(5, (int)$stored[0]['rigs']);
        $this->assertSame('Fixture Commander', $stored[0]['attribution']);
        $this->assertSame('2026-12-18 09:20:30', $stored[0]['depleted_at']);
        $this->assertSame('2026-12-19 10:21:31', $stored[0]['source_updated_at']);
        $this->assertSame(
            $deposit,
            json_decode(
                (string)$stored[0]['payload_snapshot'],
                true,
                flags: JSON_THROW_ON_ERROR,
            ),
        );

        $bodies = $connection->selectQuery()
            ->select('*')
            ->from('bodies')
            ->where(['system_name' => 'Test System'])
            ->execute()
            ->fetchAll('assoc');
        $this->assertCount(1, $bodies);
        $this->assertSame($deposit['body'], $bodies[0]['name']);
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

    public function testUploadRejectsMalformedDateTimeWithoutPartialWrite(): void
    {
        $payload = [
            'access_key' => self::PLUGIN_KEY,
            'deposits' => [
                [
                    'id' => 1,
                    'system' => 'Test System',
                    'body' => 'Test System 1',
                    'commander' => 'Fixture Commander',
                ],
                [
                    'id' => 2,
                    'system' => 'Test System',
                    'body' => 'Test System 2',
                    'commander' => 'Fixture Commander',
                    'marked_at' => 'not-a-date',
                ],
            ],
        ];
        $this->requestAsJson();
        $this->post('/submit', (string)json_encode($payload, JSON_THROW_ON_ERROR));

        $this->assertResponseCode(400);
        $this->assertJsonStringEqualsJsonString(
            '{"error":{"code":"invalid_deposit",'
            . '"message":"The marked_at field shall be a valid date and time.",'
            . '"index":1}}',
            (string)$this->_response->getBody(),
        );

        $deposits = ConnectionManager::get('test')
            ->selectQuery()
            ->select(['id'])
            ->from('deposits')
            ->execute()
            ->fetchAll('assoc');
        $this->assertSame([], $deposits);
    }
}
