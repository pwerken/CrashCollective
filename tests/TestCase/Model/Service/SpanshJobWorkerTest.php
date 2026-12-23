<?php
declare(strict_types=1);

namespace App\Test\TestCase\Model\Service;

use App\Model\Entity\Account;
use App\Model\Entity\Body;
use App\Model\Integration\DisabledSpanshProvider;
use App\Model\Integration\SpanshProvider;
use App\Model\Service\RhinoSpotterUploadService;
use App\Model\Service\SpanshJobQueue;
use App\Model\Service\SpanshJobWorker;
use Cake\Console\ConsoleIo;
use Cake\Core\Container;
use Cake\Datasource\ConnectionManager;
use Cake\TestSuite\TestCase;
use Psr\Log\NullLogger;
use Queue\Console\Io;
use Queue\Model\Table\QueuedJobsTable;
use Queue\Queue\Processor;
use ReflectionMethod;

class SpanshJobWorkerTest extends TestCase
{
    private const ACCOUNT_SUBJECT = 'spansh-job-worker';
    private const SYSTEM_ADDRESS = 734821093;
    private const BODY_ID = 17;

    protected function setUp(): void
    {
        parent::setUp();

        $this->cleanRows();
        ConnectionManager::get('test')->insert('accounts', [
            'frontier_subject' => self::ACCOUNT_SUBJECT,
            'commander_display_name' => 'Spansh Job Commander',
            'plugin_feed_revision' => 0,
            'created_at' => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s'),
        ]);
    }

    protected function tearDown(): void
    {
        $this->cleanRows();

        parent::tearDown();
    }

    public function testSubstituteProviderCompletesExplicitMetadataJob(): void
    {
        $account = $this->account();
        $body = $this->createBody();
        $job = (new SpanshJobQueue())->bodyMetadata($account, $body);

        $this->processOne($this->provider($this->completeDump()));

        $processed = $this->queuedJobs()->get($job->id);
        $this->assertNotNull($processed->completed);
        $this->assertSame(1, $processed->attempts);
        $stored = $this->getTableLocator()->get('Bodies')->get($body->id);
        $this->assertSame('High metal content body', $stored->planet_type);
        $this->assertSame(0, $stored->location_count);
        $this->assertNotNull($stored->spansh_checked_at);
    }

    public function testDisabledIntegrationLeavesJobQueued(): void
    {
        $account = $this->account();
        $body = $this->createBody();
        $job = (new SpanshJobQueue())->bodyMetadata($account, $body);
        $worker = new SpanshJobWorker(new DisabledSpanshProvider());

        $this->assertFalse($worker->isEnabled());
        $stored = $this->queuedJobs()->get($job->id);
        $this->assertNull($stored->completed);
        $this->assertSame(0, $stored->attempts);
    }

    public function testPendingIdentityJobPromotesCompleteUpload(): void
    {
        $account = $this->account();
        $result = (new RhinoSpotterUploadService())->upload(
            $account,
            [$this->incompleteDeposit()],
        );
        $this->assertSame([], $result['deposits']);

        $this->processOne($this->provider($this->completeDump()));

        $accountId = (int)$this->account()->id;
        $this->assertSame(0, $this->accountRowCount(
            'pending_source_deposits',
            $accountId,
        ));
        $this->assertSame(1, $this->accountRowCount('deposits', $accountId));
        $job = $this->queuedJobs()->find()->firstOrFail();
        $this->assertNotNull($job->completed);
    }

    public function testFailedPendingUploadIsNotQueuedAgainAutomatically(): void
    {
        $account = $this->account();
        (new RhinoSpotterUploadService())->upload(
            $account,
            [$this->incompleteDeposit()],
        );

        $this->processOne($this->provider($this->incompleteDump()));

        $pending = $this->getTableLocator()->get('PendingSourceDeposits')
            ->find()->firstOrFail();
        $this->assertSame('failed', $pending->status);
        $this->assertSame(1, $pending->resolution_attempts);
        $this->assertNotEmpty($pending->last_error);
        $job = $this->queuedJobs()->find()->firstOrFail();
        $this->assertSame(QueuedJobsTable::STATUS_ABORTED, $job->status);

        (new SpanshJobQueue())->restorePendingIdentities();
        $this->assertSame(1, $this->rowCount('queued_jobs'));
    }

    private function processOne(SpanshProvider $provider): void
    {
        $worker = new SpanshJobWorker($provider);
        $container = new Container();
        $container->add(
            SpanshJobWorker::class,
            static fn(): SpanshJobWorker => $worker,
        );
        $processor = new Processor(
            new Io(new ConsoleIo()),
            new NullLogger(),
            $container,
            'test',
        );
        $getTaskConfiguration = new ReflectionMethod(
            $processor,
            'getTaskConf',
        );
        $taskConfiguration = $getTaskConfiguration->invoke($processor);
        $this->queuedJobs()->key();
        $job = $this->queuedJobs()->requestJob($taskConfiguration);
        $this->assertNotNull($job);
        $runJob = new ReflectionMethod($processor, 'runJob');
        $runJob->invoke($processor, $job, 'spansh-test-worker');
    }

