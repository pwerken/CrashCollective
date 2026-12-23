<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller\Api\V1;

use App\Model\Service\CrashBookmarkAccessService;
use App\Test\Support\OpenApiContract;
use Cake\Datasource\ConnectionManager;
use Cake\Http\Middleware\CsrfProtectionMiddleware;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;

class CrashMembershipsControllerTest extends TestCase
{
    use IntegrationTestTrait;

    private const OWNER_SUBJECT = 'crash-owner-subject';
    private const MODERATOR_SUBJECT = 'crash-moderator-subject';
    private const MEMBER_SUBJECT = 'crash-member-subject';
    private const SECOND_MEMBER_SUBJECT = 'crash-second-member-subject';
    private const OUTSIDER_SUBJECT = 'crash-outsider-subject';
    private const SUBJECTS = [
        self::OWNER_SUBJECT,
        self::MODERATOR_SUBJECT,
        self::MEMBER_SUBJECT,
        self::SECOND_MEMBER_SUBJECT,
        self::OUTSIDER_SUBJECT,
    ];

    private OpenApiContract $contract;

    protected function setUp(): void
    {
        parent::setUp();

        $this->contract = OpenApiContract::load();
        $connection = ConnectionManager::get('test');
        $connection->delete('crashes', ['name LIKE' => 'Membership Test%']);
        $connection->delete('accounts', ['frontier_subject IN' => self::SUBJECTS]);
        $connection->delete('bodies', [
            'identity_key' => 'membership-overlap-body',
        ]);
        $connection->delete('systems', ['system_address' => 987654]);
        foreach (self::SUBJECTS as $subject) {
            $connection->insert('accounts', $this->account($subject));
        }
    }

    protected function tearDown(): void
    {
        $connection = ConnectionManager::get('test');
        $connection->delete('crashes', ['name LIKE' => 'Membership Test%']);
        $connection->delete('accounts', ['frontier_subject IN' => self::SUBJECTS]);
        $connection->delete('bodies', [
            'identity_key' => 'membership-overlap-body',
        ]);
        $connection->delete('systems', ['system_address' => 987654]);

        parent::tearDown();
    }

    public function testCrashCreationCreatesOwnerMembershipAndListEntry(): void
    {
        $this->get('/api/v1/crashes');

        $this->assertResponseCode(401);
        $this->assertContractResponse('/crashes', 'get', 401);

        $this->session([
            'CrashCollective.account_id' => $this->accountId(self::OWNER_SUBJECT),
        ]);
        $this->enableCsrfToken();
        $request = [
            'name' => '  Membership Test Crash  ',
            'description' => 'Private by default.',
        ];
        $this->contract->assertRequest($this, '/crashes', 'post', $request);
        $this->jsonPost('/api/v1/crashes', $request);

        $this->assertResponseCode(201);
        $this->assertHeader('Cache-Control', 'no-store');
        $this->assertNotSame('', $this->_response->getHeaderLine('Location'));
        $this->assertContractResponse('/crashes', 'post', 201);
        $crash = $this->responseBody()['data'];
        $this->assertSame('Membership Test Crash', $crash['name']);
        $this->assertSame('owner', $crash['role']);
        $this->assertFalse($crash['is_public']);

        $memberships = ConnectionManager::get('test')->selectQuery()
            ->select(['role'])
            ->from('crash_memberships')
            ->where([
                'crash_id' => $crash['id'],
                'account_id' => $this->accountId(self::OWNER_SUBJECT),
            ])
            ->execute()
            ->fetchAll('assoc');
        $this->assertCount(1, $memberships);
        $this->assertSame('owner', $memberships[0]['role']);

        $this->get('/api/v1/crashes');

        $this->assertResponseOk();
        $this->assertContractResponse('/crashes', 'get', 200);
        $this->assertSame($crash['id'], $this->responseBody()['data'][0]['id']);
    }

    public function testCrashCreationRejectsInvalidFields(): void
    {
        $this->session([
            'CrashCollective.account_id' => $this->accountId(self::OWNER_SUBJECT),
        ]);
        $this->enableCsrfToken();

        $this->jsonPost('/api/v1/crashes', [
            'name' => ' ',
            'is_public' => true,
        ]);

        $this->assertResponseCode(422);
        $this->assertContractResponse('/crashes', 'post', 422);
        $fields = array_column($this->responseBody()['errors'], 'field');
        $this->assertContains('name', $fields);
        $this->assertContains('is_public', $fields);
    }

