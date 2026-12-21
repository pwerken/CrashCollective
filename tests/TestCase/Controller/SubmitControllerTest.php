<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller;

use App\Model\Service\SourceBookmarkRemover;
use App\Security\PluginKeyDigest;
use Cake\Chronos\Chronos;
use Cake\Core\Configure;
use Cake\Datasource\ConnectionManager;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;

class SubmitControllerTest extends TestCase
{
    use IntegrationTestTrait;

    private const ACCOUNT_EMAIL = 'submit-development@example.test';
    private const PLUGIN_KEY = 'submit-development-test-key';
    private const SECOND_ACCOUNT_EMAIL = 'submit-second-development@example.test';
    private const SECOND_PLUGIN_KEY = 'submit-second-development-test-key';
    private mixed $developmentAccountEmail;
    private mixed $developmentCommander;
    private mixed $developmentPluginKey;
    private mixed $debug;
    private mixed $testNow;

    protected function setUp(): void
    {
        parent::setUp();

        $this->developmentAccountEmail = Configure::read(
            'CrashCollective.developmentAccountEmail',
        );
        $this->developmentCommander = Configure::read(
            'CrashCollective.developmentCommanderDisplayName',
        );
        $this->developmentPluginKey = Configure::read(
            'CrashCollective.developmentPluginKey',
        );
        $this->debug = Configure::read('debug');
        $this->testNow = Chronos::getTestNow();
        Configure::write('debug', true);
        Configure::write('CrashCollective.developmentAccountEmail', self::ACCOUNT_EMAIL);
        Configure::write(
            'CrashCollective.developmentCommanderDisplayName',
            'Development Commander',
        );
        Configure::write('CrashCollective.developmentPluginKey', self::PLUGIN_KEY);

        $connection = ConnectionManager::get('test');
        $connection->delete('accounts', ['email' => self::ACCOUNT_EMAIL]);
        $connection->delete('accounts', ['email' => self::SECOND_ACCOUNT_EMAIL]);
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
        $connection->delete('accounts', ['email' => self::SECOND_ACCOUNT_EMAIL]);
        $connection->delete('bodies', ['system' => 'Test System']);
        Configure::write(
            'CrashCollective.developmentAccountEmail',
            $this->developmentAccountEmail,
        );
        Configure::write(
            'CrashCollective.developmentCommanderDisplayName',
            $this->developmentCommander,
        );
        Configure::write(
            'CrashCollective.developmentPluginKey',
            $this->developmentPluginKey,
        );
        Configure::write('debug', $this->debug);
        Chronos::setTestNow($this->testNow);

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
            $response = json_decode(
                (string)$this->_response->getBody(),
                true,
                flags: JSON_THROW_ON_ERROR,
            );
            $this->assertSame(1, $response['rev']);
            $this->assertFalse($response['more']);
            $this->assertCount(1, $response['deposits']);
            $this->assertSame('Fixture Commander', $response['deposits'][0]['spotted_by']);
            $this->assertSame($deposit['future_field'], $response['deposits'][0]['future_field']);
            $serverDepositId = $response['deposits'][0]['id'];
            $this->assertIsInt($serverDepositId);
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
        $this->assertSame(3, (int)$stored[0]['location']);
        $this->assertSame('Monazite', $stored[0]['material']);
        $this->assertSame(5, (int)$stored[0]['rigs']);
        $this->assertSame('Fixture Commander', $stored[0]['commander']);
        $this->assertSame('2026-12-18 09:20:30', $stored[0]['depleted_at']);
        $this->assertSame('2026-12-19 10:21:31', $stored[0]['updated_at']);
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
            ->where(['system' => 'Test System'])
            ->execute()
            ->fetchAll('assoc');
        $this->assertCount(1, $bodies);
        $this->assertSame($deposit['body'], $bodies[0]['body']);

        $events = $connection->selectQuery()
            ->select(['id'])
            ->from('plugin_feed_events')
            ->where(['account_id' => $this->developmentAccountId()])
            ->execute()
            ->fetchAll('assoc');
        $this->assertCount(1, $events);

        foreach ([0, 0, 1, 0] as $cursor) {
            $this->requestAsJson();
            $this->post('/submit', (string)json_encode([
                'access_key' => self::PLUGIN_KEY,
                'deposits' => [],
                'after' => $cursor,
            ], JSON_THROW_ON_ERROR));

            $this->assertResponseOk();
            $response = json_decode(
                (string)$this->_response->getBody(),
                true,
                flags: JSON_THROW_ON_ERROR,
            );
            $this->assertSame(1, $response['rev']);
            $this->assertFalse($response['more']);
            if ($cursor === 0) {
                $this->assertCount(1, $response['deposits']);
                $this->assertSame($serverDepositId, $response['deposits'][0]['id']);
            } else {
                $this->assertSame([], $response['deposits']);
            }
        }
    }

    public function testCurrentProtocolFixturesRetainAllUploadedValues(): void
    {
        $deposits = $this->compatibilityDeposits();

        $this->upload($deposits);
        $this->assertResponseOk();

        $response = json_decode(
            (string)$this->_response->getBody(),
            true,
            flags: JSON_THROW_ON_ERROR,
        );
        $this->assertCount(count($deposits), $response['deposits']);

        foreach ($deposits as $index => $deposit) {
            $returned = $response['deposits'][$index];
            $serverId = $returned['id'];
            $this->assertIsInt($serverId);
            $this->assertSame(
                array_replace(
                    $deposit,
                    ['id' => $serverId, 'spotted_by' => $deposit['commander']],
                ),
                $returned,
            );

            $stored = ConnectionManager::get('test')
                ->selectQuery()
                ->select(['payload_snapshot'])
                ->from('deposits')
                ->where([
                    'account_id' => $this->developmentAccountId(),
                    'plugin_deposit_id' => $deposit['id'],
                ])
                ->execute()
                ->fetch('assoc');
            $this->assertIsArray($stored);
            $this->assertSame(
                $deposit,
                json_decode(
                    (string)$stored['payload_snapshot'],
                    true,
                    flags: JSON_THROW_ON_ERROR,
                ),
            );
        }
    }

