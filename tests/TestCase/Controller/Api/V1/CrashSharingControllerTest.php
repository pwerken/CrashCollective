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
        $connection->delete('bodies', ['system' => 'Sharing Test System']);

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
            'attribution_override' => null,
        ], $this->responseBody()['data']);

        $this->putJson("/api/v1/crashes/{$this->crashId}/sharing", [
            'share_everything' => true,
            'attribution_override' => null,
        ]);
        $this->assertResponseOk();
        $this->assertContractResponse('/crashes/{crashId}/sharing', 'put', 200);
        $this->assertSame(1, $this->crashCopyCount($this->crashId));
        $this->assertSame(0, $this->crashCopyCount($this->otherCrashId));
        $copy = $this->copyForSource($sourceOneId, $this->crashId);
        $this->assertSame('anonymous', $copy['commander']);
        $this->assertSame('Monazite', $copy['material']);
        $this->assertNull($copy['payload_snapshot']);

        $this->uploadDeposit(102, 'Bromellite');
        $this->assertSame(2, $this->crashCopyCount($this->crashId));

        $this->uploadDeposit(101, 'Monazite', '2026-12-23 12:00:00');
        $this->assertSame(2, $this->crashCopyCount($this->crashId));
        $this->assertSame(1, $this->sourceCopyLinkCount($sourceOneId));
        $this->assertSame(
            '2026-12-23 12:00:00',
            $this->copyForSource($sourceOneId, $this->crashId)['updated_at'],
        );

        $this->putJson("/api/v1/crashes/{$this->crashId}/sharing", [
            'share_everything' => false,
            'attribution_override' => null,
        ]);
        $this->assertResponseOk();
        $this->uploadDeposit(103, 'Painite');
        $this->assertSame(2, $this->crashCopyCount($this->crashId));
    }

    public function testIncludeRulesApplyToExistingSourcesAndStopOnlyFutureUpdates(): void
    {
        $source = $this->uploadDeposit(201, 'Benitoite');
        $sourceId = $source['deposits'][0]['id'];
        $this->putJson("/api/v1/crashes/{$this->crashId}/sharing", [
            'share_everything' => false,
            'attribution_override' => true,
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

    /**
     * @return array<string, mixed>
     */
    private function uploadDeposit(
        int $pluginId,
        string $material,
        string $updatedAt = '2026-12-22 12:00:00',
    ): array {
        return (new RhinoSpotterUploadService())->upload(
            $this->accountEntity(self::ACCOUNT_SUBJECT),
            [$this->deposit($pluginId, $material, $updatedAt)],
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
    private function deposit(
        int $id,
        string $material,
        string $updatedAt = '2026-12-22 12:00:00',
    ): array {
        return [
            'id' => $id,
            'system_address' => 123456789,
            'system' => 'Sharing Test System',
            'body_id' => 12,
            'body' => 'Sharing Test Body',
            'location' => 3,
            'commander' => 'Sharing Test Commander',
            'latitude' => 10.25,
            'longitude' => 20.5,
            'planet_radius' => 500000,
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

    /**
     * @return array<string, mixed>
     */
    private function copyForSource(int $sourceId, int $crashId): array
    {
        return ConnectionManager::get('test')->selectQuery()
            ->select([
                'commander' => 'copy.commander',
                'material' => 'copy.material',
                'updated_at' => 'copy.updated_at',
                'payload_snapshot' => 'copy.payload_snapshot',
            ])
            ->from(['link' => 'crash_deposit_sources'])
            ->innerJoin(
                ['copy' => 'deposits'],
                ['copy.id = link.crash_deposit_id'],
            )
            ->where([
                'link.crash_id' => $crashId,
                'link.source_deposit_id' => $sourceId,
            ])
            ->execute()
            ->fetch('assoc');
    }

    private function sourceCopyLinkCount(int $sourceId): int
    {
        return (int)ConnectionManager::get('test')->selectQuery()
            ->select(['count' => 'COUNT(*)'])
            ->from('crash_deposit_sources')
            ->where(['source_deposit_id' => $sourceId])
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
            'attribution_enabled' => false,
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
