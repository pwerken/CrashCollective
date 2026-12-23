<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller\Api\V1;

use App\Model\Service\RhinoSpotterUploadService;
use App\Test\Support\OpenApiContract;
use Cake\Datasource\ConnectionManager;
use Cake\Http\Middleware\CsrfProtectionMiddleware;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;

class CrashSharingControllerTest extends TestCase
{
    use IntegrationTestTrait;

    private const ACCOUNT_SUBJECT = 'sharing-account-subject';
    private const OTHER_SUBJECT = 'sharing-other-subject';
    private const OUTSIDER_SUBJECT = 'sharing-outsider-subject';

    private int $accountId;
    private int $otherAccountId;
    private int $crashId;
    private int $otherCrashId;
    private OpenApiContract $contract;

    protected function setUp(): void
    {
        parent::setUp();

        $this->contract = OpenApiContract::load();
        $connection = ConnectionManager::get('test');
        $connection->delete('crashes', ['name LIKE' => 'Sharing Test%']);
        $connection->delete('accounts', ['frontier_subject IN' => [
            self::ACCOUNT_SUBJECT,
            self::OTHER_SUBJECT,
            self::OUTSIDER_SUBJECT,
        ]]);
        foreach (
            [
            self::ACCOUNT_SUBJECT,
            self::OTHER_SUBJECT,
            self::OUTSIDER_SUBJECT,
            ] as $subject
        ) {
            $connection->insert('accounts', $this->account($subject));
        }
        $this->accountId = $this->accountId(self::ACCOUNT_SUBJECT);
        $this->otherAccountId = $this->accountId(self::OTHER_SUBJECT);
        $this->crashId = $this->createCrash('Sharing Test Primary');
        $this->otherCrashId = $this->createCrash('Sharing Test Secondary');
        $this->addMembership($this->crashId, $this->accountId, 'owner');
        $this->addMembership($this->otherCrashId, $this->accountId, 'owner');
        $this->addMembership($this->crashId, $this->otherAccountId, 'member');
        $this->session(['CrashCollective.account_id' => $this->accountId]);
    }

    protected function tearDown(): void
    {
        $connection = ConnectionManager::get('test');
        $connection->delete('crashes', ['name LIKE' => 'Sharing Test%']);
        $connection->delete('accounts', ['frontier_subject IN' => [
            self::ACCOUNT_SUBJECT,
            self::OTHER_SUBJECT,
            self::OUTSIDER_SUBJECT,
        ]]);
        $systemAddresses = array_column(
            $connection->selectQuery()
                ->select(['system_address'])
                ->from('systems')
                ->where(['name' => 'Sharing Test System'])
                ->execute()
                ->fetchAll('assoc'),
            'system_address',
        );
        if ($systemAddresses !== []) {
            $connection->delete('bodies', [
                'system_address IN' => $systemAddresses,
            ]);
            $connection->delete('systems', [
                'system_address IN' => $systemAddresses,
            ]);
        }

        parent::tearDown();
    }

