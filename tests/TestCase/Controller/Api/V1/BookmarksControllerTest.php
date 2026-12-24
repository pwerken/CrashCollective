<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller\Api\V1;

use App\Model\Service\CrashBookmarkAccessService;
use App\Model\Service\PluginKeyManager;
use App\Test\Support\OpenApiContract;
use Cake\Datasource\ConnectionManager;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;

class BookmarksControllerTest extends TestCase
{
    use IntegrationTestTrait;

    protected array $fixtures = ['app.BrowserAccounts'];

    private const ACCOUNT_SUBJECT = 'browser-account-subject';
    private const OTHER_ACCOUNT_SUBJECT = 'browser-other-account-subject';
    private OpenApiContract $contract;

    protected function setUp(): void
    {
        parent::setUp();

        $this->contract = OpenApiContract::load();
        $connection = ConnectionManager::get('test');
        $connection->delete('deposits', ['commander' => 'Browser Commander']);
        $connection->delete('bodies', ['identity_key' => 'browser-body']);
        $connection->delete('systems', ['system_address' => 123456]);
        $accountId = $this->accountId(self::ACCOUNT_SUBJECT);
        $this->session(['CrashCollective.account_id' => $accountId]);
        $otherAccountId = $this->accountId(self::OTHER_ACCOUNT_SUBJECT);
        $bodyId = $this->createBody();
        for ($index = 1; $index <= 28; $index++) {
            $this->createDeposit($accountId, $bodyId, $index);
        }

        $this->createDeposit($otherAccountId, $bodyId, 1);
        $this->createDeposit($accountId, $bodyId, 999, removed: true);
        $connection->update('deposits', [
            'material' => 'Monazite',
            'density' => 'High',
            'amount' => 'Medium',
            'rigs' => 5,
            'location' => 5,
        ], [
            'account_id' => $accountId,
            'plugin_deposit_id' => 5,
        ]);
        $connection->update('deposits', [
            'material' => 'Monazite',
            'rigs' => 3,
        ], [
            'account_id' => $accountId,
            'plugin_deposit_id' => 6,
        ]);
        $connection->update('deposits', [
            'material' => 'Bromellite',
            'rigs' => 5,
        ], [
            'account_id' => $accountId,
            'plugin_deposit_id' => 7,
        ]);
        $connection->update('deposits', [
            'material' => 'Monazite',
            'density' => 'High',
            'amount' => 'Medium',
            'rigs' => 6,
        ], [
            'account_id' => $accountId,
            'plugin_deposit_id' => 8,
        ]);
        $connection->update('deposits', [
            'material' => 'Monazite',
            'rigs' => 5,
            'location' => 5,
        ], [
            'account_id' => $otherAccountId,
            'plugin_deposit_id' => 1,
        ]);
    }

    protected function tearDown(): void
    {
        $connection = ConnectionManager::get('test');
        $connection->delete('crashes', ['name IN' => [
            'Overview Test Crash',
            'Browser Accessible Crash',
            'Browser Hidden Crash',
            'Bookmark Overlap Crash',
        ]]);
        $accountIds = [
            $this->accountId(self::ACCOUNT_SUBJECT),
            $this->accountId(self::OTHER_ACCOUNT_SUBJECT),
        ];
        $connection->delete('location_materials', [
            'account_id IN' => $accountIds,
        ]);
        $connection->delete('plugin_feed_events', ['account_id IN' => $accountIds]);
        $connection->delete('deposits', ['account_id IN' => $accountIds]);
        $connection->delete('bodies', [
            'identity_key LIKE' => 'browser-hierarchy-%',
        ]);
        $connection->delete('bodies', ['identity_key' => 'browser-body']);
        $connection->delete('systems', ['system_address IN' => [
            123456,
            987654,
            10491,
            10492,
        ]]);
        $connection->delete('accounts', ['frontier_subject IN' => [
            self::ACCOUNT_SUBJECT,
            self::OTHER_ACCOUNT_SUBJECT,
        ]]);
        parent::tearDown();
    }

