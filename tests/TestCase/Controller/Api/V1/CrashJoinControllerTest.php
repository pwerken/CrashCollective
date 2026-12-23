<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller\Api\V1;

use App\Test\Support\OpenApiContract;
use Cake\Datasource\ConnectionManager;
use Cake\Http\Middleware\CsrfProtectionMiddleware;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;

class CrashJoinControllerTest extends TestCase
{
    use IntegrationTestTrait;

    private const OWNER = 'join-owner-subject';
    private const MODERATOR = 'join-moderator-subject';
    private const MEMBER = 'join-member-subject';
    private const PLAYER_ONE = 'join-player-one-subject';
    private const PLAYER_TWO = 'join-player-two-subject';
    private const PLAYER_THREE = 'join-player-three-subject';
    private const PLAYER_FOUR = 'join-player-four-subject';
    private const SUBJECTS = [
        self::OWNER,
        self::MODERATOR,
        self::MEMBER,
        self::PLAYER_ONE,
        self::PLAYER_TWO,
        self::PLAYER_THREE,
        self::PLAYER_FOUR,
    ];

    private OpenApiContract $contract;
    private int $crashId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->contract = OpenApiContract::load();
        $connection = ConnectionManager::get('test');
        $connection->delete('crashes', ['name LIKE' => 'Join Test%']);
        $connection->delete('accounts', ['frontier_subject IN' => self::SUBJECTS]);
        $connection->delete('bodies', [
            'identity_key' => 'join-download-body',
        ]);
        $connection->delete('systems', ['system_address' => 987654321]);
        foreach (self::SUBJECTS as $subject) {
            $connection->insert('accounts', $this->account($subject));
        }
        $this->crashId = $this->createCrash('Join Test Alpha', false);
        $this->addMembership($this->crashId, self::OWNER, 'owner');
        $this->addMembership($this->crashId, self::MODERATOR, 'moderator');
        $this->addMembership($this->crashId, self::MEMBER, 'member');
    }

    protected function tearDown(): void
    {
        $connection = ConnectionManager::get('test');
        $connection->delete('crashes', ['name LIKE' => 'Join Test%']);
        $connection->delete('accounts', ['frontier_subject IN' => self::SUBJECTS]);
        $connection->delete('bodies', [
            'identity_key' => 'join-download-body',
        ]);
        $connection->delete('systems', ['system_address' => 987654321]);

        parent::tearDown();
    }

    public function testPublicDiscoveryRequiresAuthenticationAndKeepsDataPublicOnly(): void
    {
        $this->get('/api/v1/public/crashes');

        $this->assertResponseCode(401);
        $this->assertContractResponse('/public/crashes', 'get', 401);

        $this->crashIsPublic($this->crashId, true);
        $this->createPublicCrash('Join Test Beta');
        $this->createPublicCrash('Join Test Gamma');
        $this->authenticate(self::PLAYER_ONE);
        $this->get('/api/v1/public/crashes?query=join%20test&sort=name&limit=2');

        $this->assertResponseOk();
        $this->assertContractResponse('/public/crashes', 'get', 200);
        $page = $this->responseBody();
        $this->assertCount(2, $page['data']);
        $this->assertSame('Join Test Alpha', $page['data'][0]['name']);
        $this->assertIsString($page['meta']['next_cursor']);
        $this->assertSame(3, $page['meta']['total_count']);
        $this->assertArrayNotHasKey('bookmarks', $page['data'][0]);

        $this->get(
            '/api/v1/public/crashes?query=join%20test&sort=name&limit=2'
            . '&cursor=' . $page['meta']['next_cursor'],
        );

        $this->assertResponseOk();
        $this->assertSame('Join Test Gamma', $this->responseBody()['data'][0]['name']);
        $this->assertNull($this->responseBody()['meta']['next_cursor']);
        $this->assertSame(3, $this->responseBody()['meta']['total_count']);

        $literalId = $this->createPublicCrash('Join Test 100% Alpha');
        $this->get('/api/v1/public/crashes?query=100%25');
        $this->assertResponseOk();
        $this->assertCount(1, $this->responseBody()['data']);
        $this->assertSame(
            $literalId,
            $this->responseBody()['data'][0]['id'],
        );

        $privateId = $this->createCrash('Join Test Private', false);
        $this->get("/api/v1/public/crashes/{$privateId}");

        $this->assertResponseCode(404);
        $this->assertContractResponse('/public/crashes/{crashId}', 'get', 404);

        $this->get("/api/v1/public/crashes/{$this->crashId}");

        $this->assertResponseOk();
        $this->assertContractResponse('/public/crashes/{crashId}', 'get', 200);
        $this->assertArrayNotHasKey('role', $this->responseBody()['data']);
    }

    public function testOnlyModeratorsCanReplaceJoinSettings(): void
    {
        $this->authenticate(self::MEMBER);
        $this->get("/api/v1/crashes/{$this->crashId}/join-settings");

        $this->assertResponseCode(403);
        $this->assertContractResponse(
            '/crashes/{crashId}/join-settings',
            'get',
            403,
        );

        $this->authenticate(self::OWNER);
        $this->get("/api/v1/crashes/{$this->crashId}/join-settings");

        $this->assertResponseOk();
        $this->assertTrue($this->responseBody()['data']['link_requires_approval']);
        $this->assertTrue(
            $this->responseBody()['data']['public_join_requires_approval'],
        );
        $settings = [
            'link_enabled' => true,
            'link_requires_approval' => false,
            'public_join_enabled' => true,
            'public_join_requires_approval' => true,
        ];
        $this->contract->assertRequest(
            $this,
            '/crashes/{crashId}/join-settings',
            'put',
            $settings,
        );
        $this->jsonPut(
            "/api/v1/crashes/{$this->crashId}/join-settings",
            $settings,
        );

        $this->assertResponseOk();
        $this->assertContractResponse(
            '/crashes/{crashId}/join-settings',
            'put',
            200,
        );
        $this->assertSame($settings, $this->responseBody()['data']);
        $this->assertTrue((bool)$this->crash($this->crashId)['is_public']);

        $this->authenticate(self::PLAYER_ONE);
        $this->get("/api/v1/crashes/{$this->crashId}/join-settings");

        $this->assertResponseCode(404);
    }

    public function testPermanentAndOneUseTokensJoinWithoutApprovalAndCanBeRevoked(): void
    {
        $this->enableTokens(false);
        $copyId = $this->createCrashDeposit();
        $this->authenticate(self::OWNER);
        $permanent = $this->createToken('link', 'permanent');

        $this->get("/api/v1/crashes/{$this->crashId}/join-tokens");

        $this->assertResponseOk();
        $this->assertContractResponse(
            '/crashes/{crashId}/join-tokens',
            'get',
            200,
        );
        $this->assertArrayNotHasKey('token', $this->responseBody()['data'][0]);
        $this->assertArrayNotHasKey('token_digest', $this->responseBody()['data'][0]);

        $this->authenticate(self::PLAYER_ONE);
        $request = $this->joinWithToken($permanent['token']);

        $this->assertSame('approved', $request['status']);
        $this->assertMembership($this->crashId, self::PLAYER_ONE);
        $this->assertSame(
            1,
            $this->feedEventCount(
                $this->accountId(self::PLAYER_ONE),
                $copyId,
            ),
        );
        $this->jsonPost(
            "/api/v1/crashes/{$this->crashId}/join-requests",
            ['method' => 'token', 'token' => $permanent['token']],
        );
        $this->assertResponseCode(409);

        $this->authenticate(self::OWNER);
        $oneUse = $this->createToken('code', 'one-use');
        $oneUseId = $oneUse['id'];
        $this->authenticate(self::PLAYER_TWO);
        $this->joinWithToken($oneUse['token']);

        $this->assertMembership($this->crashId, self::PLAYER_TWO);
        $this->assertSame(0, $this->tokenCount($oneUseId));
        $this->jsonPost(
            "/api/v1/crashes/{$this->crashId}/join-requests",
            ['method' => 'token', 'token' => $oneUse['token']],
        );
        $this->assertResponseCode(409);
        $this->authenticate(self::PLAYER_THREE);
        $this->jsonPost(
            "/api/v1/crashes/{$this->crashId}/join-requests",
            ['method' => 'token', 'token' => $oneUse['token']],
        );
        $this->assertResponseCode(422);

        $this->authenticate(self::OWNER);
        $revoked = $this->createToken('code', 'permanent');
        $this->jsonDelete(
            "/api/v1/crashes/{$this->crashId}/join-tokens/{$revoked['id']}",
        );
        $this->assertResponseCode(204);
        $this->assertContractResponse(
            '/crashes/{crashId}/join-tokens/{tokenId}',
            'delete',
            204,
        );
        $this->authenticate(self::PLAYER_FOUR);
        $this->joinWithToken($revoked['token'], 422);
    }

    public function testJoinCodeIdentifiesTheCrash(): void
    {
        $this->enableTokens(false);
        $this->authenticate(self::OWNER);
        $created = $this->createToken('code', 'permanent');
        $this->authenticate(self::PLAYER_FOUR);
        $body = ['method' => 'token', 'token' => $created['token']];
        $this->contract->assertRequest(
            $this,
            '/join-requests',
            'post',
            $body,
        );

        $this->jsonPost('/api/v1/join-requests', $body);

        $this->assertResponseCode(201);
        $this->assertContractResponse('/join-requests', 'post', 201);
        $this->assertSame($this->crashId, $this->responseBody()['data']['crash_id']);
        $this->assertMembership($this->crashId, self::PLAYER_FOUR);
    }

    public function testApprovalRequestsPersistDecisionsAndCreateMembershipOnApproval(): void
    {
        $this->enableTokens(true);
        $this->authenticate(self::PLAYER_ONE);
        $pending = $this->joinPublic();

        $this->assertSame('pending', $pending['status']);
        $this->assertNoMembership($this->crashId, self::PLAYER_ONE);
        $this->get('/api/v1/account/join-requests');
        $this->assertResponseOk();
        $this->assertContractResponse('/account/join-requests', 'get', 200);

        $this->authenticate(self::MODERATOR);
        $this->get("/api/v1/crashes/{$this->crashId}/join-requests");
        $this->assertResponseOk();
        $this->assertContractResponse(
            '/crashes/{crashId}/join-requests',
            'get',
            200,
        );
        $this->get(
            "/api/v1/crashes/{$this->crashId}/join-requests/{$pending['id']}",
        );
        $this->assertResponseOk();
        $this->assertContractResponse(
            '/crashes/{crashId}/join-requests/{requestId}',
            'get',
            200,
        );
        $this->jsonPatch(
            "/api/v1/crashes/{$this->crashId}/join-requests/{$pending['id']}",
            ['status' => 'approved'],
        );

        $this->assertResponseOk();
        $this->assertContractResponse(
            '/crashes/{crashId}/join-requests/{requestId}',
            'patch',
            200,
        );
        $this->assertSame('approved', $this->responseBody()['data']['status']);
        $this->assertMembership($this->crashId, self::PLAYER_ONE);

        $this->authenticate(self::PLAYER_TWO);
        $rejected = $this->joinPublic();
        $this->authenticate(self::OWNER);
        $this->jsonPatch(
            "/api/v1/crashes/{$this->crashId}/join-requests/{$rejected['id']}",
            ['status' => 'rejected'],
        );

        $this->assertResponseOk();
        $this->assertSame('rejected', $this->responseBody()['data']['status']);
        $this->assertNoMembership($this->crashId, self::PLAYER_TWO);
        $this->jsonPatch(
            "/api/v1/crashes/{$this->crashId}/join-requests/{$rejected['id']}",
            ['status' => 'approved'],
        );
        $this->assertResponseCode(409);
    }

    public function testPlayerCanCancelOnlyTheirPendingJoinRequest(): void
    {
        $this->enableTokens(true);
        $this->authenticate(self::PLAYER_ONE);
        $pending = $this->joinPublic();
        $this->jsonDelete(
            "/api/v1/account/join-requests/{$pending['id']}",
        );

        $this->assertResponseCode(204);
        $this->assertContractResponse(
            '/account/join-requests/{requestId}',
            'delete',
            204,
        );
        $this->get('/api/v1/account/join-requests');
        $this->assertSame([], $this->responseBody()['data']);

        $this->authenticate(self::PLAYER_TWO);
        $this->jsonDelete(
            "/api/v1/account/join-requests/{$pending['id']}",
        );
        $this->assertResponseCode(404);
    }

    public function testOneUseApprovalTokenIsConsumedBeforeModerationAndExpiryIsEnforced(): void
    {
        $this->enableTokens(true);
        $this->authenticate(self::OWNER);
        $oneUse = $this->createToken('link', 'one-use');
        $this->authenticate(self::PLAYER_ONE);
        $pending = $this->joinWithToken($oneUse['token']);

        $this->assertSame('pending', $pending['status']);
        $this->assertSame(0, $this->tokenCount($oneUse['id']));
        $this->authenticate(self::MODERATOR);
        $this->jsonPatch(
            "/api/v1/crashes/{$this->crashId}/join-requests/{$pending['id']}",
            ['status' => 'rejected'],
        );
        $this->assertSame('rejected', $this->responseBody()['data']['status']);

        $this->authenticate(self::OWNER);
        $expired = $this->createToken(
            'link',
            'time-limited',
            gmdate('Y-m-d\TH:i:s\Z', time() + 3600),
        );
        ConnectionManager::get('test')->update('crash_join_tokens', [
            'expires_at' => gmdate('Y-m-d H:i:s', time() - 60),
        ], ['id' => $expired['id']]);
        $this->authenticate(self::PLAYER_TWO);
        $this->joinWithToken($expired['token'], 422);
    }

    private function enableTokens(bool $requiresApproval): void
    {
        $this->authenticate(self::OWNER);
        $this->jsonPut(
            "/api/v1/crashes/{$this->crashId}/join-settings",
            [
                'link_enabled' => true,
                'link_requires_approval' => $requiresApproval,
                'public_join_enabled' => true,
                'public_join_requires_approval' => $requiresApproval,
            ],
        );
        $this->assertResponseOk();
    }

    /**
     * @return array<string, mixed>
     */
    private function createToken(
        string $type,
        string $policy,
        ?string $expiresAt = null,
    ): array {
        $body = [
            'token_type' => $type,
            'use_policy' => $policy,
        ];
        if ($expiresAt !== null) {
            $body['expires_at'] = $expiresAt;
        }
        $this->contract->assertRequest(
            $this,
            '/crashes/{crashId}/join-tokens',
            'post',
            $body,
        );
        $this->jsonPost(
            "/api/v1/crashes/{$this->crashId}/join-tokens",
            $body,
        );
        $this->assertResponseCode(201);
        $this->assertContractResponse(
            '/crashes/{crashId}/join-tokens',
            'post',
            201,
        );

        return $this->responseBody()['data'];
    }

    /**
     * @return array<string, mixed>
     */
    private function joinWithToken(string $token, int $status = 201): array
    {
        $body = ['method' => 'token', 'token' => $token];
        $this->contract->assertRequest(
            $this,
            '/crashes/{crashId}/join-requests',
            'post',
            $body,
        );
        $this->jsonPost(
            "/api/v1/crashes/{$this->crashId}/join-requests",
            $body,
        );
        $this->assertResponseCode($status);
        if ($status !== 201) {
            $this->assertContractResponse(
                '/crashes/{crashId}/join-requests',
                'post',
                $status,
            );

            return $this->responseBody();
        }
        $this->assertContractResponse(
            '/crashes/{crashId}/join-requests',
            'post',
            201,
        );

        return $this->responseBody()['data'];
    }

    /**
     * @return array<string, mixed>
     */
    private function joinPublic(): array
    {
        $body = ['method' => 'public'];
        $this->contract->assertRequest(
            $this,
            '/crashes/{crashId}/join-requests',
            'post',
            $body,
        );
        $this->jsonPost(
            "/api/v1/crashes/{$this->crashId}/join-requests",
            $body,
        );
        $this->assertResponseCode(201);
        $this->assertContractResponse(
            '/crashes/{crashId}/join-requests',
            'post',
            201,
        );

        return $this->responseBody()['data'];
    }

    private function createPublicCrash(string $name): int
    {
        $id = $this->createCrash($name, true);
        $this->addMembership($id, self::OWNER, 'owner');

        return $id;
    }

    private function createCrash(string $name, bool $isPublic): int
    {
        $connection = ConnectionManager::get('test');
        $timestamp = date('Y-m-d H:i:s');
        $connection->insert('crashes', [
            'name' => $name,
            'description' => 'Join lifecycle test.',
            'is_public' => $isPublic,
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
        string $subject,
        string $role,
    ): void {
        ConnectionManager::get('test')->insert('crash_memberships', [
            'crash_id' => $crashId,
            'account_id' => $this->accountId($subject),
            'role' => $role,
            'created_at' => date('Y-m-d H:i:s'),
        ]);
    }

    private function createCrashDeposit(): int
    {
        $connection = ConnectionManager::get('test');
        $timestamp = date('Y-m-d H:i:s');
        if (
            $connection->selectQuery()
                ->select(['system_address'])
                ->from('systems')
                ->where(['system_address' => 987654321])
                ->execute()
                ->fetch('assoc') === false
        ) {
            $connection->insert('systems', [
                'system_address' => 987654321,
                'name' => 'Join Download System',
            ]);
        }
        $systemAddress = (int)$connection->selectQuery()
            ->select(['system_address'])
            ->from('systems')
            ->where(['system_address' => 987654321])
            ->execute()
            ->fetch('assoc')['system_address'];
        $connection->insert('bodies', [
            'identity_key' => 'join-download-body',
            'body_id' => 3,
            'body' => 'Join Download Body',
            'radius' => 500000.0,
            'system_address' => $systemAddress,
        ]);
        $bodyId = (int)$connection->selectQuery()
            ->select(['id'])
            ->from('bodies')
            ->where(['identity_key' => 'join-download-body'])
            ->execute()
            ->fetch('assoc')['id'];
        $connection->insert('deposits', [
            'deposit_type' => 'crash',
            'crash_id' => $this->crashId,
            'body_record_id' => $bodyId,
            'location' => 1,
            'commander' => 'anonymous',
            'latitude' => 10.0,
            'longitude' => 20.0,
            'material' => 'Monazite',
            'rigs' => 4,
            'amount' => 'High',
            'density' => 'High',
            'depleted' => false,
            'received_at' => $timestamp,
            'created_at' => $timestamp,
        ]);

        return (int)$connection->selectQuery()
            ->select(['id'])
            ->from('deposits')
            ->where([
                'deposit_type' => 'crash',
                'crash_id' => $this->crashId,
            ])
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

    private function crashIsPublic(int $crashId, bool $isPublic): void
    {
        ConnectionManager::get('test')->update(
            'crashes',
            ['is_public' => $isPublic],
            ['id' => $crashId],
        );
    }

    public function testJoinRequiresCommanderDisplayName(): void
    {
        $this->enableTokens(false);
        $accountId = $this->accountId(self::PLAYER_ONE);
        ConnectionManager::get('test')->update('accounts', [
            'commander_display_name' => null,
        ], ['id' => $accountId]);
        $this->authenticate(self::PLAYER_ONE);

        $this->jsonPost(
            "/api/v1/crashes/{$this->crashId}/join-requests",
            ['method' => 'public'],
        );

        $this->assertResponseCode(409);
        $this->assertContractResponse(
            '/crashes/{crashId}/join-requests',
            'post',
            409,
        );
        $this->assertStringContainsString(
            'commander display name',
            $this->responseBody()['detail'],
        );
        $this->assertSame(
            0,
            $this->membershipCount($this->crashId, self::PLAYER_ONE),
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function crash(int $crashId): array
    {
        return ConnectionManager::get('test')->selectQuery()
            ->select(['is_public'])
            ->from('crashes')
            ->where(['id' => $crashId])
            ->execute()
            ->fetch('assoc');
    }

    private function authenticate(string $subject): void
    {
        $this->session([
            'CrashCollective.account_id' => $this->accountId($subject),
        ]);
    }

    private function assertMembership(int $crashId, string $subject): void
    {
        $this->assertSame(1, $this->membershipCount($crashId, $subject));
    }

    private function assertNoMembership(int $crashId, string $subject): void
    {
        $this->assertSame(0, $this->membershipCount($crashId, $subject));
    }

    private function membershipCount(int $crashId, string $subject): int
    {
        return (int)ConnectionManager::get('test')->selectQuery()
            ->select(['count' => 'COUNT(*)'])
            ->from('crash_memberships')
            ->where([
                'crash_id' => $crashId,
                'account_id' => $this->accountId($subject),
            ])
            ->execute()
            ->fetch('assoc')['count'];
    }

    private function tokenCount(int $tokenId): int
    {
        return (int)ConnectionManager::get('test')->selectQuery()
            ->select(['count' => 'COUNT(*)'])
            ->from('crash_join_tokens')
            ->where(['id' => $tokenId])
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

    private function jsonPost(string $path, array $body): void
    {
        $this->enableCsrfToken();
        $this->post($path, (string)json_encode($body, JSON_THROW_ON_ERROR));
    }

    private function jsonPut(string $path, array $body): void
    {
        $this->enableCsrfToken();
        $this->put($path, (string)json_encode($body, JSON_THROW_ON_ERROR));
    }

    private function jsonPatch(string $path, array $body): void
    {
        $this->enableCsrfToken();
        $this->patch($path, (string)json_encode($body, JSON_THROW_ON_ERROR));
    }

    private function jsonDelete(string $path): void
    {
        $this->enableCsrfToken();
        $this->delete($path);
    }
}