    public function testSharingIsPrivateByDefaultAndCopiesExistingAndFutureBookmarks(): void
    {
        $sourceOne = $this->uploadDeposit(101, 'Monazite');
        $sourceOneId = $sourceOne['deposits'][0]['id'];
        $this->assertSame(0, $this->crashCopyCount());

        $this->get("/api/v1/crashes/{$this->crashId}/sharing");
        $this->assertResponseOk();
        $this->assertContractResponse('/crashes/{crashId}/sharing', 'get', 200);
        $this->assertSame([
            'share_everything' => false,
        ], $this->responseBody()['data']);

        $invalidSettings = [
            'share_everything' => true,
            'attribution_override' => true,
        ];
        $this->contract->assertInvalidRequest(
            $this,
            '/crashes/{crashId}/sharing',
            'put',
            $invalidSettings,
        );
        $this->putJson(
            "/api/v1/crashes/{$this->crashId}/sharing",
            $invalidSettings,
        );
        $this->assertResponseCode(422);
        $this->assertContractResponse(
            '/crashes/{crashId}/sharing',
            'put',
            422,
        );

        $this->putJson("/api/v1/crashes/{$this->crashId}/sharing", [
            'share_everything' => true,
        ]);
        $this->assertResponseOk();
        $this->assertContractResponse('/crashes/{crashId}/sharing', 'put', 200);
        $this->assertSame(1, $this->crashCopyCount($this->crashId));
        $this->assertSame(0, $this->crashCopyCount($this->otherCrashId));
        $everythingRule = $this->everythingRule();
        $this->assertNotFalse($everythingRule);
        $this->assertSame(1, $this->shareLinkCount(
            $sourceOneId,
            $this->crashId,
        ));
        $this->assertSame(
            (int)$everythingRule['id'],
            $this->shareRuleId($sourceOneId, $this->crashId),
        );
        $copy = $this->copyForSource($sourceOneId, $this->crashId);
        $this->assertSame('Sharing Test Commander', $copy['commander']);
        $this->assertSame('Monazite', $copy['material']);
        $this->assertNull($copy['payload_snapshot']);
        $copyId = $this->latestCrashCopyId($this->crashId);
        $this->assertSame(1, $this->feedEventCount(
            $this->accountId,
            $copyId,
        ));
        $this->assertSame(1, $this->feedEventCount(
            $this->otherAccountId,
            $copyId,
        ));
        /** @var \App\Model\Table\PluginFeedEventsTable $feedEvents */
        $feedEvents = $this->getTableLocator()->get('PluginFeedEvents');
        $page = $feedEvents->pageAfter($this->otherAccountId, 0);
        $this->assertCount(1, $page['deposits']);
        $this->assertSame($copyId, $page['deposits'][0]['id']);
        $this->assertSame('Monazite', $page['deposits'][0]['material']);
        $this->assertSame(
            'Sharing Test Commander',
            $page['deposits'][0]['spotted_by'],
        );
        $this->assertSame('Sharing Test Body', $page['deposits'][0]['body']);
        $ownerPage = $feedEvents->pageAfter($this->accountId, 0);
        $this->assertCount(2, $ownerPage['deposits']);
        $ownerIds = array_column($ownerPage['deposits'], 'id');
        sort($ownerIds);
        $expectedIds = [$sourceOneId, $copyId];
        sort($expectedIds);
        $this->assertSame($expectedIds, $ownerIds);

        $this->uploadDeposit(102, 'Bromellite');
        $this->assertSame(2, $this->crashCopyCount($this->crashId));

        $this->uploadDeposit(101, 'Monazite', '2026-12-23 12:00:00');
        $this->assertSame(2, $this->crashCopyCount($this->crashId));
        $this->assertSame(
            '2026-12-23 12:00:00',
            $this->copyForSource($sourceOneId, $this->crashId)['updated_at'],
        );
        $this->get("/api/v1/crashes/{$this->crashId}/members");
        $this->assertResponseOk();
        $owner = array_values(array_filter(
            $this->responseBody()['data'],
            fn(array $member): bool => $member['account_id'] === $this->accountId,
        ))[0];
        $this->assertSame(2, $owner['shared_bookmark_count']);
        $this->assertSame(
            '2026-12-23T12:00:00+00:00',
            $owner['last_shared_bookmark_updated_at'],
        );

        $this->putJson("/api/v1/crashes/{$this->crashId}/sharing", [
            'share_everything' => false,
        ]);
        $this->assertResponseOk();
        $this->assertSame(0, $this->shareLinkCount(null, $this->crashId));
        $this->assertFalse($this->everythingRule());
        $this->uploadDeposit(103, 'Painite');
        $this->assertSame(2, $this->crashCopyCount($this->crashId));
        $this->assertSame(0, $this->shareLinkCount(null, $this->crashId));
    }