    public function testUploadRestartAndCursorRetryRecoverStableRows(): void
    {
        $fixturePath = dirname(__DIR__, 2) . '/Fixture/files/rhinospotter-single-user-upload.json';
        $fixture = file_get_contents($fixturePath);
        $this->assertNotFalse($fixture);
        $deposit = json_decode($fixture, true, flags: JSON_THROW_ON_ERROR);

        $this->upload([$deposit]);
        $this->assertResponseOk();
        $upload = json_decode(
            (string)$this->_response->getBody(),
            true,
            flags: JSON_THROW_ON_ERROR,
        );
        $serverDepositId = $upload['deposits'][0]['id'];

        $restartedApplication = $this->createApp();
        $restartedApplication->bootstrap();
        unset($restartedApplication);

        $firstPage = $this->probe(0);
        $this->assertSame(1, $firstPage['rev']);
        $this->assertFalse($firstPage['more']);
        $this->assertCount(1, $firstPage['deposits']);
        $this->assertSame($serverDepositId, $firstPage['deposits'][0]['id']);

        $retriedPage = $this->probe(0);
        $this->assertSame($firstPage, $retriedPage);

        $nextPage = $this->probe($firstPage['rev']);
        $this->assertSame(1, $nextPage['rev']);
        $this->assertSame([], $nextPage['deposits']);
        $this->assertFalse($nextPage['more']);

        $this->assertCount(1, ConnectionManager::get('test')
            ->selectQuery()
            ->select(['id'])
            ->from('deposits')
            ->where([
                'deposit_type' => 'source',
                'plugin_deposit_id' => $deposit['id'],
            ])
            ->execute()
            ->fetchAll('assoc'));
        $this->assertCount(1, ConnectionManager::get('test')
            ->selectQuery()
            ->select(['id'])
            ->from('plugin_feed_events')
            ->where(['account_id' => $this->developmentAccountId()])
            ->execute()
            ->fetchAll('assoc'));
    }

    public function testChangedUploadCreatesOneRevisionAndKeepsServerId(): void
    {
        $fixturePath = dirname(__DIR__, 2) . '/Fixture/files/rhinospotter-single-user-upload.json';
        $fixture = file_get_contents($fixturePath);
        $this->assertNotFalse($fixture);
        $deposit = json_decode($fixture, true, flags: JSON_THROW_ON_ERROR);

        $this->upload([$deposit]);
        $initialResponse = json_decode(
            (string)$this->_response->getBody(),
            true,
            flags: JSON_THROW_ON_ERROR,
        );
        $serverDepositId = $initialResponse['deposits'][0]['id'];

        $deposit['amount'] = 'Very high';
        $this->upload([$deposit]);
        $this->assertResponseOk();
        $this->upload([$deposit]);
        $this->assertResponseOk();

        $response = json_decode(
            (string)$this->_response->getBody(),
            true,
            flags: JSON_THROW_ON_ERROR,
        );
        $this->assertSame(2, $response['rev']);
        $this->assertCount(1, $response['deposits']);
        $this->assertSame($serverDepositId, $response['deposits'][0]['id']);

        $this->requestAsJson();
        $this->post('/submit', (string)json_encode([
            'access_key' => self::PLUGIN_KEY,
            'deposits' => [],
            'after' => 1,
        ], JSON_THROW_ON_ERROR));

        $this->assertResponseOk();
        $changes = json_decode(
            (string)$this->_response->getBody(),
            true,
            flags: JSON_THROW_ON_ERROR,
        );
        $this->assertSame(2, $changes['rev']);
        $this->assertCount(1, $changes['deposits']);
        $this->assertSame($serverDepositId, $changes['deposits'][0]['id']);
        $this->assertSame('Very high', $changes['deposits'][0]['amount']);

        $events = ConnectionManager::get('test')
            ->selectQuery()
            ->select(['revision', 'server_id'])
            ->from('plugin_feed_events')
            ->where(['account_id' => $this->developmentAccountId()])
            ->execute()
            ->fetchAll('assoc');
        $this->assertCount(1, $events);
        $this->assertSame(2, (int)$events[0]['revision']);
        $this->assertSame($serverDepositId, (int)$events[0]['server_id']);

        $account = ConnectionManager::get('test')
            ->selectQuery()
            ->select(['plugin_feed_revision'])
            ->from('accounts')
            ->where(['id' => $this->developmentAccountId()])
            ->execute()
            ->fetch('assoc');
        $this->assertNotFalse($account);
        $this->assertSame(2, (int)$account['plugin_feed_revision']);
    }