    public function testOverviewReturnsAccountSummaryAndRecentBookmarks(): void
    {
        $connection = ConnectionManager::get('test');
        $timestamp = date('Y-m-d H:i:s');
        $connection->insert('crashes', [
            'name' => 'Overview Test Crash',
            'description' => null,
            'is_public' => false,
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ]);
        $crashId = (int)$connection->selectQuery()
            ->select(['id'])
            ->from('crashes')
            ->where(['name' => 'Overview Test Crash'])
            ->execute()
            ->fetch('assoc')['id'];
        $connection->insert('crash_memberships', [
            'crash_id' => $crashId,
            'account_id' => $this->accountId(self::ACCOUNT_SUBJECT),
            'role' => 'member',
            'created_at' => $timestamp,
        ]);
        $this->get('/api/v1/overview');

        $this->assertResponseOk();
        $this->assertHeader('Cache-Control', 'no-store');
        $this->assertContractResponse('/overview', 'get', 200);
        $body = $this->responseBody()['data'];
        $this->assertSame(28, $body['bookmark_count']);
        $this->assertSame(1, $body['system_count']);
        $this->assertSame(1, $body['crash_count']);
        $this->assertFalse($body['plugin_key_active']);
        $this->assertSame(
            $body['recent_bookmarks'][0]['received_at'],
            $body['latest_received_at'],
        );
        $this->assertCount(5, $body['recent_bookmarks']);
        $this->assertLessThanOrEqual(5, count($body['recent_bookmarks']));
        $this->assertArrayHasKey('density', $body['recent_bookmarks'][0]);
        $this->assertArrayHasKey('rigs', $body['recent_bookmarks'][0]);
        $this->assertGreaterThan(
            $body['recent_bookmarks'][1]['id'],
            $body['recent_bookmarks'][0]['id'],
        );

        $account = $this->getTableLocator()
            ->get('Accounts')
            ->get($this->accountId(self::ACCOUNT_SUBJECT));
        (new PluginKeyManager())->issue($account);
        $this->get('/api/v1/overview');

        $this->assertTrue($this->responseBody()['data']['plugin_key_active']);
    }

    public function testCollectionUsesContractEnvelopeAndCursorPagination(): void
    {
        $this->get('/api/v1/bookmarks');

        $this->assertResponseOk();
        $this->assertContentType('application/json');
        $this->assertHeader('Cache-Control', 'no-store');
        $firstPage = $this->responseBody();
        $this->assertContractResponse('/bookmarks', 'get', 200);
        $this->assertArrayHasKey('data', $firstPage);
        $this->assertArrayHasKey('meta', $firstPage);
        $this->assertCount(25, $firstPage['data']);
        $this->assertIsString($firstPage['meta']['next_cursor']);
        $this->assertSame(28, $firstPage['meta']['total_count']);
        $this->assertSame('source', $firstPage['data'][0]['deposit_type']);
        $this->assertSame('Browser System', $firstPage['data'][0]['system_name']);
        $this->assertSame(1, $firstPage['data'][0]['location_key']);
        $this->assertArrayNotHasKey('account_id', $firstPage['data'][0]);
        $this->assertArrayNotHasKey('plugin_deposit_id', $firstPage['data'][0]);
        $this->assertArrayNotHasKey('payload_snapshot', $firstPage['data'][0]);

        $this->get('/api/v1/bookmarks?' . http_build_query([
            'cursor' => $firstPage['meta']['next_cursor'],
        ]));

        $this->assertResponseOk();
        $secondPage = $this->responseBody();
        $this->assertCount(3, $secondPage['data']);
        $this->assertNull($secondPage['meta']['next_cursor']);
        $this->assertSame(28, $secondPage['meta']['total_count']);
        $this->assertGreaterThan(
            $firstPage['data'][24]['id'],
            $secondPage['data'][0]['id'],
        );
    }

    public function testCollectionRejectsInvalidPaginationAndUnknownParameters(): void
    {
        foreach (['0', '101', '1.5', 'invalid'] as $limit) {
            $this->get('/api/v1/bookmarks?' . http_build_query([
                'limit' => $limit,
            ]));

            $this->assertValidationProblem('limit');
        }

        $this->get('/api/v1/bookmarks?' . http_build_query(['unexpected' => 'x']));

        $this->assertValidationProblem('unexpected');
    }

    public function testCollectionRejectsMalformedCursor(): void
    {
        $this->get('/api/v1/bookmarks?' . http_build_query([
            'cursor' => 'not-a-cursor',
        ]));

        $this->assertValidationProblem('cursor');
    }

    public function testCollectionHonorsExplicitLimit(): void
    {
        $this->get('/api/v1/bookmarks?' . http_build_query(['limit' => '1']));

        $this->assertResponseOk();
        $body = $this->responseBody();
        $this->assertCount(1, $body['data']);
        $this->assertIsString($body['meta']['next_cursor']);
    }

    public function testCollectionCombinesEverySelectedFilterWithAnd(): void
    {
        $this->get('/api/v1/bookmarks?' . http_build_query([
            'scope' => 'personal',
            'system_address' => '123456',
            'system_name' => 'Browser System',
            'body_id' => '7',
            'location_key' => '5',
            'commodity' => 'Monazite',
            'density' => 'High',
            'amount' => 'Medium',
            'rigs' => '5',
        ]));

        $this->assertResponseOk();
        $body = $this->responseBody();
        $this->assertCount(1, $body['data']);
        $this->assertSame(5, $body['data'][0]['location_key']);
        $this->assertSame('Monazite', $body['data'][0]['material']);
        $this->assertSame('High', $body['data'][0]['density']);
        $this->assertSame('Medium', $body['data'][0]['amount']);
        $this->assertSame(5, $body['data'][0]['rigs']);
    }