    /**
     * @return \App\Model\Entity\Account
     */
    private function account(): Account
    {
        /** @var \App\Model\Entity\Account $account */
        $account = $this->getTableLocator()->get('Accounts')
            ->find()
            ->where(['frontier_subject' => self::ACCOUNT_SUBJECT])
            ->firstOrFail();

        return $account;
    }

    /**
     * @return \App\Model\Entity\Body
     */
    private function createBody(): Body
    {
        $connection = ConnectionManager::get('test');
        $connection->insert('systems', [
            'system_address' => self::SYSTEM_ADDRESS,
            'name' => 'Spansh Job System',
        ]);
        $connection->insert('bodies', [
            'identity_key' => hash(
                'sha256',
                json_encode(
                    ['address', self::SYSTEM_ADDRESS, 'body_id', self::BODY_ID],
                    JSON_THROW_ON_ERROR,
                ),
            ),
            'system_address' => self::SYSTEM_ADDRESS,
            'body_id' => self::BODY_ID,
            'body' => 'Spansh Job Body',
            'radius' => 1250000.0,
        ]);

        /** @var \App\Model\Entity\Body $body */
        $body = $this->getTableLocator()->get('Bodies')
            ->find()
            ->where([
                'system_address' => self::SYSTEM_ADDRESS,
                'body_id' => self::BODY_ID,
            ])
            ->firstOrFail();

        return $body;
    }

    /**
     * @return array<string, mixed>
     */
    private function incompleteDeposit(): array
    {
        return [
            'id' => 7717,
            'system_address' => self::SYSTEM_ADDRESS,
            'system' => 'Spansh Job System',
            'body_id' => self::BODY_ID,
            'body' => 'Spansh Job Body',
            'location' => 1,
            'commander' => 'Spansh Job Commander',
            'material' => 'Monazite',
            'updated_at' => '2026-12-23 20:00:00',
        ];
    }

    /**
     * @param array<string, mixed> $dump Spansh dump.
     * @return \App\Model\Integration\SpanshProvider
     */
    private function provider(array $dump): SpanshProvider
    {
        return new class ($dump) implements SpanshProvider {
            /**
             * @param array<string, mixed> $dump Spansh dump.
             */
            public function __construct(private array $dump)
            {
            }

            public function isEnabled(): bool
            {
                return true;
            }

            public function systemByAddress(int $systemAddress): array
            {
                return $this->dump;
            }

            public function systemByName(string $systemName): array
            {
                return $this->dump;
            }
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function completeDump(): array
    {
        return [
            'system' => [
                'id64' => self::SYSTEM_ADDRESS,
                'coords' => ['x' => 12.5, 'y' => -3.5, 'z' => 6.25],
                'bodies' => [[
                    'bodyId' => self::BODY_ID,
                    'name' => 'Spansh Job Body',
                    'isLandable' => true,
                    'subType' => 'High metal content world',
                    'signals' => [
                        'signals' => [
                            '$PlanetaryMiningLocation_Name;' => 0,
                        ],
                    ],
                    'gravity' => 0.6,
                    'surfaceTemperature' => 310.0,
                    'volcanismType' => null,
                    'radius' => 1250.0,
                ]],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function incompleteDump(): array
    {
        $dump = $this->completeDump();
        $dump['system']['bodies'][0]['radius'] = 0;

        return $dump;
    }

    private function rowCount(string $table): int
    {
        return (int)ConnectionManager::get('test')
            ->selectQuery()
            ->select(['count' => 'COUNT(*)'])
            ->from($table)
            ->execute()
            ->fetch('assoc')['count'];
    }

    private function accountRowCount(string $table, int $accountId): int
    {
        return (int)ConnectionManager::get('test')
            ->selectQuery()
            ->select(['count' => 'COUNT(*)'])
            ->from($table)
            ->where(['account_id' => $accountId])
            ->execute()
            ->fetch('assoc')['count'];
    }

    private function queuedJobs(): QueuedJobsTable
    {
        /** @var \Queue\Model\Table\QueuedJobsTable $jobs */
        $jobs = $this->getTableLocator()->get('Queue.QueuedJobs');

        return $jobs;
    }

    private function cleanRows(): void
    {
        $connection = ConnectionManager::get('test');
        $connection->delete('queue_processes');
        $connection->delete('queued_jobs');
        $account = $connection->selectQuery()
            ->select(['id'])
            ->from('accounts')
            ->where(['frontier_subject' => self::ACCOUNT_SUBJECT])
            ->execute()
            ->fetch('assoc');
        if (is_array($account)) {
            $connection->delete('pending_source_deposits', [
                'account_id' => $account['id'],
            ]);
            $connection->delete('deposits', [
                'account_id' => $account['id'],
            ]);
        }
        $body = $connection->selectQuery()
            ->select(['id'])
            ->from('bodies')
            ->where([
                'system_address' => self::SYSTEM_ADDRESS,
                'body_id' => self::BODY_ID,
            ])
            ->execute()
            ->fetch('assoc');
        if (is_array($body)) {
            $connection->delete('bodies', ['id' => $body['id']]);
        }
        $connection->delete('systems', [
            'system_address' => self::SYSTEM_ADDRESS,
        ]);
        $connection->delete('accounts', [
            'frontier_subject' => self::ACCOUNT_SUBJECT,
        ]);
    }
}