    public function testOlderUploadCannotOverwriteNewerSourceState(): void
    {
        $deposit = $this->fixtureDeposit();
        $this->upload([$deposit]);
        $this->assertResponseOk();
        $initialResponse = json_decode(
            (string)$this->_response->getBody(),
            true,
            flags: JSON_THROW_ON_ERROR,
        );

        $deposit['body'] = 'Renamed body from stale upload';
        $deposit['amount'] = 'Low';
        $deposit['updated_at'] = '2026-12-18T11:21:31+01:00';
        $this->upload([$deposit]);
        $this->assertResponseOk();
        $staleResponse = json_decode(
            (string)$this->_response->getBody(),
            true,
            flags: JSON_THROW_ON_ERROR,
        );

        $stored = ConnectionManager::get('test')
            ->selectQuery()
            ->select(['amount', 'updated_at', 'body_record_id'])
            ->from('deposits')
            ->where(['plugin_deposit_id' => $deposit['id']])
            ->execute()
            ->fetch('assoc');
        $body = ConnectionManager::get('test')
            ->selectQuery()
            ->select(['body'])
            ->from('bodies')
            ->where(['id' => $stored['body_record_id']])
            ->execute()
            ->fetch('assoc');

        $this->assertSame('High', $stored['amount']);
        $this->assertSame('2026-12-19 10:21:31', $stored['updated_at']);
        $this->assertSame('Test System 2 C', $body['body']);
        $this->assertSame($initialResponse['rev'], $staleResponse['rev']);
        $this->assertCount(1, ConnectionManager::get('test')
            ->selectQuery()
            ->select(['id'])
            ->from('plugin_feed_events')
            ->execute()
            ->fetchAll('assoc'));
    }

    public function testSourceUpdateTimestampOutranksReceiptOrder(): void
    {
        $deposit = $this->fixtureDeposit();
        $deposit['updated_at'] = null;
        $this->uploadAt('2026-12-21 10:00:00', [$deposit]);
        $this->assertResponseOk();

        $deposit['amount'] = 'Very high';
        $deposit['updated_at'] = '2026-12-19T11:21:31+01:00';
        $this->uploadAt('2026-12-21 10:01:00', [$deposit]);
        $this->assertResponseOk();
        $this->assertSame('Very high', $this->storedSourceValue('amount'));

        $deposit['amount'] = 'Low';
        $deposit['updated_at'] = null;
        $this->uploadAt('2026-12-21 10:02:00', [$deposit]);
        $this->assertResponseOk();
        $this->assertSame('Very high', $this->storedSourceValue('amount'));
        $this->assertSame(
            '2026-12-19 10:21:31',
            $this->storedSourceValue('updated_at'),
        );
    }

    public function testEqualUpdateTimestampUsesLatestReceipt(): void
    {
        $deposit = $this->fixtureDeposit();
        $this->uploadAt('2026-12-21 10:00:00', [$deposit]);
        $this->assertResponseOk();

        $deposit['amount'] = 'Very high';
        $this->uploadAt('2026-12-21 10:02:00', [$deposit]);
        $this->assertResponseOk();
        $this->assertSame('Very high', $this->storedSourceValue('amount'));

        $deposit['amount'] = 'Low';
        $this->uploadAt('2026-12-21 10:01:00', [$deposit]);
        $this->assertResponseOk();
        $this->assertSame('Very high', $this->storedSourceValue('amount'));
        $this->assertSame(
            '2026-12-21 10:02:00',
            $this->storedSourceValue('received_at'),
        );
    }

    public function testNullUpdateTimestampsUseLatestReceipt(): void
    {
        $deposit = $this->fixtureDeposit();
        $deposit['updated_at'] = null;
        $this->uploadAt('2026-12-21 10:00:00', [$deposit]);
        $this->assertResponseOk();

        $deposit['amount'] = 'Very high';
        $this->uploadAt('2026-12-21 10:02:00', [$deposit]);
        $this->assertResponseOk();
        $this->assertSame('Very high', $this->storedSourceValue('amount'));

        $deposit['amount'] = 'Low';
        $this->uploadAt('2026-12-21 10:01:00', [$deposit]);
        $this->assertResponseOk();
        $this->assertSame('Very high', $this->storedSourceValue('amount'));
        $this->assertSame(
            '2026-12-21 10:02:00',
            $this->storedSourceValue('received_at'),
        );
    }

    public function testProbeRejectsInvalidAndFutureCursors(): void
    {
        foreach ([-1, 'not-a-cursor', 1] as $cursor) {
            $this->requestAsJson();
            $this->post('/submit', (string)json_encode([
                'access_key' => self::PLUGIN_KEY,
                'deposits' => [],
                'after' => $cursor,
            ], JSON_THROW_ON_ERROR));

            $this->assertResponseCode(400);
            $response = json_decode(
                (string)$this->_response->getBody(),
                true,
                flags: JSON_THROW_ON_ERROR,
            );
            $this->assertSame('invalid_after', $response['error']['code']);
        }
    }

    public function testDownloadRevisionsAreScopedToTheAuthenticatedAccount(): void
    {
        $connection = ConnectionManager::get('test');
        $connection->insert('accounts', [
            'email' => self::SECOND_ACCOUNT_EMAIL,
            'attribution_enabled' => false,
            'commander_display_name' => 'Second Commander',
            'plugin_key_digest' => PluginKeyDigest::hash(self::SECOND_PLUGIN_KEY),
            'plugin_key_issued_at' => '2026-12-20 00:00:00',
            'created_at' => '2026-12-20 00:00:00',
            'updated_at' => '2026-12-20 00:00:00',
        ]);
        $fixturePath = dirname(__DIR__, 2) . '/Fixture/files/rhinospotter-single-user-upload.json';
        $fixture = file_get_contents($fixturePath);
        $this->assertNotFalse($fixture);
        $deposit = json_decode($fixture, true, flags: JSON_THROW_ON_ERROR);
        $this->upload([$deposit]);

        $this->requestAsJson();
        $this->post('/submit', (string)json_encode([
            'access_key' => self::SECOND_PLUGIN_KEY,
            'deposits' => [],
            'after' => 0,
        ], JSON_THROW_ON_ERROR));

        $this->assertResponseOk();
        $response = json_decode(
            (string)$this->_response->getBody(),
            true,
            flags: JSON_THROW_ON_ERROR,
        );
        $this->assertSame(0, $response['rev']);
        $this->assertSame([], $response['deposits']);
    }