    public function testHierarchyEndpointsPaginateOnlySystems(): void
    {
        $accountId = $this->accountId(self::ACCOUNT_SUBJECT);
        $otherAccountId = $this->accountId(self::OTHER_ACCOUNT_SUBJECT);
        $secondBodyId = $this->createHierarchyBody(
            'browser-hierarchy-body',
            123456,
            'Browser System',
            8,
            'Browser Body 10',
        );
        $privateBodyId = $this->createHierarchyBody(
            'browser-hierarchy-private',
            987654,
            'Private Other System',
            1,
            'Private Body',
        );
        $this->createDeposit($accountId, $secondBodyId, 100);
        $this->createDeposit($accountId, $secondBodyId, 101);
        $this->createDeposit($accountId, $secondBodyId, 0);
        $this->createDeposit($otherAccountId, $privateBodyId, 102);

        $this->get('/api/v1/systems?' . http_build_query([
            'query' => 'Browser',
            'limit' => '1',
        ]));

        $this->assertResponseOk();
        $systems = $this->responseBody();
        $this->assertCount(1, $systems['data']);
        $this->assertNull($systems['meta']['next_cursor']);
        $this->assertSame(1, $systems['meta']['total_count']);
        $this->assertSame('Browser System', $systems['data'][0]['system_name']);
        $this->assertSame(2, $systems['data'][0]['body_count']);
        $this->assertSame(31, $systems['data'][0]['bookmark_count']);
        $this->assertContractResponse('/systems', 'get', 200);

        $this->get('/api/v1/systems?query=Private');
        $this->assertResponseOk();
        $this->assertSame([], $this->responseBody()['data']);

        $this->get('/api/v1/bodies?' . http_build_query([
            'system_address' => '123456',
        ]));

        $this->assertResponseOk();
        $bodyPage = $this->responseBody();
        $this->assertCount(2, $bodyPage['data']);
        $this->assertSame('Browser Body 3', $bodyPage['data'][0]['body_name']);
        $this->assertSame('Browser Body 10', $bodyPage['data'][1]['body_name']);
        $this->assertSame(28, $bodyPage['data'][0]['bookmark_count']);
        $this->assertNull($bodyPage['meta']['next_cursor']);
        $this->assertSame(2, $bodyPage['meta']['total_count']);
        $this->assertContractResponse('/bodies', 'get', 200);
        $this->assertSame(
            $secondBodyId,
            $bodyPage['data'][1]['body_record_id'],
        );
        $this->assertSame(3, $bodyPage['data'][1]['bookmark_count']);

        $this->get("/api/v1/bodies/{$secondBodyId}/locations");

        $this->assertResponseOk();
        $locationPage = $this->responseBody();
        $this->assertSame(
            [0, 100, 101],
            array_column($locationPage['data'], 'location_key'),
        );
        $this->assertNull($locationPage['meta']['next_cursor']);
        $this->assertSame(3, $locationPage['meta']['total_count']);
        $this->assertContractResponse('/bodies/{bodyId}/locations', 'get', 200);

        $this->get('/api/v1/bookmarks?' . http_build_query([
            'body_record_id' => $secondBodyId,
            'location_key' => 100,
        ]));

        $this->assertResponseOk();
        $this->assertCount(1, $this->responseBody()['data']);
        $this->assertSame(
            $secondBodyId,
            $this->responseBody()['data'][0]['body_record_id'],
        );
    }

    public function testHierarchyFiltersKeepFacetValuesContextual(): void
    {
        $this->get('/api/v1/bookmark-facets?' . http_build_query([
            'commodity' => 'Monazite',
            'density' => 'High',
            'amount' => 'Medium',
        ]));

        $this->assertResponseOk();
        $facets = $this->responseBody()['data'];
        $this->assertSame(['Monazite'], $facets['commodities']);
        $this->assertSame(['High'], $facets['densities']);
        $this->assertSame(['Medium'], $facets['amounts']);
        $this->assertSame([5, 6], $facets['rigs']);
        $this->assertContractResponse('/bookmark-facets', 'get', 200);
    }