    public function testCrashCreationRequiresCommanderDisplayName(): void
    {
        $accountId = $this->accountId(self::OWNER_SUBJECT);
        ConnectionManager::get('test')->update('accounts', [
            'commander_display_name' => null,
        ], ['id' => $accountId]);
        $this->session(['CrashCollective.account_id' => $accountId]);
        $this->enableCsrfToken();

        $this->jsonPost('/api/v1/crashes', [
            'name' => 'Membership Test Missing Commander',
        ]);

        $this->assertResponseCode(409);
        $this->assertContractResponse('/crashes', 'post', 409);
        $this->assertStringContainsString(
            'commander display name',
            $this->responseBody()['detail'],
        );
        $this->assertSame(
            0,
            (int)ConnectionManager::get('test')->selectQuery()
                ->select(['count' => 'COUNT(*)'])
                ->from('crashes')
                ->where(['name' => 'Membership Test Missing Commander'])
                ->execute()
                ->fetch('assoc')['count'],
        );
    }

    public function testMembersCanReadButRolesControlChangesAndRemoval(): void
    {
        $crashId = $this->createCrash();
        $this->session([
            'CrashCollective.account_id' => $this->accountId(self::MEMBER_SUBJECT),
        ]);
        $this->get("/api/v1/crashes/{$crashId}/members");

        $this->assertResponseOk();
        $this->assertContractResponse('/crashes/{crashId}/members', 'get', 200);
        $this->assertCount(4, $this->responseBody()['data']);
        $membersById = array_column(
            $this->responseBody()['data'],
            null,
            'account_id',
        );
        $this->assertSame(
            'crash-owner',
            $membersById[$this->accountId(self::OWNER_SUBJECT)]['commander_display_name'],
        );

        $this->enableCsrfToken();
        $this->jsonPatch(
            "/api/v1/crashes/{$crashId}/members/"
            . $this->accountId(self::SECOND_MEMBER_SUBJECT),
            ['role' => 'moderator'],
        );

        $this->assertResponseCode(403);
        $this->assertContractResponse(
            '/crashes/{crashId}/members/{accountId}',
            'patch',
            403,
        );

        $this->session([
            'CrashCollective.account_id' => $this->accountId(self::OWNER_SUBJECT),
        ]);
        $this->enableCsrfToken();
        $this->jsonPatch(
            "/api/v1/crashes/{$crashId}/members/"
            . $this->accountId(self::MEMBER_SUBJECT),
            ['role' => 'moderator'],
        );

        $this->assertResponseOk();
        $this->assertContractResponse(
            '/crashes/{crashId}/members/{accountId}',
            'patch',
            200,
        );
        $this->assertSame('moderator', $this->responseBody()['data']['role']);

        $this->session([
            'CrashCollective.account_id' => $this->accountId(self::MODERATOR_SUBJECT),
        ]);
        $this->enableCsrfToken();
        $this->delete(
            "/api/v1/crashes/{$crashId}/members/"
            . $this->accountId(self::MEMBER_SUBJECT),
        );

        $this->assertResponseCode(403);
        $this->assertContractResponse(
            '/crashes/{crashId}/members/{accountId}',
            'delete',
            403,
        );

        $this->session([
            'CrashCollective.account_id' => $this->accountId(self::OWNER_SUBJECT),
        ]);
        $this->enableCsrfToken();
        $this->delete(
            "/api/v1/crashes/{$crashId}/members/"
            . $this->accountId(self::MEMBER_SUBJECT),
        );

        $this->assertResponseCode(204);
        $this->assertContractResponse(
            '/crashes/{crashId}/members/{accountId}',
            'delete',
            204,
        );
        $this->assertMembershipMissing(
            $crashId,
            $this->accountId(self::MEMBER_SUBJECT),
        );
    }

    public function testMembersCanLeaveAndOwnersMustRemain(): void
    {
        $crashId = $this->createCrash();
        $memberId = $this->accountId(self::MEMBER_SUBJECT);
        $this->session(['CrashCollective.account_id' => $memberId]);
        $this->enableCsrfToken();
        $this->delete("/api/v1/crashes/{$crashId}/members/current");

        $this->assertResponseCode(204);
        $this->assertContractResponse(
            '/crashes/{crashId}/members/current',
            'delete',
            204,
        );
        $this->assertMembershipMissing($crashId, $memberId);

        $this->session([
            'CrashCollective.account_id' => $this->accountId(self::OWNER_SUBJECT),
        ]);
        $this->enableCsrfToken();
        $this->delete("/api/v1/crashes/{$crashId}/members/current");

        $this->assertResponseCode(409);
        $this->assertContractResponse(
            '/crashes/{crashId}/members/current',
            'delete',
            409,
        );
    }