    public function testProbePagesChangesWithoutSkippingRows(): void
    {
        $fixturePath = dirname(__DIR__, 2) . '/Fixture/files/rhinospotter-single-user-upload.json';
        $fixture = file_get_contents($fixturePath);
        $this->assertNotFalse($fixture);
        $template = json_decode($fixture, true, flags: JSON_THROW_ON_ERROR);
        $deposits = [];
        for ($id = 1; $id <= 51; $id++) {
            $deposit = $template;
            $deposit['id'] = $id;
            $deposits[] = $deposit;
        }

        $this->upload(array_slice($deposits, 0, 50));
        $this->assertResponseOk();
        $this->upload([end($deposits)]);
        $this->assertResponseOk();

        $firstPage = $this->probe(0);
        $this->assertSame(50, $firstPage['rev']);
        $this->assertTrue($firstPage['more']);
        $this->assertCount(50, $firstPage['deposits']);

        $secondPage = $this->probe($firstPage['rev']);
        $this->assertSame(51, $secondPage['rev']);
        $this->assertFalse($secondPage['more']);
        $this->assertCount(1, $secondPage['deposits']);

        $retriedPage = $this->probe(0);
        $this->assertSame($firstPage['deposits'], $retriedPage['deposits']);
    }

    public function testEmptyProbeDefaultsToInitialCursor(): void
    {
        $this->requestAsJson();
        $this->post('/submit', (string)json_encode([
            'access_key' => self::PLUGIN_KEY,
            'deposits' => [],
        ], JSON_THROW_ON_ERROR));

        $this->assertResponseOk();
        $this->assertJsonStringEqualsJsonString(
            '{"rev":0,"deposits":[],"more":false}',
            (string)$this->_response->getBody(),
        );
    }

    public function testProbeKeepsMoreFalseAtExactPageBoundary(): void
    {
        $deposits = $this->numberedFixtureDeposits(50);
        $this->upload($deposits);
        $this->assertResponseOk();

        $page = $this->probe(0);

        $this->assertSame(50, $page['rev']);
        $this->assertCount(50, $page['deposits']);
        $this->assertFalse($page['more']);
    }

    public function testReloadReturnsCurrentStateAcrossPageBoundaries(): void
    {
        $deposits = $this->numberedFixtureDeposits(51);
        $this->upload(array_slice($deposits, 0, 50));
        $this->assertResponseOk();
        $this->upload([end($deposits)]);
        $this->assertResponseOk();

        $updated = $deposits[0];
        $updated['amount'] = 'Very high';
        $updated['updated_at'] = '2026-12-21T12:00:00+00:00';
        $this->upload([$updated]);
        $this->assertResponseOk();
        $updateResponse = json_decode(
            (string)$this->_response->getBody(),
            true,
            flags: JSON_THROW_ON_ERROR,
        );
        $updatedServerId = $updateResponse['deposits'][0]['id'];

        $firstPage = $this->probe(0);
        $secondPage = $this->probe($firstPage['rev']);

        $this->assertCount(50, $firstPage['deposits']);
        $this->assertTrue($firstPage['more']);
        $this->assertCount(1, $secondPage['deposits']);
        $this->assertFalse($secondPage['more']);
        $this->assertSame(52, $secondPage['rev']);

        $reloaded = array_merge($firstPage['deposits'], $secondPage['deposits']);
        $this->assertCount(51, $reloaded);
        $this->assertCount(51, array_unique(array_column($reloaded, 'id')));
        $updatedRow = array_values(array_filter(
            $reloaded,
            static fn(array $row): bool => $row['id'] === $updatedServerId,
        ));
        $this->assertCount(1, $updatedRow);
        $this->assertSame('Very high', $updatedRow[0]['amount']);
    }

    public function testMultipleInstallationsKeepIndependentCursorsAndServerId(): void
    {
        $deposit = $this->fixtureDeposit();
        $this->upload([$deposit]);
        $this->assertResponseOk();
        $initialUpload = json_decode(
            (string)$this->_response->getBody(),
            true,
            flags: JSON_THROW_ON_ERROR,
        );
        $serverId = $initialUpload['deposits'][0]['id'];

        $firstInstallation = $this->probe(0);
        $this->assertSame(1, $firstInstallation['rev']);
        $this->assertSame($serverId, $firstInstallation['deposits'][0]['id']);

        $deposit['amount'] = 'Very high';
        $deposit['updated_at'] = '2026-12-21T12:00:00+00:00';
        $this->upload([$deposit]);
        $this->assertResponseOk();
        $updatedUpload = json_decode(
            (string)$this->_response->getBody(),
            true,
            flags: JSON_THROW_ON_ERROR,
        );
        $this->assertSame($serverId, $updatedUpload['deposits'][0]['id']);

        $firstInstallationUpdate = $this->probe($firstInstallation['rev']);
        $this->assertSame(2, $firstInstallationUpdate['rev']);
        $this->assertCount(1, $firstInstallationUpdate['deposits']);
        $this->assertSame($serverId, $firstInstallationUpdate['deposits'][0]['id']);
        $this->assertSame('Very high', $firstInstallationUpdate['deposits'][0]['amount']);

        $secondInstallation = $this->probe(0);
        $this->assertSame(2, $secondInstallation['rev']);
        $this->assertCount(1, $secondInstallation['deposits']);
        $this->assertSame(
            $firstInstallationUpdate['deposits'],
            $secondInstallation['deposits'],
        );

        $firstInstallationRetry = $this->probe(1);
        $this->assertSame($firstInstallationUpdate, $firstInstallationRetry);
    }