    public function testPrivateSeenOnlyBodiesAndLocationsAreBrowsable(): void
    {
        $bodyId = $this->createHierarchyBody(
            'browser-hierarchy-seen-only',
            10491,
            'Seen Only System',
            8,
            'Seen Only Body',
        );
        $accountId = $this->accountId(self::ACCOUNT_SUBJECT);
        $connection = ConnectionManager::get('test');
        foreach (['Gold', 'Platinum'] as $material) {
            $connection->insert('location_materials', [
                'account_id' => $accountId,
                'body_record_id' => $bodyId,
                'location_key' => 4,
                'material_key' => $material,
                'material' => $material,
                'saved_at' => date('Y-m-d H:i:s'),
                'revision' => 1,
                'deleted' => 0,
                'created_at' => date('Y-m-d H:i:s'),
                'updated_at' => date('Y-m-d H:i:s'),
            ]);
        }
        $this->get('/api/v1/systems?query=Seen%20Only');
        $this->assertResponseOk();
        $systems = $this->responseBody()['data'];
        $this->assertCount(1, $systems);
        $this->assertSame('Seen Only System', $systems[0]['system_name']);
        $this->assertSame(1, $systems[0]['body_count']);
        $this->assertSame(0, $systems[0]['bookmark_count']);

        $this->get('/api/v1/bodies?system_name=Seen%20Only%20System');
        $this->assertResponseOk();
        $bodies = $this->responseBody()['data'];
        $this->assertCount(1, $bodies);
        $this->assertSame(1, $bodies[0]['location_count']);
        $this->assertSame(0, $bodies[0]['bookmark_count']);

        $this->get("/api/v1/bodies/{$bodyId}/locations");
        $this->assertResponseOk();
        $locations = $this->responseBody()['data'];
        $this->assertCount(1, $locations);
        $this->assertSame(4, $locations[0]['location_key']);
        $this->assertSame(0, $locations[0]['bookmark_count']);
        $this->assertTrue($locations[0]['has_commodity_record']);
        $this->assertSame(
            ['Gold', 'Platinum'],
            $locations[0]['materials'],
        );

        $this->session([
            'CrashCollective.account_id' => $this->accountId(
                self::OTHER_ACCOUNT_SUBJECT,
            ),
        ]);
        $this->get('/api/v1/systems?query=Seen%20Only');
        $this->assertResponseOk();
        $this->assertSame([], $this->responseBody()['data']);
    }

    public function testSystemFilterMatchesTextAsItIsTyped(): void
    {
        $accountId = $this->accountId(self::ACCOUNT_SUBJECT);
        $bodyId = $this->createHierarchyBody(
            'browser-hierarchy-substring',
            10491,
            'HIP 10491',
            1,
            'HIP 10491 A 1',
        );
        $this->createDeposit($accountId, $bodyId, 998);

        $this->get('/api/v1/systems?query=i');

        $this->assertResponseOk();
        $this->assertSame(
            ['HIP 10491'],
            array_column($this->responseBody()['data'], 'system_name'),
        );
        $this->assertContractResponse('/systems', 'get', 200);
    }

    public function testMaterialSystemFilterEscapesLikeWildcards(): void
    {
        $bodyId = $this->createHierarchyBody(
            'browser-hierarchy-seen-literal',
            10492,
            'Seen 100%_System',
            9,
            'Seen Wildcard Body',
        );
        ConnectionManager::get('test')->insert('location_materials', [
            'account_id' => $this->accountId(self::ACCOUNT_SUBJECT),
            'body_record_id' => $bodyId,
            'location_key' => 1,
            'material_key' => 'Gold',
            'material' => 'Gold',
            'saved_at' => date('Y-m-d H:i:s'),
            'revision' => 1,
            'deleted' => 0,
            'created_at' => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s'),
        ]);

        $this->get('/api/v1/systems?query=' . urlencode('100%_'));

        $this->assertResponseOk();
        $this->assertSame(
            ['Seen 100%_System'],
            array_column($this->responseBody()['data'], 'system_name'),
        );
    }

    public function testCollectionDoesNotReturnAnotherAccountsMatchingBookmark(): void
    {
        $this->get('/api/v1/bookmarks?' . http_build_query([
            'system_address' => '123456',
            'location_key' => '5',
            'commodity' => 'Monazite',
            'rigs' => '5',
        ]));

        $this->assertResponseOk();
        $body = $this->responseBody();
        $this->assertCount(1, $body['data']);
        $this->assertSame(
            $this->accountId(self::ACCOUNT_SUBJECT),
            (int)ConnectionManager::get('test')->selectQuery()
                ->select(['account_id'])
                ->from('deposits')
                ->where(['id' => $body['data'][0]['id']])
                ->execute()
                ->fetch('assoc')['account_id'],
        );
    }