    public function testNonMembersCannotDiscoverPrivateCrashMemberships(): void
    {
        $crashId = $this->createCrash();
        $this->session([
            'CrashCollective.account_id' => $this->accountId(self::OUTSIDER_SUBJECT),
        ]);
        $this->get("/api/v1/crashes/{$crashId}/members");

        $this->assertResponseCode(404);
        $this->assertContractResponse('/crashes/{crashId}/members', 'get', 404);

        $this->enableCsrfToken();
        $this->delete(
            "/api/v1/crashes/{$crashId}/members/"
            . $this->accountId(self::MEMBER_SUBJECT),
        );

        $this->assertResponseCode(404);
        $this->assertContractResponse(
            '/crashes/{crashId}/members/{accountId}',
            'delete',
            404,
        );
    }

    public function testOwnerCanTransferOwnershipOnlyToModerator(): void
    {
        $crashId = $this->createCrash();
        $moderatorId = $this->accountId(self::MODERATOR_SUBJECT);
        $memberId = $this->accountId(self::MEMBER_SUBJECT);

        $this->session([
            'CrashCollective.account_id' => $this->accountId(self::MODERATOR_SUBJECT),
        ]);
        $this->enableCsrfToken();
        $this->jsonPatch(
            "/api/v1/crashes/{$crashId}/members/{$memberId}",
            ['role' => 'owner'],
        );

        $this->assertResponseCode(403);
        $this->assertContractResponse(
            '/crashes/{crashId}/members/{accountId}',
            'patch',
            403,
        );

        $this->session([
            'CrashCollective.account_id' => $this->accountId(self::OWNER_SUBJECT),
        ]);
        $this->enableCsrfToken();
        $this->contract->assertRequest(
            $this,
            '/crashes/{crashId}/members/{accountId}',
            'patch',
            ['role' => 'owner'],
        );
        $this->jsonPatch(
            "/api/v1/crashes/{$crashId}/members/{$memberId}",
            ['role' => 'owner'],
        );

        $this->assertResponseCode(409);
        $this->assertContractResponse(
            '/crashes/{crashId}/members/{accountId}',
            'patch',
            409,
        );

        $this->enableCsrfToken();
        $this->jsonPatch(
            "/api/v1/crashes/{$crashId}/members/{$moderatorId}",
            ['role' => 'owner'],
        );

        $this->assertResponseOk();
        $this->assertContractResponse(
            '/crashes/{crashId}/members/{accountId}',
            'patch',
            200,
        );
        $this->assertSame('owner', $this->responseBody()['data']['role']);
        $this->assertSame(
            1,
            $this->roleCount($crashId, 'owner'),
        );
        $this->assertSame(
            'moderator',
            $this->roleFor($crashId, $this->accountId(self::OWNER_SUBJECT)),
        );
    }

    public function testMembershipRulesRejectASecondOwnerOnOrmSave(): void
    {
        $crashId = $this->createCrash();
        /** @var \App\Model\Table\CrashMembershipsTable $memberships */
        $memberships = $this->getTableLocator()->get('CrashMemberships');
        $membership = $memberships->get([
            $crashId,
            $this->accountId(self::MEMBER_SUBJECT),
        ]);
        $memberships->patchEntity($membership, ['role' => 'owner'], [
            'fields' => ['role'],
        ]);

        $this->assertFalse($memberships->save($membership));
        $this->assertNotEmpty($membership->getError('role'));
        $this->assertSame(1, $this->roleCount($crashId, 'owner'));
    }

    public function testOwnerCanDeleteOnlyAnOwnerOnlyCrash(): void
    {
        $crashId = $this->createCrash();
        $this->session([
            'CrashCollective.account_id' => $this->accountId(self::OWNER_SUBJECT),
        ]);
        $this->enableCsrfToken();
        $this->delete("/api/v1/crashes/{$crashId}");

        $this->assertResponseCode(409);
        $this->assertContractResponse('/crashes/{crashId}', 'delete', 409);
        $this->assertSame(4, $this->membershipCount($crashId));

        $ownerOnlyCrashId = $this->createOwnerOnlyCrash();
        $this->enableCsrfToken();
        $this->delete("/api/v1/crashes/{$ownerOnlyCrashId}");

        $this->assertResponseCode(204);
        $this->assertContractResponse('/crashes/{crashId}', 'delete', 204);
        $this->assertSame(0, $this->membershipCount($ownerOnlyCrashId));
        $this->assertSame(0, $this->crashCount($ownerOnlyCrashId));
    }