    public function testRemovedSourcePublishesFeatureGatedTombstone(): void
    {
        $deposit = $this->fixtureDeposit();
        $this->upload([$deposit]);
        $this->assertResponseOk();
        $upload = json_decode(
            (string)$this->_response->getBody(),
            true,
            flags: JSON_THROW_ON_ERROR,
        );
        $serverId = $upload['deposits'][0]['id'];

        $account = $this->getTableLocator()
            ->get('Accounts')
            ->findByPluginKey(self::PLUGIN_KEY);
        $this->assertNotNull($account);
        $this->assertTrue((new SourceBookmarkRemover())->remove($account, $serverId));
        $this->assertFalse((new SourceBookmarkRemover())->remove($account, $serverId));

        $stored = ConnectionManager::get('test')
            ->selectQuery()
            ->select(['removed_at'])
            ->from('deposits')
            ->where(['id' => $serverId])
            ->execute()
            ->fetch('assoc');
        $this->assertIsArray($stored);
        $this->assertNotNull($stored['removed_at']);

        $event = ConnectionManager::get('test')
            ->selectQuery()
            ->select(['revision', 'change_type', 'payload_snapshot'])
            ->from('plugin_feed_events')
            ->where(['server_id' => $serverId])
            ->execute()
            ->fetch('assoc');
        $this->assertIsArray($event);
        $this->assertSame(2, (int)$event['revision']);
        $this->assertSame('deleted', $event['change_type']);
        $this->assertSame(
            ['id' => $serverId, 'deleted' => true],
            json_decode(
                (string)$event['payload_snapshot'],
                true,
                flags: JSON_THROW_ON_ERROR,
            ),
        );

        $legacyClient = $this->probe(1);
        $this->assertSame(2, $legacyClient['rev']);
        $this->assertSame([], $legacyClient['deposits']);
        $this->assertFalse($legacyClient['more']);

        $deletedClient = $this->probeWithFeatures(1, ['deleted']);
        $this->assertSame(2, $deletedClient['rev']);
        $this->assertSame(
            [['id' => $serverId, 'deleted' => true]],
            $deletedClient['deposits'],
        );
        $this->assertFalse($deletedClient['more']);
    }