    public function testRigsFilterMatchesTheSelectedCountAndHigherCounts(): void
    {
        $this->get('/api/v1/bookmarks?' . http_build_query([
            'commodity' => 'Monazite',
            'density' => 'High',
            'amount' => 'Medium',
            'rigs' => '5',
        ]));

        $this->assertResponseOk();
        $body = $this->responseBody();
        $this->assertCount(2, $body['data']);
        $this->assertSame([5, 6], array_map(
            static fn(array $bookmark): int => $bookmark['rigs'],
            $body['data'],
        ));
    }

    public function testBlankFiltersDoNotRestrictResults(): void
    {
        $this->get('/api/v1/bookmarks?' . http_build_query([
            'system_name' => '',
            'commodity' => '',
            'density' => '',
            'amount' => '',
            'rigs' => '',
        ]));

        $this->assertResponseOk();
        $this->assertCount(25, $this->responseBody()['data']);
    }

    public function testCollectionValidatesFilterValues(): void
    {
        $invalidFilters = [
            'scope' => 'owner',
            'crash_id' => '0',
            'system_address' => '-1',
            'system_name' => str_repeat('x', 256),
            'body_id' => '1.5',
            'location_key' => '-1',
            'commodity' => str_repeat('x', 256),
            'density' => 'Unknown',
            'amount' => 'Unknown',
            'rigs' => '7',
        ];

        foreach ($invalidFilters as $field => $value) {
            $this->get('/api/v1/bookmarks?' . http_build_query([$field => $value]));

            $this->assertValidationProblem($field);
        }
    }

    public function testCollectionScopesCrashBookmarksToNoCurrentRecords(): void
    {
        $this->get('/api/v1/bookmarks?' . http_build_query(['scope' => 'crash']));

        $this->assertResponseOk();
        $body = $this->responseBody();
        $this->assertSame([], $body['data']);
        $this->assertNull($body['meta']['next_cursor']);

        $this->get('/api/v1/bookmarks?' . http_build_query(['crash_id' => '1']));

        $this->assertResponseOk();
        $this->assertSame([], $this->responseBody()['data']);
    }

    public function testCrashScopesReturnOnlyCurrentMembershipBookmarks(): void
    {
        $connection = ConnectionManager::get('test');
        $timestamp = date('Y-m-d H:i:s');
        $crashIds = [];
        foreach (['Browser Accessible Crash', 'Browser Hidden Crash'] as $name) {
            $connection->insert('crashes', [
                'name' => $name,
                'description' => null,
                'is_public' => false,
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ]);
            $crashIds[$name] = (int)$connection->selectQuery()
                ->select(['id'])
                ->from('crashes')
                ->where(['name' => $name])
                ->execute()
                ->fetch('assoc')['id'];
        }
        $connection->insert('crash_memberships', [
            'crash_id' => $crashIds['Browser Accessible Crash'],
            'account_id' => $this->accountId(self::ACCOUNT_SUBJECT),
            'role' => 'member',
            'created_at' => $timestamp,
        ]);
        $bodyId = (int)$connection->selectQuery()
            ->select(['id'])
            ->from('bodies')
            ->where(['identity_key' => 'browser-body'])
            ->execute()
            ->fetch('assoc')['id'];
        $accessibleId = $this->createCrashDeposit(
            $crashIds['Browser Accessible Crash'],
            $bodyId,
            'Monazite',
        );
        $hiddenId = $this->createCrashDeposit(
            $crashIds['Browser Hidden Crash'],
            $bodyId,
            'Alexandrite',
        );

        $this->get('/api/v1/bookmarks?scope=crash');

        $this->assertResponseOk();
        $this->assertCount(1, $this->responseBody()['data']);
        $bookmark = $this->responseBody()['data'][0];
        $this->assertSame($accessibleId, $bookmark['id']);
        $this->assertSame('crash', $bookmark['deposit_type']);
        $this->assertSame(
            $crashIds['Browser Accessible Crash'],
            $bookmark['crash_id'],
        );

        $this->get(
            "/api/v1/crashes/{$crashIds['Browser Accessible Crash']}/recent-bookmarks",
        );
        $this->assertResponseOk();
        $this->assertCount(1, $this->responseBody()['data']);
        $this->assertSame($accessibleId, $this->responseBody()['data'][0]['id']);

        $this->get('/api/v1/bookmarks?scope=crash&crash_id='
            . $crashIds['Browser Hidden Crash']);
        $this->assertResponseOk();
        $this->assertSame([], $this->responseBody()['data']);
        $this->get(
            "/api/v1/crashes/{$crashIds['Browser Hidden Crash']}/recent-bookmarks",
        );
        $this->assertResponseOk();
        $this->assertSame([], $this->responseBody()['data']);

        $this->get("/api/v1/bookmarks/{$hiddenId}");
        $this->assertResponseCode(404);
    }