    public function testIncludeRulesApplyToExistingSourcesAndStopOnlyFutureUpdates(): void
    {
        $source = $this->uploadDeposit(201, 'Benitoite');
        $sourceId = $source['deposits'][0]['id'];
        $this->putJson("/api/v1/crashes/{$this->crashId}/sharing", [
            'share_everything' => false,
        ]);

        $this->postJson(
            "/api/v1/crashes/{$this->crashId}/sharing/include-rules",
            [
                'target_type' => 'source',
                'source_deposit_id' => $sourceId,
            ],
        );

        $this->assertResponseCode(201);
        $this->assertContractResponse(
            '/crashes/{crashId}/sharing/include-rules',
            'post',
            201,
        );
        $rule = $this->responseBody()['data'];
        $this->assertSame(1, $this->crashCopyCount($this->crashId));
        $this->assertSame(
            (int)$rule['id'],
            $this->shareRuleId($sourceId, $this->crashId),
        );
        $this->assertSame(
            'Sharing Test Commander',
            $this->copyForSource($sourceId, $this->crashId)['commander'],
        );

        $this->deleteJson(
            "/api/v1/crashes/{$this->crashId}/sharing/include-rules/"
            . $rule['id'],
        );
        $this->assertResponseCode(204);
        $this->assertContractResponse(
            '/crashes/{crashId}/sharing/include-rules/{ruleId}',
            'delete',
            204,
        );
        $this->assertSame(1, $this->crashCopyCount($this->crashId));
        $this->assertSame(0, $this->shareLinkCount(
            $sourceId,
            $this->crashId,
        ));

        $this->uploadDeposit(201, 'Benitoite', '2026-12-24 12:00:00');
        $this->assertSame(
            '2026-12-22 12:00:00',
            $this->copyForSource($sourceId, $this->crashId)['updated_at'],
        );
    }

    public function testSharingEndpointsRequireMembershipAndRejectOtherAccountsSources(): void
    {
        $otherSource = $this->uploadDepositForOther(301);
        $this->postJson(
            "/api/v1/crashes/{$this->crashId}/sharing/include-rules",
            [
                'target_type' => 'source',
                'source_deposit_id' => $otherSource,
            ],
        );

        $this->assertResponseCode(422);

        $outsiderId = $this->accountId(self::OUTSIDER_SUBJECT);
        $this->session(['CrashCollective.account_id' => $outsiderId]);
        $this->get("/api/v1/crashes/{$this->crashId}/sharing");

        $this->assertResponseCode(404);
    }

    public function testSharingRulesCannotOverlap(): void
    {
        $source = $this->uploadDeposit(351, 'Monazite');
        $sourceId = $source['deposits'][0]['id'];
        $bodyRecordId = (int)$this->sourceRow($sourceId)['body_record_id'];

        $this->postJson(
            "/api/v1/crashes/{$this->crashId}/sharing/include-rules",
            [
                'target_type' => 'body',
                'body_record_id' => $bodyRecordId,
            ],
        );
        $this->assertResponseCode(201);
        $bodyRuleId = $this->responseBody()['data']['id'];

        $this->postJson(
            "/api/v1/crashes/{$this->crashId}/sharing/include-rules",
            [
                'target_type' => 'location',
                'body_record_id' => $bodyRecordId,
                'location_key' => 3,
            ],
        );
        $this->assertResponseCode(422);

        $this->postJson(
            "/api/v1/crashes/{$this->crashId}/sharing/include-rules",
            [
                'target_type' => 'source',
                'source_deposit_id' => $sourceId,
            ],
        );
        $this->assertResponseCode(422);

        $this->putJson("/api/v1/crashes/{$this->crashId}/sharing", [
            'share_everything' => true,
        ]);
        $this->assertResponseCode(422);
        $this->assertSame(
            1,
            $this->ruleCount($this->crashId, $this->accountId),
        );

        $this->deleteJson(
            "/api/v1/crashes/{$this->crashId}/sharing/include-rules/"
            . $bodyRuleId,
        );
        $this->assertResponseCode(204);
        $this->putJson("/api/v1/crashes/{$this->crashId}/sharing", [
            'share_everything' => true,
        ]);
        $this->assertResponseOk();
        $this->postJson(
            "/api/v1/crashes/{$this->crashId}/sharing/include-rules",
            [
                'target_type' => 'source',
                'source_deposit_id' => $sourceId,
            ],
        );
        $this->assertResponseCode(422);
    }