    public function testNonOwnerCannotDeleteCrash(): void
    {
        $crashId = $this->createCrash();
        $this->session([
            'CrashCollective.account_id' => $this->accountId(self::MODERATOR_SUBJECT),
        ]);
        $this->enableCsrfToken();
        $this->delete("/api/v1/crashes/{$crashId}");

        $this->assertResponseCode(403);
        $this->assertContractResponse('/crashes/{crashId}', 'delete', 403);
        $this->assertSame(1, $this->crashCount($crashId));
    }

    public function testMembershipRemovalTombstonesCrashAndReinsertsPersonalMatch(): void
    {
        $crashId = $this->createCrash();
        $memberId = $this->accountId(self::MEMBER_SUBJECT);
        $connection = ConnectionManager::get('test');
        $timestamp = date('Y-m-d H:i:s');
        if (
            $connection->selectQuery()
                ->select(['system_address'])
                ->from('systems')
                ->where(['system_address' => 987654])
                ->execute()
                ->fetch('assoc') === false
        ) {
            $connection->insert('systems', [
                'system_address' => 987654,
                'name' => 'Membership Overlap System',
            ]);
        }
        $systemAddress = (int)$connection->selectQuery()
            ->select(['system_address'])
            ->from('systems')
            ->where(['system_address' => 987654])
            ->execute()
            ->fetch('assoc')['system_address'];
        $connection->insert('bodies', [
            'identity_key' => 'membership-overlap-body',
            'body_id' => 4,
            'body' => 'Membership Overlap Body',
            'radius' => 500000.0,
            'system_address' => $systemAddress,
        ]);
        $bodyId = (int)$connection->selectQuery()
            ->select(['id'])
            ->from('bodies')
            ->where(['identity_key' => 'membership-overlap-body'])
            ->execute()
            ->fetch('assoc')['id'];
        $sourceId = $this->createOverlapDeposit(
            'source',
            $memberId,
            null,
            $bodyId,
            $timestamp,
        );
        $crashDepositId = $this->createOverlapDeposit(
            'crash',
            null,
            $crashId,
            $bodyId,
            $timestamp,
        );
        (new CrashBookmarkAccessService())->reconcileAccount($memberId);

        $this->session([
            'CrashCollective.account_id' => $this->accountId(self::OWNER_SUBJECT),
        ]);
        $this->enableCsrfToken();
        $this->delete(
            "/api/v1/crashes/{$crashId}/members/{$memberId}",
        );

        $this->assertResponseCode(204);
        $events = $connection->selectQuery()
            ->select(['deposit_id', 'change_type', 'revision'])
            ->from('plugin_feed_events')
            ->where([
                'account_id' => $memberId,
                'deposit_id IN' => [$sourceId, $crashDepositId],
            ])
            ->orderBy(['revision' => 'DESC'])
            ->execute()
            ->fetchAll('assoc');
        $this->assertSame('upsert', $events[0]['change_type']);
        $this->assertSame($sourceId, (int)$events[0]['deposit_id']);
        $this->assertSame('deleted', $events[1]['change_type']);
        $this->assertSame($crashDepositId, (int)$events[1]['deposit_id']);
    }

    private function createCrash(): int
    {
        $connection = ConnectionManager::get('test');
        $timestamp = date('Y-m-d H:i:s');
        $connection->insert('crashes', [
            'name' => 'Membership Test Fixture',
            'description' => null,
            'is_public' => false,
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ]);
        $crashId = (int)$connection->selectQuery()
            ->select(['id'])
            ->from('crashes')
            ->where(['name' => 'Membership Test Fixture'])
            ->orderBy(['id' => 'DESC'])
            ->limit(1)
            ->execute()
            ->fetch('assoc')['id'];
        foreach (
            [
                self::OWNER_SUBJECT => 'owner',
                self::MODERATOR_SUBJECT => 'moderator',
                self::MEMBER_SUBJECT => 'member',
                self::SECOND_MEMBER_SUBJECT => 'member',
            ] as $subject => $role
        ) {
            $connection->insert('crash_memberships', [
                'crash_id' => $crashId,
                'account_id' => $this->accountId($subject),
                'role' => $role,
                'created_at' => $timestamp,
            ]);
        }

        return $crashId;
    }