    public function testViewReturnsOnlyAnOwnedBookmark(): void
    {
        $accountId = $this->accountId(self::ACCOUNT_SUBJECT);
        $owned = ConnectionManager::get('test')->selectQuery()
            ->select(['id'])
            ->from('deposits')
            ->where(['account_id' => $accountId])
            ->orderBy(['id' => 'ASC'])
            ->execute()
            ->fetch('assoc');
        $other = ConnectionManager::get('test')->selectQuery()
            ->select(['id'])
            ->from('deposits')
            ->where(['account_id' => $this->accountId(self::OTHER_ACCOUNT_SUBJECT)])
            ->execute()
            ->fetch('assoc');

        $this->get('/api/v1/bookmarks/' . $owned['id']);

        $this->assertResponseOk();
        $this->assertSame((int)$owned['id'], $this->responseBody()['data']['id']);
        $this->assertContractResponse('/bookmarks/{depositId}', 'get', 200);

        $this->get('/api/v1/bookmarks/' . $other['id']);

        $this->assertResponseCode(404);
        $this->assertContentType('application/problem+json');
        $this->assertContractResponse('/bookmarks/{depositId}', 'get', 404);
    }

    private function createCrashDeposit(
        int $crashId,
        int $bodyId,
        string $material,
    ): int {
        $connection = ConnectionManager::get('test');
        $timestamp = date('Y-m-d H:i:s');
        $connection->insert('deposits', [
            'deposit_type' => 'crash',
            'account_id' => null,
            'crash_id' => $crashId,
            'plugin_deposit_id' => null,
            'body_record_id' => $bodyId,
            'location' => 5,
            'commander' => 'Team Miner',
            'latitude' => 1.25,
            'longitude' => 2.5,
            'heading' => null,
            'material' => $material,
            'rigs' => 4,
            'amount' => 'High',
            'density' => 'Medium',
            'terrain' => 'Rocky',
            'depleted' => false,
            'received_at' => $timestamp,
            'payload_snapshot' => null,
            'created_at' => $timestamp,
        ]);

        return (int)$connection->selectQuery()
            ->select(['id'])
            ->from('deposits')
            ->where([
                'crash_id' => $crashId,
                'material' => $material,
            ])
            ->orderBy(['id' => 'DESC'])
            ->execute()
            ->fetch('assoc')['id'];
    }

    public function testDeleteHardDeletesOnlyTheOwnedSource(): void
    {
        $accountId = $this->accountId(self::ACCOUNT_SUBJECT);
        $owned = ConnectionManager::get('test')->selectQuery()
            ->select('*')
            ->from('deposits')
            ->where([
                'account_id' => $accountId,
            ])
            ->orderBy(['id' => 'ASC'])
            ->execute()
            ->fetch('assoc');
        $this->assertIsArray($owned);

        $this->enableCsrfToken();
        $this->delete('/api/v1/bookmarks/' . $owned['id']);

        $this->assertResponseCode(204);
        $this->assertHeader('Cache-Control', 'no-store');
        $this->assertContractResponse('/bookmarks/{depositId}', 'delete', 204);
        $stored = ConnectionManager::get('test')->selectQuery()
            ->select(['id'])
            ->from('deposits')
            ->where(['id' => $owned['id']])
            ->execute()
            ->fetch('assoc');
        $this->assertFalse($stored);
        $event = ConnectionManager::get('test')->selectQuery()
            ->select(['change_type', 'payload_snapshot'])
            ->from('plugin_feed_events')
            ->where(['deposit_id' => $owned['id']])
            ->execute()
            ->fetch('assoc');
        $this->assertSame('deleted', $event['change_type']);
        $this->assertSame(
            ['id' => (int)$owned['id'], 'deleted' => true],
            json_decode($event['payload_snapshot'], true, flags: JSON_THROW_ON_ERROR),
        );

        $this->delete('/api/v1/bookmarks/' . $owned['id']);

        $this->assertResponseCode(404);
    }

    public function testDeleteCannotRemoveAnotherAccountsSource(): void
    {
        $other = ConnectionManager::get('test')->selectQuery()
            ->select(['id'])
            ->from('deposits')
            ->where(['account_id' => $this->accountId(self::OTHER_ACCOUNT_SUBJECT)])
            ->execute()
            ->fetch('assoc');
        $this->assertIsArray($other);

        $this->enableCsrfToken();
        $this->delete('/api/v1/bookmarks/' . $other['id']);

        $this->assertResponseCode(404);
        $this->assertContentType('application/problem+json');
        $stored = ConnectionManager::get('test')->selectQuery()
            ->select(['id'])
            ->from('deposits')
            ->where(['id' => $other['id']])
            ->execute()
            ->fetch('assoc');
        $this->assertIsArray($stored);
    }