    public function testSystemRulesCannotOverlapBodyRules(): void
    {
        $source = $this->uploadDeposit(352, 'Alexandrite');
        $bodyRecordId = (int)$this->sourceRow(
            $source['deposits'][0]['id'],
        )['body_record_id'];
        $this->postJson(
            "/api/v1/crashes/{$this->crashId}/sharing/include-rules",
            [
                'target_type' => 'system',
                'system_address' => 123456789,
            ],
        );
        $this->assertResponseCode(201);

        $this->postJson(
            "/api/v1/crashes/{$this->crashId}/sharing/include-rules",
            [
                'target_type' => 'body',
                'body_record_id' => $bodyRecordId,
            ],
        );
        $this->assertResponseCode(422);
    }

    public function testUploadedAttributionControlsCrashCopies(): void
    {
        $source = $this->uploadDeposit(501, 'Monazite');
        $sourceId = $source['deposits'][0]['id'];
        $this->putJson("/api/v1/crashes/{$this->crashId}/sharing", [
            'share_everything' => true,
        ]);
        $this->assertSame(
            'Sharing Test Commander',
            $this->copyForSource($sourceId, $this->crashId)['commander'],
        );

        $this->uploadDeposit(
            501,
            'Monazite',
            '2026-12-23 12:00:00',
            commander: 'anonymous',
        );
        $this->assertSame(
            'anonymous',
            $this->copyForSource($sourceId, $this->crashId)['commander'],
        );

        $this->uploadDeposit(502, 'Bromellite', commander: 'anonymous');
        $this->assertSame(
            'anonymous',
            $this->copyForSource(
                $this->sourceId(self::ACCOUNT_SUBJECT, 502),
                $this->crashId,
            )['commander'],
        );
    }

    public function testChangedSourceRemovesNonmatchingShareLink(): void
    {
        $source = $this->uploadDeposit(701, 'Alexandrite');
        $sourceId = $source['deposits'][0]['id'];
        $bodyRecordId = (int)$this->sourceRow($sourceId)['body_record_id'];
        $this->postJson(
            "/api/v1/crashes/{$this->crashId}/sharing/include-rules",
            [
                'target_type' => 'location',
                'body_record_id' => $bodyRecordId,
                'location_key' => 3,
            ],
        );
        $this->assertResponseCode(201);
        $this->assertSame(1, $this->shareLinkCount(
            $sourceId,
            $this->crashId,
        ));

        $this->uploadDeposit(
            701,
            'Alexandrite',
            '2026-12-23 12:00:00',
            location: 4,
        );

        $this->assertSame(0, $this->shareLinkCount(
            $sourceId,
            $this->crashId,
        ));
        $this->assertSame(1, $this->crashCopyCount($this->crashId));
    }

    public function testRemovingMemberRemovesRulesAndShareLinks(): void
    {
        $this->session(['CrashCollective.account_id' => $this->otherAccountId]);
        $this->putJson("/api/v1/crashes/{$this->crashId}/sharing", [
            'share_everything' => true,
        ]);
        $this->assertResponseOk();
        $sourceId = $this->uploadDepositForOther(702);
        $this->assertSame(1, $this->shareLinkCount(
            $sourceId,
            $this->crashId,
        ));

        $this->session(['CrashCollective.account_id' => $this->accountId]);
        $this->deleteJson(
            "/api/v1/crashes/{$this->crashId}/members/{$this->otherAccountId}",
        );
        $this->assertResponseCode(204);
        $this->assertSame(0, $this->shareLinkCount(
            $sourceId,
            $this->crashId,
        ));
        $this->assertSame(1, $this->crashCopyCount($this->crashId));
        $this->assertSame(
            0,
            (int)ConnectionManager::get('test')->selectQuery()
                ->select(['count' => 'COUNT(*)'])
                ->from('share_include_rules')
                ->where([
                    'crash_id' => $this->crashId,
                    'account_id' => $this->otherAccountId,
                ])
                ->execute()
                ->fetch('assoc')['count'],
        );
    }