    private function createOverlapDeposit(
        string $type,
        ?int $accountId,
        ?int $crashId,
        int $bodyId,
        string $timestamp,
    ): int {
        $payload = $type === 'source' ? json_encode([
            'id' => 880001,
            'material' => 'Monazite',
            'latitude' => 10.0,
            'longitude' => 20.0,
        ], JSON_THROW_ON_ERROR) : null;
        ConnectionManager::get('test')->insert('deposits', [
            'deposit_type' => $type,
            'account_id' => $accountId,
            'crash_id' => $crashId,
            'plugin_deposit_id' => $type === 'source' ? 880001 : null,
            'body_record_id' => $bodyId,
            'location' => 1,
            'commander' => $type === 'source' ? 'Member' : 'anonymous',
            'latitude' => 10.0,
            'longitude' => 20.0,
            'material' => 'Monazite',
            'rigs' => 4,
            'amount' => 'High',
            'density' => 'High',
            'depleted' => false,
            'received_at' => $timestamp,
            'payload_snapshot' => $payload,
            'created_at' => $timestamp,
        ]);

        return (int)ConnectionManager::get('test')->selectQuery()
            ->select(['id'])
            ->from('deposits')
            ->where([
                'deposit_type' => $type,
                'body_record_id' => $bodyId,
            ])
            ->execute()
            ->fetch('assoc')['id'];
    }

    private function createOwnerOnlyCrash(): int
    {
        $connection = ConnectionManager::get('test');
        $timestamp = date('Y-m-d H:i:s');
        $connection->insert('crashes', [
            'name' => 'Membership Test Owner Only',
            'description' => null,
            'is_public' => false,
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ]);
        $crashId = (int)$connection->selectQuery()
            ->select(['id'])
            ->from('crashes')
            ->where(['name' => 'Membership Test Owner Only'])
            ->orderBy(['id' => 'DESC'])
            ->limit(1)
            ->execute()
            ->fetch('assoc')['id'];
        $connection->insert('crash_memberships', [
            'crash_id' => $crashId,
            'account_id' => $this->accountId(self::OWNER_SUBJECT),
            'role' => 'owner',
            'created_at' => $timestamp,
        ]);

        return $crashId;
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

    private function accountId(string $subject): int
    {
        return (int)ConnectionManager::get('test')->selectQuery()
            ->select(['id'])
            ->from('accounts')
            ->where(['frontier_subject' => $subject])
            ->execute()
            ->fetch('assoc')['id'];
    }

    private function assertMembershipMissing(int $crashId, int $accountId): void
    {
        $count = ConnectionManager::get('test')->selectQuery()
            ->select(['count' => 'COUNT(*)'])
            ->from('crash_memberships')
            ->where([
                'crash_id' => $crashId,
                'account_id' => $accountId,
            ])
            ->execute()
            ->fetch('assoc')['count'];
        $this->assertSame(0, (int)$count);
    }

    private function roleCount(int $crashId, string $role): int
    {
        return (int)ConnectionManager::get('test')->selectQuery()
            ->select(['count' => 'COUNT(*)'])
            ->from('crash_memberships')
            ->where(['crash_id' => $crashId, 'role' => $role])
            ->execute()
            ->fetch('assoc')['count'];
    }

    private function roleFor(int $crashId, int $accountId): string
    {
        return (string)ConnectionManager::get('test')->selectQuery()
            ->select(['role'])
            ->from('crash_memberships')
            ->where([
                'crash_id' => $crashId,
                'account_id' => $accountId,
            ])
            ->execute()
            ->fetch('assoc')['role'];
    }

    private function membershipCount(int $crashId): int
    {
        return (int)ConnectionManager::get('test')->selectQuery()
            ->select(['count' => 'COUNT(*)'])
            ->from('crash_memberships')
            ->where(['crash_id' => $crashId])
            ->execute()
            ->fetch('assoc')['count'];
    }

    private function crashCount(int $crashId): int
    {
        return (int)ConnectionManager::get('test')->selectQuery()
            ->select(['count' => 'COUNT(*)'])
            ->from('crashes')
            ->where(['id' => $crashId])
            ->execute()
            ->fetch('assoc')['count'];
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

    private function enableCsrfToken(): void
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
    }

    /**
     * @param string $path Request path.
     * @param array<string, mixed> $body JSON body.
     * @return void
     */
    private function jsonPost(string $path, array $body): void
    {
        $this->post($path, (string)json_encode($body, JSON_THROW_ON_ERROR));
    }

    /**
     * @param string $path Request path.
     * @param array<string, mixed> $body JSON body.
     * @return void
     */
    private function jsonPatch(string $path, array $body): void
    {
        $this->patch($path, (string)json_encode($body, JSON_THROW_ON_ERROR));
    }
}