    public function testSourceRemovalTombstonesSourceAndReinsertsAccessibleCrashMatch(): void
    {
        $accountId = $this->accountId(self::ACCOUNT_SUBJECT);
        $source = ConnectionManager::get('test')->selectQuery()
            ->select(['id', 'body_record_id'])
            ->from('deposits')
            ->where([
                'account_id' => $accountId,
                'deposit_type' => 'source',
            ])
            ->orderBy(['id' => 'ASC'])
            ->execute()
            ->fetch('assoc');
        $timestamp = date('Y-m-d H:i:s');
        $connection = ConnectionManager::get('test');
        $connection->insert('crashes', [
            'name' => 'Bookmark Overlap Crash',
            'description' => null,
            'is_public' => false,
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ]);
        $crashId = (int)$connection->selectQuery()
            ->select(['id'])
            ->from('crashes')
            ->where(['name' => 'Bookmark Overlap Crash'])
            ->execute()
            ->fetch('assoc')['id'];
        $connection->insert('crash_memberships', [
            'crash_id' => $crashId,
            'account_id' => $accountId,
            'role' => 'owner',
            'created_at' => $timestamp,
        ]);
        $crashDepositId = $this->createCrashDeposit(
            $crashId,
            (int)$source['body_record_id'],
            'Monazite',
        );
        ConnectionManager::get('test')->update(
            'deposits',
            ['commander' => 'Preserved Attribution'],
            ['id' => $crashDepositId],
        );
        (new CrashBookmarkAccessService())
            ->publishCrashCopiesForMember($accountId, $crashId);

        $this->enableCsrfToken();
        $this->delete('/api/v1/bookmarks/' . $source['id']);

        $this->assertResponseCode(204);
        $events = $connection->selectQuery()
            ->select(['deposit_id', 'change_type', 'revision'])
            ->from('plugin_feed_events')
            ->where([
                'account_id' => $accountId,
                'deposit_id IN' => [(int)$source['id'], $crashDepositId],
            ])
            ->orderBy(['revision' => 'DESC'])
            ->execute()
            ->fetchAll('assoc');
        $this->assertSame('upsert', $events[0]['change_type']);
        $this->assertSame($crashDepositId, (int)$events[0]['deposit_id']);
        $this->assertSame('deleted', $events[1]['change_type']);
        $this->assertSame((int)$source['id'], (int)$events[1]['deposit_id']);
        $this->assertSame(
            'Preserved Attribution',
            ConnectionManager::get('test')->selectQuery()
                ->select(['commander'])
                ->from('deposits')
                ->where(['id' => $crashDepositId])
                ->execute()
                ->fetch('assoc')['commander'],
        );
    }

    public function testDeleteValidatesTheDepositId(): void
    {
        $this->enableCsrfToken();
        $this->delete('/api/v1/bookmarks/not-an-id');

        $this->assertValidationProblem(
            'deposit_id',
            '/bookmarks/{depositId}',
            'delete',
        );
    }

    public function testMissingSessionAccountReturnsProblemResponse(): void
    {
        $this->session(['CrashCollective.account_id' => 999999]);

        $this->get('/api/v1/bookmarks');

        $this->assertResponseCode(401);
        $this->assertContentType('application/problem+json');
        $body = $this->responseBody();
        $this->assertContractResponse('/bookmarks', 'get', 401);
        $this->assertSame(401, $body['status']);
        $this->assertSame('Authentication required', $body['title']);

        $this->get('/api/v1/overview');

        $this->assertResponseCode(401);
        $this->assertContractResponse('/overview', 'get', 401);
    }

    public function testAuthenticatedSessionUsesItsAccount(): void
    {
        $accounts = $this->getTableLocator()->get('Accounts');
        $accounts->updateAll(
            ['plugin_key_digest' => null],
            ['frontier_subject' => self::OTHER_ACCOUNT_SUBJECT],
        );
        $accounts->updateAll(
            ['plugin_key_digest' => 'test-digest'],
            ['frontier_subject' => self::ACCOUNT_SUBJECT],
        );
        $this->get('/api/v1/bookmarks');

        $this->assertResponseOk();
        $this->assertCount(25, $this->responseBody()['data']);
    }

    public function testInvalidSessionDoesNotFallbackToPluginAccount(): void
    {
        $accounts = $this->getTableLocator()->get('Accounts');
        $accounts->updateAll(
            ['plugin_key_digest' => 'test-digest-a'],
            ['frontier_subject' => self::ACCOUNT_SUBJECT],
        );
        $accounts->updateAll(
            ['plugin_key_digest' => 'test-digest-b'],
            ['frontier_subject' => self::OTHER_ACCOUNT_SUBJECT],
        );
        $this->session(['CrashCollective.account_id' => 999999]);

        $this->get('/api/v1/bookmarks');

        $this->assertResponseCode(401);
    }