    public function testRhinoSpotterMatchingMergesThresholdRadiusAndCoordinateCases(): void
    {
        $this->enableSharingForBothMembers();
        $this->uploadDeposit(401, 'Monazite');
        $this->uploadOtherDeposit(
            402,
            'Monazite',
            '2026-12-23 12:00:00',
            10.25 + rad2deg(120 / 500000),
        );

        $this->assertSame(1, $this->crashCopyCount($this->crashId));
        $this->uploadDeposit(401, 'Monazite', '2026-12-21 12:00:00');
        $this->assertSame(
            '2026-12-23 12:00:00',
            $this->copyForSource(
                $this->sourceId(self::OTHER_SUBJECT, 402),
                $this->crashId,
            )['updated_at'],
        );

        $this->uploadDeposit(
            403,
            'Monazite',
            '2026-12-23 13:00:00',
            latitude: 10.25 + rad2deg(241 / 500000),
        );
        $this->assertSame(2, $this->crashCopyCount($this->crashId));

        $this->uploadDeposit(404, 'Alexandrite', radius: null);
        $this->uploadDeposit(
            405,
            'Alexandrite',
            '2026-12-23 14:00:00',
            latitude: 10.25 + rad2deg(90 / 500000),
            radius: null,
        );
        $this->assertSame(3, $this->crashCopyCount($this->crashId));

        $this->uploadDeposit(
            406,
            'Painite',
            latitude: 12.34564,
            longitude: 33.45674,
            radius: null,
            bodyId: 13,
            pluginBodyName: 'Sharing Test Body 13',
        );
        $this->uploadDeposit(
            407,
            'Painite',
            '2026-12-23 15:00:00',
            latitude: 12.345644,
            longitude: 33.456744,
            radius: null,
            bodyId: 13,
            pluginBodyName: 'Sharing Test Body 13',
        );
        $this->assertSame(3, $this->crashCopyCount($this->crashId));
        $this->assertSame(2, $this->pendingCount());

        $this->uploadDeposit(
            408,
            'Painite',
            latitude: 12.345644,
            longitude: 33.456744,
            radius: null,
            bodyId: 14,
            pluginBodyName: 'Sharing Test Body 14',
        );
        $this->assertSame(3, $this->crashCopyCount($this->crashId));
        $this->assertSame(3, $this->pendingCount());
    }

    /**
     * @return array<string, mixed>
     */
    private function uploadDeposit(
        int $pluginId,
        string $material,
        string $updatedAt = '2026-12-22 12:00:00',
        ?float $latitude = 10.25,
        float $longitude = 20.5,
        ?float $radius = 500000,
        int $bodyId = 12,
        string $pluginBodyName = 'Sharing Test Body',
        int $location = 3,
        string $commander = 'Sharing Test Commander',
    ): array {
        return (new RhinoSpotterUploadService())->upload(
            $this->accountEntity(self::ACCOUNT_SUBJECT),
            [$this->deposit(
                $pluginId,
                $material,
                $updatedAt,
                $latitude,
                $longitude,
                $radius,
                $bodyId,
                $pluginBodyName,
                $location,
                $commander,
            )],
        );
    }

    private function uploadDepositForOther(int $pluginId): int
    {
        $result = (new RhinoSpotterUploadService())->upload(
            $this->accountEntity(self::OTHER_SUBJECT),
            [$this->deposit($pluginId, 'Alexandrite')],
        );

        return $result['deposits'][0]['id'];
    }