    public function testFeedCompactionRetainsTombstonesForDelayedCursors(): void
    {
        $deposit = $this->fixtureDeposit();
        $this->upload([$deposit]);
        $this->assertResponseOk();
        $upload = json_decode(
            (string)$this->_response->getBody(),
            true,
            flags: JSON_THROW_ON_ERROR,
        );
        $serverId = $upload['deposits'][0]['id'];

        $deposit['amount'] = 'Very high';
        $deposit['updated_at'] = '2026-12-21T12:00:00+00:00';
        $this->upload([$deposit]);
        $this->assertResponseOk();

        $activeEvents = ConnectionManager::get('test')
            ->selectQuery()
            ->select(['revision', 'change_type'])
            ->from('plugin_feed_events')
            ->where(['server_id' => $serverId])
            ->execute()
            ->fetchAll('assoc');
        $this->assertCount(1, $activeEvents);
        $this->assertSame(2, (int)$activeEvents[0]['revision']);
        $this->assertSame('upsert', $activeEvents[0]['change_type']);

        $account = $this->getTableLocator()
            ->get('Accounts')
            ->findByPluginKey(self::PLUGIN_KEY);
        $this->assertNotNull($account);
        $this->assertTrue((new SourceBookmarkRemover())->remove($account, $serverId));

        $deposit['amount'] = 'Medium';
        $deposit['updated_at'] = '2026-12-21T13:00:00+00:00';
        $this->upload([$deposit]);
        $this->assertResponseOk();

        $events = ConnectionManager::get('test')
            ->selectQuery()
            ->select(['revision', 'change_type', 'payload_snapshot'])
            ->from('plugin_feed_events')
            ->where(['server_id' => $serverId])
            ->orderBy(['revision' => 'ASC'])
            ->execute()
            ->fetchAll('assoc');
        $this->assertSame(
            ['deleted', 'upsert'],
            array_column($events, 'change_type'),
        );
        $this->assertSame(
            [3, 4],
            array_map(
                static fn(array $event): int => (int)$event['revision'],
                $events,
            ),
        );

        $delayedClient = $this->probeWithFeatures(2, ['deleted']);
        $this->assertSame(4, $delayedClient['rev']);
        $this->assertCount(2, $delayedClient['deposits']);
        $this->assertSame(
            ['deleted' => true],
            ['deleted' => $delayedClient['deposits'][0]['deleted']],
        );
        $this->assertSame($serverId, $delayedClient['deposits'][0]['id']);
        $this->assertSame($serverId, $delayedClient['deposits'][1]['id']);
        $this->assertSame('Medium', $delayedClient['deposits'][1]['amount']);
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

    public function testDevelopmentAccessKeyCannotUploadOutsideDebugMode(): void
    {
        Configure::write('CrashCollective.developmentAccountEmail', '');
        Configure::write('CrashCollective.developmentCommanderDisplayName', '');
        Configure::write('CrashCollective.developmentPluginKey', '');
        Configure::write('debug', false);

        $this->post('/submit', [
            'access_key' => self::PLUGIN_KEY,
            'deposits' => [],
        ]);

        $this->assertResponseCode(401);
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

    public function testUploadRejectsInvalidPluginDepositIdWithoutWrite(): void
    {
        foreach ([null, '73', 73.5, true] as $invalidId) {
            $this->upload([
                [
                    'id' => $invalidId,
                    'system' => 'Test System',
                    'body' => 'Test System 1',
                    'commander' => 'Fixture Commander',
                ],
            ]);

            $this->assertResponseCode(400);
            $this->assertJsonStringEqualsJsonString(
                '{"error":{"code":"invalid_deposit",'
                . '"message":"The id field shall be an integer.",'
                . '"index":0}}',
                (string)$this->_response->getBody(),
            );
        }

        $this->upload([
            [
                'system' => 'Test System',
                'body' => 'Test System 1',
                'commander' => 'Fixture Commander',
            ],
        ]);
        $this->assertResponseCode(400);

        $deposits = ConnectionManager::get('test')
            ->selectQuery()
            ->select(['id'])
            ->from('deposits')
            ->execute()
            ->fetchAll('assoc');
        $this->assertSame([], $deposits);
    }

    public function testUploadRejectsFieldsThatRequireMarshallingCoercion(): void
    {
        $invalidFields = [
            ['location' => '3', 'message' => 'The location field shall be an integer.'],
            ['rigs' => 5.5, 'message' => 'The rigs field shall be an integer.'],
            [
                'planet_radius' => 1500.5,
                'message' => 'The planet_radius field shall be an integer.',
            ],
            ['latitude' => 91, 'message' => 'The latitude field shall be a number.'],
            ['depleted' => 1, 'message' => 'The depleted field shall be a boolean.'],
            ['material' => 42, 'message' => 'The material field shall be a string.'],
        ];

        foreach ($invalidFields as $invalidField) {
            $message = $invalidField['message'];
            unset($invalidField['message']);
            $this->upload([array_merge([
                'id' => 1,
                'system' => 'Test System',
                'body' => 'Test System 1',
            ], $invalidField)]);

            $this->assertResponseCode(400);
            $this->assertJsonStringEqualsJsonString(
                (string)json_encode([
                    'error' => [
                        'code' => 'invalid_deposit',
                        'message' => $message,
                        'index' => 0,
                    ],
                ], JSON_THROW_ON_ERROR),
                (string)$this->_response->getBody(),
            );
        }

        $this->assertSame([], ConnectionManager::get('test')
            ->selectQuery()
            ->select(['id'])
            ->from('deposits')
            ->execute()
            ->fetchAll('assoc'));
    }

    public function testUploadRejectsDuplicatePluginDepositIdWithoutWrite(): void
    {
        $this->upload([
            [
                'id' => 1,
                'system' => 'Test System',
                'body' => 'Test System 1',
                'commander' => 'Fixture Commander',
            ],
            [
                'id' => 1,
                'system' => 'Test System',
                'body' => 'Test System 2',
                'commander' => 'Fixture Commander',
            ],
        ]);

        $this->assertResponseCode(400);
        $this->assertJsonStringEqualsJsonString(
            '{"error":{"code":"invalid_deposit",'
            . '"message":"The id field shall occur only once in an upload.",'
            . '"index":1}}',
            (string)$this->_response->getBody(),
        );
        $this->assertSame([], ConnectionManager::get('test')
            ->selectQuery()
            ->select(['id'])
            ->from('deposits')
            ->execute()
            ->fetchAll('assoc'));
    }

    public function testUploadRejectsEmptyBodyIdentityWithoutWrite(): void
    {
        $invalidDeposits = [
            [
                'id' => 1,
                'body' => 'Test System 1',
                'commander' => 'Fixture Commander',
            ],
            [
                'id' => 2,
                'system' => 'Test System',
                'commander' => 'Fixture Commander',
            ],
            [
                'id' => 3,
                'system' => '',
                'body' => 'Test System 3',
                'commander' => 'Fixture Commander',
            ],
            [
                'id' => 4,
                'system' => 'Test System',
                'body' => '',
                'commander' => 'Fixture Commander',
            ],
        ];
        foreach ($invalidDeposits as $deposit) {
            $this->upload([$deposit]);

            $this->assertResponseCode(400);
            $response = json_decode(
                (string)$this->_response->getBody(),
                true,
                flags: JSON_THROW_ON_ERROR,
            );
            $this->assertSame('invalid_deposit', $response['error']['code']);
        }

        $this->assertSame([], ConnectionManager::get('test')
            ->selectQuery()
            ->select(['id'])
            ->from('bodies')
            ->execute()
            ->fetchAll('assoc'));
    }

    public function testSourceDepositRuleRequiresExistingAccount(): void
    {
        $deposit = $this->getTableLocator()->get('Deposits')->newEntity([
            'deposit_type' => 'source',
            'account_id' => 999999,
            'plugin_deposit_id' => 1,
            'body_record_id' => 1,
            'location' => 0,
            'commander' => 'Fixture Commander',
            'received_at' => '2026-12-20 00:00:00',
        ]);

        $this->assertFalse($this->getTableLocator()->get('Deposits')->save($deposit));
        $this->assertArrayHasKey('account_id', $deposit->getErrors());
    }

    public function testSourceDepositRuleRequiresPluginId(): void
    {
        $deposit = $this->getTableLocator()->get('Deposits')->newEntity([
            'deposit_type' => 'source',
            'account_id' => $this->developmentAccountId(),
            'plugin_deposit_id' => null,
            'body_record_id' => 1,
            'location' => 0,
            'commander' => 'Fixture Commander',
            'received_at' => '2026-12-20 00:00:00',
        ]);

        $this->assertFalse($this->getTableLocator()->get('Deposits')->save($deposit));
        $this->assertArrayHasKey('plugin_deposit_id', $deposit->getErrors());
    }

    public function testUploadedBookmarkAppearsInSynchronizationList(): void
    {
        $fixturePath = dirname(__DIR__, 2) . '/Fixture/files/rhinospotter-single-user-upload.json';
        $fixture = file_get_contents($fixturePath);
        $this->assertNotFalse($fixture);
        $deposit = json_decode($fixture, true, flags: JSON_THROW_ON_ERROR);
        $this->upload([$deposit]);
        $this->assertResponseOk();

        $this->get('/api/v1/bookmarks');

        $this->assertResponseOk();
        $this->assertContentType('application/json');
        $response = json_decode(
            (string)$this->_response->getBody(),
            true,
            flags: JSON_THROW_ON_ERROR,
        );
        $this->assertCount(1, $response['data']['bookmarks']);
        $this->assertSame('Test System', $response['data']['bookmarks'][0]['system']);
        $this->assertSame('Monazite', $response['data']['bookmarks'][0]['material']);
        $this->assertSame(
            1,
            $response['data']['status']['bookmark_count'],
        );
        $this->assertSame(
            1,
            $response['data']['status']['download_revision'],
        );
        $this->assertNotNull($response['data']['status']['latest_upload_at']);
        $this->assertArrayNotHasKey(
            'payload_snapshot',
            $response['data']['bookmarks'][0],
        );
        $this->assertArrayNotHasKey(
            'plugin_deposit_id',
            $response['data']['bookmarks'][0],
        );
    }

    public function testAddresslessBodyUsesBodyIdBeforeDisplayName(): void
    {
        $deposit = $this->fixtureDeposit();
        unset($deposit['system_address']);
        $deposit['body'] = 'Original body name';

        $this->upload([$deposit]);
        $this->assertResponseOk();

        $deposit['body'] = 'Renamed body';
        $deposit['updated_at'] = '2026-12-20T11:21:31+01:00';
        $this->upload([$deposit]);
        $this->assertResponseOk();

        $bodies = ConnectionManager::get('test')
            ->selectQuery()
            ->select(['id', 'body'])
            ->from('bodies')
            ->execute()
            ->fetchAll('assoc');

        $this->assertCount(1, $bodies);
        $this->assertSame('Renamed body', $bodies[0]['body']);
    }

    public function testSourceIdentityRetainsBodyAndLocationMatchingFields(): void
    {
        $deposit = $this->fixtureDeposit();

        $this->upload([$deposit]);
        $this->assertResponseOk();

        $stored = ConnectionManager::get('test')
            ->selectQuery()
            ->select([
                'deposit_type',
                'account_id',
                'plugin_deposit_id',
                'body_record_id',
                'location',
                'material',
                'latitude',
                'longitude',
                'planet_radius',
            ])
            ->from('deposits')
            ->where(['plugin_deposit_id' => $deposit['id']])
            ->execute()
            ->fetch('assoc');
        $this->assertIsArray($stored);
        $this->assertSame('source', $stored['deposit_type']);
        $this->assertSame($this->developmentAccountId(), (int)$stored['account_id']);
        $this->assertSame($deposit['id'], (int)$stored['plugin_deposit_id']);
        $this->assertSame($deposit['location'], (int)$stored['location']);
        $this->assertSame($deposit['material'], $stored['material']);
        $this->assertSame($deposit['latitude'], (float)$stored['latitude']);
        $this->assertSame($deposit['longitude'], (float)$stored['longitude']);
        $this->assertSame($deposit['planet_radius'], (float)$stored['planet_radius']);

        $body = ConnectionManager::get('test')
            ->selectQuery()
            ->select(['system_address', 'system', 'body_id', 'body'])
            ->from('bodies')
            ->where(['id' => $stored['body_record_id']])
            ->execute()
            ->fetch('assoc');
        $this->assertIsArray($body);
        $this->assertSame($deposit['system_address'], (int)$body['system_address']);
        $this->assertSame($deposit['system'], $body['system']);
        $this->assertSame($deposit['body_id'], (int)$body['body_id']);
        $this->assertSame($deposit['body'], $body['body']);
    }

    public function testCanonicalBodyIdsKeepOneBodyAcrossDisplayNameChanges(): void
    {
        $deposit = $this->fixtureDeposit();
        $this->upload([$deposit]);
        $this->assertResponseOk();
        $initialResponse = json_decode(
            (string)$this->_response->getBody(),
            true,
            flags: JSON_THROW_ON_ERROR,
        );

        $deposit['system'] = 'Renamed System';
        $deposit['body'] = 'Renamed Body';
        $deposit['commander'] = 'Renamed Commander';
        $deposit['updated_at'] = '2026-12-20T11:21:31+01:00';
        $this->upload([$deposit]);
        $this->assertResponseOk();
        $updatedResponse = json_decode(
            (string)$this->_response->getBody(),
            true,
            flags: JSON_THROW_ON_ERROR,
        );
        $this->assertSame(
            $initialResponse['deposits'][0]['id'],
            $updatedResponse['deposits'][0]['id'],
        );
        $this->assertSame(
            'Renamed Commander',
            $updatedResponse['deposits'][0]['spotted_by'],
        );

        $bodies = ConnectionManager::get('test')
            ->selectQuery()
            ->select(['id', 'system', 'body'])
            ->from('bodies')
            ->execute()
            ->fetchAll('assoc');
        $this->assertCount(1, $bodies);
        $this->assertSame('Renamed System', $bodies[0]['system']);
        $this->assertSame('Renamed Body', $bodies[0]['body']);

        $sources = ConnectionManager::get('test')
            ->selectQuery()
            ->select(['id', 'body_record_id', 'commander'])
            ->from('deposits')
            ->where(['deposit_type' => 'source'])
            ->execute()
            ->fetchAll('assoc');
        $this->assertCount(1, $sources);
        $this->assertSame((int)$bodies[0]['id'], (int)$sources[0]['body_record_id']);
        $this->assertSame('Renamed Commander', $sources[0]['commander']);
    }

    public function testBodyIdAndIdlessUploadsStaySeparate(): void
    {
        $deposit = $this->fixtureDeposit();
        $deposit['id'] = 1;
        $this->upload([$deposit]);
        $this->assertResponseOk();

        $deposit['id'] = 2;
        unset($deposit['body_id'], $deposit['system_address']);
        $deposit['updated_at'] = '2026-12-20T11:21:31+01:00';
        $this->upload([$deposit]);
        $this->assertResponseOk();

        $bodies = ConnectionManager::get('test')
            ->selectQuery()
            ->select(['system_address', 'body_id', 'system', 'body'])
            ->from('bodies')
            ->orderBy(['id' => 'ASC'])
            ->execute()
            ->fetchAll('assoc');
        $this->assertCount(2, $bodies);
        $this->assertNotNull($bodies[0]['system_address']);
        $this->assertNotNull($bodies[0]['body_id']);
        $this->assertNull($bodies[1]['system_address']);
        $this->assertNull($bodies[1]['body_id']);
    }

    public function testNumberedLocationsRemainSeparateSourceData(): void
    {
        $deposit = $this->fixtureDeposit();
        $deposit['id'] = 1;
        $deposit['location'] = 0;
        $this->upload([$deposit]);
        $this->assertResponseOk();

        $deposit['id'] = 2;
        $deposit['location'] = 8;
        $this->upload([$deposit]);
        $this->assertResponseOk();

        $sources = ConnectionManager::get('test')
            ->selectQuery()
            ->select(['plugin_deposit_id', 'location'])
            ->from('deposits')
            ->where(['deposit_type' => 'source'])
            ->orderBy(['plugin_deposit_id' => 'ASC'])
            ->execute()
            ->fetchAll('assoc');
        $this->assertSame([1, 2], array_map(
            static fn(array $source): int => (int)$source['plugin_deposit_id'],
            $sources,
        ));
        $this->assertSame([0, 8], array_map(
            static fn(array $source): int => (int)$source['location'],
            $sources,
        ));
    }

    /**
     * Upload deposits with the development plugin key.
     *
     * @param list<array<string, mixed>> $deposits Deposits to upload.
     * @return void
     */
    private function upload(array $deposits): void
    {
        $this->requestAsJson();
        $this->post('/submit', (string)json_encode([
            'access_key' => self::PLUGIN_KEY,
            'deposits' => $deposits,
        ], JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION));
    }

    /**
     * Upload deposits at a deterministic server receipt time.
     *
     * @param string $receivedAt Server receipt time.
     * @param list<array<string, mixed>> $deposits Deposits to upload.
     * @return void
     */
    private function uploadAt(string $receivedAt, array $deposits): void
    {
        Chronos::setTestNow(Chronos::parse($receivedAt));
        $this->upload($deposits);
    }

    /**
     * Read one value from the fixture source row.
     *
     * @param string $field Stored field.
     * @return mixed
     */
    private function storedSourceValue(string $field): mixed
    {
        $source = ConnectionManager::get('test')
            ->selectQuery()
            ->select([$field])
            ->from('deposits')
            ->where(['deposit_type' => 'source'])
            ->execute()
            ->fetch('assoc');
        $this->assertIsArray($source);

        return $source[$field];
    }

    /**
     * Read the representative upload fixture.
     *
     * @return array<string, mixed>
     */
    private function fixtureDeposit(): array
    {
        $fixturePath = dirname(__DIR__, 2) . '/Fixture/files/rhinospotter-single-user-upload.json';
        $fixture = file_get_contents($fixturePath);
        $this->assertNotFalse($fixture);

        return json_decode($fixture, true, flags: JSON_THROW_ON_ERROR);
    }

    /**
     * Build unique compatibility deposits for paging tests.
     *
     * @param int $count Number of deposits.
     * @return list<array<string, mixed>>
     */
    private function numberedFixtureDeposits(int $count): array
    {
        $template = $this->fixtureDeposit();
        $deposits = [];
        for ($id = 1; $id <= $count; $id++) {
            $deposit = $template;
            $deposit['id'] = $id;
            $deposits[] = $deposit;
        }

        return $deposits;
    }

    /**
     * Read all current RhinoSpotter compatibility fixtures.
     *
     * @return list<array<string, mixed>>
     */
    private function compatibilityDeposits(): array
    {
        $fixturePath = dirname(__DIR__, 2)
            . '/Fixture/files/rhinospotter-compatibility-uploads.json';
        $fixture = file_get_contents($fixturePath);
        $this->assertNotFalse($fixture);

        return json_decode($fixture, true, flags: JSON_THROW_ON_ERROR);
    }

    /**
     * Request one download page.
     *
     * @param int $cursor Exclusive revision cursor.
     * @return array<string, mixed>
     */
    private function probe(int $cursor): array
    {
        return $this->probeWithFeatures($cursor, []);
    }

    /**
     * Request one download page with protocol feature flags.
     *
     * @param int $cursor Exclusive revision cursor.
     * @param list<string> $features Requested protocol features.
     * @return array<string, mixed>
     */
    private function probeWithFeatures(int $cursor, array $features): array
    {
        $payload = [
            'access_key' => self::PLUGIN_KEY,
            'deposits' => [],
            'after' => $cursor,
        ];
        if ($features !== []) {
            $payload['features'] = $features;
        }
        $this->requestAsJson();
        $this->post('/submit', (string)json_encode($payload, JSON_THROW_ON_ERROR));

        $this->assertResponseOk();

        return json_decode(
            (string)$this->_response->getBody(),
            true,
            flags: JSON_THROW_ON_ERROR,
        );
    }

    /**
     * Return the development account ID.
     *
     * @return int
     */
    private function developmentAccountId(): int
    {
        $account = ConnectionManager::get('test')
            ->selectQuery()
            ->select(['id'])
            ->from('accounts')
            ->where(['email' => self::ACCOUNT_EMAIL])
            ->execute()
            ->fetch('assoc');

        $this->assertIsArray($account);

        return (int)$account['id'];
    }
}
