<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller\Api\V1;

use App\Model\Service\SpanshJobQueue;
use App\Queue\Task\SpanshSystemTask;
use App\Test\Support\OpenApiContract;
use Cake\Datasource\ConnectionManager;
use Cake\Http\Middleware\CsrfProtectionMiddleware;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;

class PendingUploadsControllerTest extends TestCase
{
    use IntegrationTestTrait;

    private const ADMIN_SUBJECT = 'pending-upload-admin';
    private const USER_SUBJECT = 'pending-upload-user';
    private const OTHER_SUBJECT = 'pending-upload-other';

    private OpenApiContract $contract;

    private int $adminId;

    private int $userId;

    private int $otherId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->contract = OpenApiContract::load();
        $this->cleanRows();
        $connection = ConnectionManager::get('test');
        $now = '2026-12-23 12:00:00';
        $connection->insert('accounts', [
            'frontier_subject' => self::ADMIN_SUBJECT,
            'commander_display_name' => 'Pending Upload Admin',
            'plugin_feed_revision' => 0,
            'is_admin' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $this->adminId = $this->accountId(self::ADMIN_SUBJECT);
        $connection->insert('accounts', [
            'frontier_subject' => self::USER_SUBJECT,
            'commander_display_name' => 'Pending Upload User',
            'plugin_feed_revision' => 0,
            'is_admin' => false,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $this->userId = $this->accountId(self::USER_SUBJECT);
        $connection->insert('accounts', [
            'frontier_subject' => self::OTHER_SUBJECT,
            'commander_display_name' => 'Pending Upload Other',
            'plugin_feed_revision' => 0,
            'is_admin' => false,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $this->otherId = $this->accountId(self::OTHER_SUBJECT);
    }

    protected function tearDown(): void
    {
        $this->cleanRows();

        parent::tearDown();
    }

    public function testAccountListIsPrivateAndDoesNotExposeQueueState(): void
    {
        $ownPending = $this->pending(
            $this->userId,
            1001,
            'pending',
            'Visible System',
        );
        $this->pending(
            $this->otherId,
            2001,
            'failed',
            'Private System',
        );
        $this->authenticate($this->userId);

        $this->get('/api/v1/account/pending-uploads');

        $this->assertResponseOk();
        $this->assertContractResponse(
            '/account/pending-uploads',
            'get',
            200,
        );
        $body = $this->responseBody();
        $this->assertSame(1, $body['meta']['total_count']);
        $this->assertSame($ownPending, $body['data'][0]['id']);
        $this->assertArrayNotHasKey('job_id', $body['data'][0]);
        $this->assertArrayNotHasKey('queue_state', $body['data'][0]);
        $this->assertArrayNotHasKey('payload_snapshot', $body['data'][0]);
    }

    public function testOverviewShowsPendingCountWithoutJobState(): void
    {
        $this->pending(
            $this->userId,
            1007,
            'failed',
            'Overview System',
        );
        $this->authenticate($this->userId);

        $this->get('/api/v1/overview');

        $this->assertResponseOk();
        $data = $this->responseBody()['data'];
        $this->assertSame(1, $data['pending_deposit_count']);
        $this->assertArrayNotHasKey('pending_jobs', $data);
        $this->assertArrayNotHasKey('queue_state', $data);
        $this->assertContractResponse('/overview', 'get', 200);
    }

    public function testAccountCanRemoveOnlyItsFailedUpload(): void
    {
        $failed = $this->pending(
            $this->userId,
            1002,
            'failed',
            'Failed System',
        );
        $pending = $this->pending(
            $this->userId,
            1003,
            'pending',
            'Pending System',
        );
        $other = $this->pending(
            $this->otherId,
            2002,
            'failed',
            'Other System',
        );
        $this->authenticate($this->userId);

        $this->deleteWithCsrf(
            '/api/v1/account/pending-uploads/' . $failed,
        );
        $this->assertResponseCode(204);

        $this->deleteWithCsrf(
            '/api/v1/account/pending-uploads/' . $pending,
        );
        $this->assertResponseCode(409);

        $this->deleteWithCsrf(
            '/api/v1/account/pending-uploads/' . $other,
        );
        $this->assertResponseCode(404);
    }

    public function testPendingEndpointsRequireAuthentication(): void
    {
        $this->get('/api/v1/account/pending-uploads');

        $this->assertResponseCode(401);
    }

    public function testOnlyAdminCanViewQueueAndAllPendingUploads(): void
    {
        $failed = $this->pending(
            $this->userId,
            1004,
            'failed',
            'Visible To Admin',
        );
        $this->authenticate($this->userId);

        $this->get('/api/v1/admin/queue');
        $this->assertResponseCode(403);
        $this->assertContractResponse('/admin/queue', 'get', 403);
        $this->get('/api/v1/admin/pending-uploads');
        $this->assertResponseCode(403);
        $this->postWithCsrf(
            '/api/v1/admin/pending-uploads/' . $failed . '/retry',
        );
        $this->assertResponseCode(403);
        $this->assertSame(0, $this->queueCount());

        $this->authenticate($this->adminId);
        $this->get('/api/v1/admin/pending-uploads');

        $this->assertResponseOk();
        $this->assertContractResponse(
            '/admin/pending-uploads',
            'get',
            200,
        );
        $this->assertSame(
            1,
            $this->responseBody()['meta']['total_count'],
        );
        $this->assertSame(
            'Pending Upload User',
            $this->responseBody()['data'][0]['commander_display_name'],
        );
    }

    public function testAdminRetryCreatesOneQueueJobAndClearsFailure(): void
    {
        $pending = $this->pending(
            $this->userId,
            1005,
            'failed',
            'Retry System',
        );
        $this->authenticate($this->adminId);

        /** @var \App\Model\Entity\PendingSourceDeposit $stored */
        $stored = $this->getTableLocator()
            ->get('PendingSourceDeposits')
            ->get($pending);
        $existing = (new SpanshJobQueue())
            ->pendingSystem($stored);

        $this->postWithCsrf(
            '/api/v1/admin/pending-uploads/' . $pending . '/retry',
        );

        $this->assertResponseCode(202);
        $this->assertContractResponse(
            '/admin/pending-uploads/{id}/retry',
            'post',
            202,
        );
        $this->assertNotSame(
            (int)$existing->id,
            $this->responseBody()['data']['job_id'],
        );
        $stored = $this->getTableLocator()
            ->get('PendingSourceDeposits')
            ->get($pending);
        $this->assertSame('pending', $stored->status);
        $this->assertNull($stored->last_error);
        $this->assertSame(2, $stored->version);
        $this->assertSame(2, $this->queueCount());

        $this->postWithCsrf(
            '/api/v1/admin/pending-uploads/' . $pending . '/retry',
        );
        $this->assertResponseCode(409);
        $this->assertSame(2, $this->queueCount());
    }

    public function testAdminQueueExposesOnlySanitizedJobFields(): void
    {
        $this->getTableLocator()
            ->get('Queue.QueuedJobs')
            ->createJob(
                SpanshSystemTask::class,
                [
                    'system_address' => 42,
                    'system_name' => 'Queue System',
                    'private_value' => 'Do not expose',
                ],
                [
                    'reference' => 'spansh-system:test',
                    'group' => 'spansh',
                ],
            );
        $this->authenticate($this->adminId);

        $this->get('/api/v1/admin/queue');

        $this->assertResponseOk();
        $this->assertContractResponse('/admin/queue', 'get', 200);
        $job = $this->responseBody()['data'][0];
        $this->assertSame('pending', $job['state']);
        $this->assertSame('Queue System', $job['system_name']);
        $this->assertArrayNotHasKey('data', $job);
        $this->assertArrayNotHasKey('private_value', $job);
        $this->assertSame(0, $this->responseBody()['meta']['worker']['running']);
    }

    public function testRevokedAdminCannotUseAdminRoutes(): void
    {
        $this->authenticate($this->adminId);
        $this->getTableLocator()->get('Accounts')->updateAll(
            ['is_admin' => false],
            ['id' => $this->adminId],
        );

        $this->get('/api/v1/admin/queue');

        $this->assertResponseCode(403);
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
            $this->_response->getHeaderLine('Content-Type'),
            (string)$this->_response->getBody(),
        );
    }

    private function authenticate(int $accountId): void
    {
        $this->session(['CrashCollective.account_id' => $accountId]);
    }

    private function pending(
        int $accountId,
        int $pluginDepositId,
        string $status,
        string $systemName,
    ): int {
        $now = '2026-12-23 12:00:00';
        $connection = ConnectionManager::get('test');
        $connection->insert('pending_source_deposits', [
            'account_id' => $accountId,
            'plugin_deposit_id' => $pluginDepositId,
            'system_address' => null,
            'system_name' => $systemName,
            'body_id' => null,
            'body_name' => $systemName . ' Body',
            'radius' => null,
            'payload_snapshot' => '{"private":"value"}',
            'status' => $status,
            'last_error' => $status === 'failed' ? 'Resolution failed.' : null,
            'resolution_attempts' => $status === 'failed' ? 1 : 0,
            'updated_at' => $now,
            'received_at' => $now,
            'created_at' => $now,
        ]);

        return (int)$connection->selectQuery()
            ->select(['id'])
            ->from('pending_source_deposits')
            ->where([
                'account_id' => $accountId,
                'plugin_deposit_id' => $pluginDepositId,
            ])
            ->execute()
            ->fetch('assoc')['id'];
    }

    private function postWithCsrf(string $path): void
    {
        $token = (new CsrfProtectionMiddleware())->createToken();
        $this->cookie('csrfToken', $token);
        $this->configRequest([
            'headers' => [
                'Accept' => 'application/json',
                'X-CSRF-Token' => $token,
            ],
        ]);
        $this->post($path);
    }

    private function deleteWithCsrf(string $path): void
    {
        $token = (new CsrfProtectionMiddleware())->createToken();
        $this->cookie('csrfToken', $token);
        $this->configRequest([
            'headers' => [
                'Accept' => 'application/json',
                'X-CSRF-Token' => $token,
            ],
        ]);
        $this->delete($path);
    }

    private function accountId(string $subject): int
    {
        return (int)$this->getTableLocator()
            ->get('Accounts')
            ->find()
            ->where(['frontier_subject' => $subject])
            ->firstOrFail()
            ->id;
    }

    private function queueCount(): int
    {
        return (int)ConnectionManager::get('test')
            ->selectQuery()
            ->select(['count' => 'COUNT(*)'])
            ->from('queued_jobs')
            ->execute()
            ->fetch('assoc')['count'];
    }

    private function cleanRows(): void
    {
        $connection = ConnectionManager::get('test');
        $connection->delete('queue_processes');
        $connection->delete('queued_jobs');
        $connection->delete('pending_source_deposits');
        $connection->delete('accounts', [
            'frontier_subject IN' => [
                self::ADMIN_SUBJECT,
                self::USER_SUBJECT,
                self::OTHER_SUBJECT,
            ],
        ]);
    }
}