    /**
     * @return array<string, mixed>
     */
    private function uploadOtherDeposit(
        int $pluginId,
        string $material,
        string $updatedAt = '2026-12-22 12:00:00',
        ?float $latitude = 10.25,
    ): array {
        return (new RhinoSpotterUploadService())->upload(
            $this->accountEntity(self::OTHER_SUBJECT),
            [$this->deposit($pluginId, $material, $updatedAt, $latitude)],
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function deposit(
        int $id,
        string $material,
        string $updatedAt = '2026-12-22 12:00:00',
        ?float $latitude = 10.25,
        float $longitude = 20.5,
        ?float $radius = 500000,
        int $bodyId = 12,
        string $pluginBodyName = 'Sharing Test Body',
        int $location = 3,
        string $commander = 'Sharing Test Commander',
    ): array {
        return [
            'id' => $id,
            'system_address' => 123456789,
            'system' => 'Sharing Test System',
            'body_id' => $bodyId,
            'body' => $pluginBodyName,
            'location' => $location,
            'commander' => $commander,
            'latitude' => $latitude,
            'longitude' => $longitude,
            'planet_radius' => $radius,
            'material' => $material,
            'rigs' => 4,
            'updated_at' => $updatedAt,
        ];
    }

    private function createCrash(string $name): int
    {
        $connection = ConnectionManager::get('test');
        $timestamp = date('Y-m-d H:i:s');
        $connection->insert('crashes', [
            'name' => $name,
            'description' => null,
            'is_public' => false,
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ]);

        return (int)$connection->selectQuery()
            ->select(['id'])
            ->from('crashes')
            ->where(['name' => $name])
            ->execute()
            ->fetch('assoc')['id'];
    }

    private function addMembership(
        int $crashId,
        int $accountId,
        string $role,
    ): void {
        ConnectionManager::get('test')->insert('crash_memberships', [
            'crash_id' => $crashId,
            'account_id' => $accountId,
            'role' => $role,
            'created_at' => date('Y-m-d H:i:s'),
        ]);
    }

    private function crashCopyCount(?int $crashId = null): int
    {
        $query = ConnectionManager::get('test')->selectQuery()
            ->select(['count' => 'COUNT(*)'])
            ->from('deposits')
            ->where(['deposit_type' => 'crash']);
        if ($crashId !== null) {
            $query->where(['crash_id' => $crashId]);
        }

        return (int)$query->execute()->fetch('assoc')['count'];
    }

    private function pendingCount(): int
    {
        return (int)ConnectionManager::get('test')->selectQuery()
            ->select(['count' => 'COUNT(*)'])
            ->from('pending_source_deposits')
            ->execute()
            ->fetch('assoc')['count'];
    }

    private function latestCrashCopyId(int $crashId): int
    {
        return (int)ConnectionManager::get('test')->selectQuery()
            ->select(['id'])
            ->from('deposits')
            ->where([
                'deposit_type' => 'crash',
                'crash_id' => $crashId,
            ])
            ->orderBy(['id' => 'DESC'])
            ->execute()
            ->fetch('assoc')['id'];
    }

    private function feedEventCount(int $accountId, int $depositId): int
    {
        return (int)ConnectionManager::get('test')->selectQuery()
            ->select(['count' => 'COUNT(*)'])
            ->from('plugin_feed_events')
            ->where([
                'account_id' => $accountId,
                'deposit_id' => $depositId,
            ])
            ->execute()
            ->fetch('assoc')['count'];
    }

    /**
     * @return array<string, mixed>
     */
    private function copyForSource(int $sourceId, int $crashId): array
    {
        $source = ConnectionManager::get('test')->selectQuery()
            ->select(['material'])
            ->from('deposits')
            ->where(['id' => $sourceId])
            ->execute()
            ->fetch('assoc');

        return ConnectionManager::get('test')->selectQuery()
            ->select([
                'commander' => 'copy.commander',
                'material' => 'copy.material',
                'updated_at' => 'copy.updated_at',
                'payload_snapshot' => 'copy.payload_snapshot',
            ])
            ->from(['copy' => 'deposits'])
            ->where([
                'copy.crash_id' => $crashId,
                'copy.deposit_type' => 'crash',
                'copy.material' => $source['material'],
            ])
            ->orderBy(['copy.id' => 'DESC'])
            ->execute()
            ->fetch('assoc');
    }

    private function enableSharingForBothMembers(): void
    {
        $this->putJson("/api/v1/crashes/{$this->crashId}/sharing", [
            'share_everything' => true,
        ]);
        $this->assertResponseOk();

        $this->session(['CrashCollective.account_id' => $this->otherAccountId]);
        $this->putJson("/api/v1/crashes/{$this->crashId}/sharing", [
            'share_everything' => true,
        ]);
        $this->assertResponseOk();
        $this->session(['CrashCollective.account_id' => $this->accountId]);
    }

    /**
     * @return array<string, mixed>|false
     */
    private function everythingRule(): array|false
    {
        return ConnectionManager::get('test')->selectQuery()
            ->select(['id'])
            ->from('share_include_rules')
            ->where([
                'crash_id' => $this->crashId,
                'account_id' => $this->accountId,
                'target_type' => 'everything',
            ])
            ->execute()
            ->fetch('assoc');
    }

    private function shareLinkCount(?int $sourceId, int $crashId): int
    {
        $query = ConnectionManager::get('test')->selectQuery()
            ->select(['count' => 'COUNT(*)'])
            ->from('crash_deposit_shares')
            ->where(['crash_id' => $crashId]);
        if ($sourceId !== null) {
            $query->where(['source_deposit_id' => $sourceId]);
        }

        return (int)$query->execute()->fetch('assoc')['count'];
    }

    private function shareRuleId(int $sourceId, int $crashId): int
    {
        return (int)ConnectionManager::get('test')->selectQuery()
            ->select(['share_include_rule_id'])
            ->from('crash_deposit_shares')
            ->where([
                'source_deposit_id' => $sourceId,
                'crash_id' => $crashId,
            ])
            ->execute()
            ->fetch('assoc')['share_include_rule_id'];
    }

    /**
     * @return array<string, mixed>
     */
    private function sourceRow(int $sourceId): array
    {
        return ConnectionManager::get('test')->selectQuery()
            ->select(['body_record_id'])
            ->from('deposits')
            ->where(['id' => $sourceId, 'deposit_type' => 'source'])
            ->execute()
            ->fetch('assoc');
    }

    private function ruleCount(int $crashId, int $accountId): int
    {
        return (int)ConnectionManager::get('test')->selectQuery()
            ->select(['count' => 'COUNT(*)'])
            ->from('share_include_rules')
            ->where([
                'crash_id' => $crashId,
                'account_id' => $accountId,
            ])
            ->execute()
            ->fetch('assoc')['count'];
    }

    /**
     * @return array<string, mixed>
     */
    private function account(string $subject): array
    {
        $timestamp = date('Y-m-d H:i:s');

        return [
            'frontier_subject' => $subject,
            'commander_display_name' => str_replace('-subject', '', $subject),
            'plugin_feed_revision' => 0,
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ];
    }

    private function accountEntity(string $subject)
    {
        return $this->getTableLocator()
            ->get('Accounts')
            ->get($this->accountId($subject));
    }

    private function accountId(string $subject): int
    {
        return (int)ConnectionManager::get('test')->selectQuery()
            ->select(['id'])
            ->from('accounts')
            ->where(['frontier_subject' => $subject])
            ->execute()
            ->fetch('assoc')['id'];
    }

    private function sourceId(string $subject, int $pluginDepositId): int
    {
        return (int)ConnectionManager::get('test')->selectQuery()
            ->select(['id'])
            ->from('deposits')
            ->where([
                'account_id' => $this->accountId($subject),
                'plugin_deposit_id' => $pluginDepositId,
                'deposit_type' => 'source',
            ])
            ->execute()
            ->fetch('assoc')['id'];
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
            (string)$this->_response->getHeaderLine('Content-Type'),
            (string)$this->_response->getBody(),
        );
    }

    private function putJson(string $path, array $body): void
    {
        $this->csrf();
        $this->put($path, (string)json_encode($body, JSON_THROW_ON_ERROR));
    }

    private function postJson(string $path, array $body): void
    {
        $this->csrf();
        $this->post($path, (string)json_encode($body, JSON_THROW_ON_ERROR));
    }

    private function deleteJson(string $path): void
    {
        $this->csrf();
        $this->delete($path);
    }

    private function csrf(): void
    {
        $token = (new CsrfProtectionMiddleware())->createToken();
        $this->cookie('csrfToken', $token);
        $this->configRequest(['headers' => [
            'Accept' => 'application/json',
            'Content-Type' => 'application/json',
            'X-CSRF-Token' => $token,
        ]]);
    }
}