    /**
     * @return int
     */
    private function createBody(): int
    {
        $connection = ConnectionManager::get('test');
        if (
            $connection->selectQuery()
                ->select(['system_address'])
                ->from('systems')
                ->where(['system_address' => 123456])
                ->execute()
                ->fetch('assoc') === false
        ) {
            $connection->insert('systems', [
                'system_address' => 123456,
                'name' => 'Browser System',
            ]);
        }
        $systemAddress = (int)$connection->selectQuery()
            ->select(['system_address'])
            ->from('systems')
            ->where(['system_address' => 123456])
            ->execute()
            ->fetch('assoc')['system_address'];
        $connection->insert('bodies', [
            'identity_key' => 'browser-body',
            'body_id' => 7,
            'body' => 'Browser Body 3',
            'radius' => 500000.0,
            'system_address' => $systemAddress,
        ]);

        $row = $connection->selectQuery()
            ->select(['id'])
            ->from('bodies')
            ->where(['identity_key' => 'browser-body'])
            ->execute()
            ->fetch('assoc');

        return (int)$row['id'];
    }

    /**
     * @param string $identityKey Body identity key.
     * @param int $systemAddress System address.
     * @param string $systemName System name.
     * @param int $bodyId RhinoSpotter body ID.
     * @param string $bodyName Body name.
     * @return int
     */
    private function createHierarchyBody(
        string $identityKey,
        int $systemAddress,
        string $systemName,
        int $bodyId,
        string $bodyName,
    ): int {
        $connection = ConnectionManager::get('test');
        $system = $connection->selectQuery()
            ->select(['system_address'])
            ->from('systems')
            ->where(['system_address' => $systemAddress])
            ->execute()
            ->fetch('assoc');
        if ($system === false) {
            $connection->insert('systems', [
                'system_address' => $systemAddress,
                'name' => $systemName,
            ]);
            $system = $connection->selectQuery()
                ->select(['system_address'])
                ->from('systems')
                ->where(['system_address' => $systemAddress])
                ->execute()
                ->fetch('assoc');
        }
        $connection->insert('bodies', [
            'identity_key' => $identityKey,
            'body_id' => $bodyId,
            'body' => $bodyName,
            'radius' => 500000.0,
            'system_address' => (int)$system['system_address'],
        ]);

        $row = $connection->selectQuery()
            ->select(['id'])
            ->from('bodies')
            ->where(['identity_key' => $identityKey])
            ->execute()
            ->fetch('assoc');

        return (int)$row['id'];
    }

    /**
     * @param int $accountId Account ID.
     * @param int $bodyId Body ID.
     * @param int $pluginDepositId Plugin deposit ID.
     * @param bool $removed Whether the deposit is removed.
     * @return void
     */
    private function createDeposit(
        int $accountId,
        int $bodyId,
        int $pluginDepositId,
        bool $removed = false,
    ): void {
        ConnectionManager::get('test')->insert('deposits', [
            'deposit_type' => 'source',
            'account_id' => $accountId,
            'plugin_deposit_id' => $pluginDepositId,
            'body_record_id' => $bodyId,
            'location' => $pluginDepositId,
            'commander' => 'Browser Commander',
            'received_at' => '2026-12-21 10:00:00',
            'created_at' => '2026-12-21 10:00:00',
        ]);
        if ($removed) {
            ConnectionManager::get('test')->delete('deposits', [
                'account_id' => $accountId,
                'plugin_deposit_id' => $pluginDepositId,
            ]);
        }
    }

    /**
     * @param string $subject Frontier subject.
     * @return int
     */
    private function accountId(string $subject): int
    {
        $row = ConnectionManager::get('test')->selectQuery()
            ->select(['id'])
            ->from('accounts')
            ->where(['frontier_subject' => $subject])
            ->execute()
            ->fetch('assoc');

        return (int)$row['id'];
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
     * @param string $field Invalid field.
     * @return void
     */
    private function assertValidationProblem(
        string $field,
        string $path = '/bookmarks',
        string $method = 'get',
    ): void {
        $this->assertResponseCode(422);
        $this->assertContentType('application/problem+json');
        $body = $this->responseBody();
        $this->assertSame(422, $body['status']);
        $this->assertSame($field, $body['errors'][0]['field']);
        $this->assertArrayHasKey('code', $body['errors'][0]);
        $this->assertArrayHasKey('message', $body['errors'][0]);
        $this->assertContractResponse($path, $method, 422);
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
}
