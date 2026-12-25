<?php
declare(strict_types=1);

namespace App\Test\TestCase\Model\Service;

use App\Model\Entity\Account;
use App\Model\Entity\System;
use App\Model\Integration\DisabledSpanshProvider;
use App\Model\Integration\SpanshProvider;
use App\Model\Integration\SpanshSystemExtractor;
use App\Model\Service\RhinoSpotterSeenMaterialService;
use App\Model\Service\RhinoSpotterUploadService;
use App\Model\Service\SpanshJobQueue;
use App\Model\Service\SpanshJobWorker;
use Cake\Chronos\Chronos;
use Cake\Console\ConsoleIo;
use Cake\Core\Container;
use Cake\Datasource\ConnectionManager;
use Cake\TestSuite\TestCase;
use Psr\Log\NullLogger;
use Queue\Console\Io;
use Queue\Model\Table\QueuedJobsTable;
use Queue\Queue\Processor;
use ReflectionMethod;
use RuntimeException;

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

    public function testSystemTaskStoresLandableBodiesAndPromotesAllPendingUploads(): void
    {
        $account = $this->account();
        $addressless = $this->incompleteDeposit(
            7718,
            18,
            'Spansh Job Body 2',
        );
        unset($addressless['system_address']);
        (new RhinoSpotterUploadService())->upload($account, [
            $this->incompleteDeposit(),
            $addressless,
        ]);
        $job = $this->queuedJobs()->find()->firstOrFail();

        $this->processAll($this->provider($this->completeDump()));

        $processed = $this->queuedJobs()->get($job->id);
        $this->assertNotNull($processed->completed);
        $this->assertSame(1, $processed->attempts);
        $system = $this->getTableLocator()->get('Systems')
            ->get(self::SYSTEM_ADDRESS);
        $this->assertSame(12.5, $system->coordinate_x);
        $this->assertNotNull($system->spansh_checked_at);
        $bodies = $this->getTableLocator()->get('Bodies')->find()
            ->where(['system_address' => self::SYSTEM_ADDRESS])
            ->orderByAsc('body_id')
            ->all()
            ->toArray();
        $this->assertCount(2, $bodies);
        $this->assertSame([17, 18], array_map(
            static fn(object $body): int => (int)$body->body_id,
            $bodies,
        ));
        $this->assertSame(
            'High metal content body',
            $bodies[0]->planet_type,
        );
        $this->assertSame(0, $bodies[0]->location_count);
        $this->assertSame(2, $this->accountRowCount(
            'deposits',
            (int)$account->id,
        ));
        $this->assertSame(0, $this->accountRowCount(
            'pending_source_deposits',
            (int)$account->id,
        ));
    }

    public function testDisabledIntegrationLeavesSystemJobQueued(): void
    {
        $account = $this->account();
        (new RhinoSpotterUploadService())->upload(
            $account,
            [$this->incompleteDeposit()],
        );
        $job = $this->queuedJobs()->find()->firstOrFail();
        $worker = new SpanshJobWorker(new DisabledSpanshProvider());

        $this->assertFalse($worker->isEnabled());
        $stored = $this->queuedJobs()->get($job->id);
        $this->assertNull($stored->completed);
        $this->assertSame(0, $stored->attempts);
    }

    public function testWorkerAppliesLatestPendingSeenMaterialSet(): void
    {
        $account = $this->account();
        $service = new RhinoSpotterSeenMaterialService();
        $service->upload($account, [
            $this->seenSet(['materials' => ['Gold']]),
        ]);
        $service->upload($account, [
            $this->seenSet([
                'materials' => [],
                'saved_at' => '2026-12-23T20:01:00+00:00',
            ]),
        ]);

        $this->assertSame(2, $this->queuedJobs()->find()->count());
        $this->assertSame(2, $this->getTableLocator()
            ->get('PendingLocationMaterials')
            ->find()
            ->count());

        $this->processAll($this->provider($this->completeDump()));

        $this->assertSame(0, $this->getTableLocator()
            ->get('PendingLocationMaterials')
            ->find()
            ->count());
        $active = $this->getTableLocator()->get('LocationMaterials')->find()
            ->where([
                'account_id' => $account->id,
                'deleted' => false,
            ])
            ->all()
            ->toList();
        $this->assertCount(0, $active);
        $materials = $this->getTableLocator()->get('LocationMaterials')->find()
            ->where(['account_id' => $account->id])
            ->all()
            ->toList();
        $this->assertCount(0, $materials);
        $this->assertSame(0, $this->getTableLocator()
            ->get('Accounts')
            ->get($account->id)
            ->plugin_seen_revision);
    }

    public function testKnownNewerSeenSetRemovesOlderPendingSet(): void
    {
        $account = $this->account();
        $service = new RhinoSpotterSeenMaterialService();
        $service->upload($account, [
            $this->seenSet(['materials' => ['Gold']]),
        ]);
        (new SpanshJobWorker(
            $this->provider($this->completeDump()),
        ))->resolveSystem([
            'system_address' => self::SYSTEM_ADDRESS,
            'system_name' => 'Spansh Job System',
        ]);

        $service->upload($account, [
            $this->seenSet([
                'materials' => ['Platinum'],
                'saved_at' => '2026-12-23T20:01:00+00:00',
            ]),
        ]);

        $this->assertSame(0, $this->getTableLocator()
            ->get('PendingLocationMaterials')
            ->find()
            ->count());
        $this->processAll($this->provider($this->completeDump()));
        $active = $this->getTableLocator()->get('LocationMaterials')->find()
            ->where([
                'account_id' => $account->id,
                'deleted' => false,
            ])
            ->all()
            ->toList();
        $this->assertCount(1, $active);
        $this->assertSame('Platinum', $active[0]->material_key);
    }

    public function testNewJobResolvesFailedSeenIdentityAndClearsOldState(): void
    {
        $account = $this->account();
        $service = new RhinoSpotterSeenMaterialService();
        $service->upload($account, [
            $this->seenSet(['materials' => ['Gold']]),
        ]);

        $this->processAll($this->provider($this->incompleteSystemDump()));

        $pendingTable = $this->getTableLocator()
            ->get('PendingLocationMaterials');
        $failed = $pendingTable->find()->firstOrFail();
        $this->assertSame('failed', $failed->status);
        $this->assertSame(1, $failed->resolution_attempts);
        $service->upload($account, [
            $this->seenSet([
                'materials' => ['Platinum'],
                'saved_at' => '2026-12-23T20:01:00+00:00',
            ]),
        ]);

        $this->processAll($this->provider($this->completeDump()));

        $pending = $pendingTable->find()->orderByAsc('id')->all()->toList();
        $this->assertCount(0, $pending);
        $active = $this->getTableLocator()->get('LocationMaterials')->find()
            ->where([
                'account_id' => $account->id,
                'deleted' => false,
            ])
            ->all()
            ->toList();
        $this->assertCount(1, $active);
        $this->assertSame('Platinum', $active[0]->material_key);
    }

    public function testOneJobHandlesAllPendingUploadsForTheSameSystem(): void
    {
        $account = $this->account();
        (new RhinoSpotterUploadService())->upload(
            $account,
            [$this->incompleteDeposit()],
        );
        (new RhinoSpotterUploadService())->upload(
            $account,
            [$this->incompleteDeposit(7719, 18, 'Spansh Job Body 2')],
        );

        $this->assertSame(2, $this->rowCount('queued_jobs'));
        $job = $this->queuedJobs()->find()->firstOrFail();
        $this->assertSame('SpanshSystem', $job->job_task);
        $this->assertSame(
            self::SYSTEM_ADDRESS,
            $job->data['system_address'],
        );
    }

    public function testNewerUploadReplacesFailedPendingStateAndReusesJob(): void
    {
        $account = $this->account();
        $service = new RhinoSpotterUploadService();
        $service->upload($account, [$this->incompleteDeposit()]);
        $pendingTable = $this->getTableLocator()
            ->get('PendingSourceDeposits');
        /** @var \App\Model\Entity\PendingSourceDeposit $pending */
        $pending = $pendingTable->find()->firstOrFail();
        $pendingTable->patchEntity($pending, [
            'status' => 'failed',
            'last_error' => 'Previous failure.',
            'resolution_attempts' => 3,
        ]);
        $pendingTable->saveOrFail($pending);
        $replacement = $this->incompleteDeposit();
        $replacement['material'] = 'Alexandrite';
        $replacement['updated_at'] = '2026-12-23 20:01:00';

        $service->upload($account, [$replacement]);

        $stored = $pendingTable->find()->firstOrFail();
        $this->assertSame('pending', $stored->status);
        $this->assertNull($stored->last_error);
        $this->assertSame(0, $stored->resolution_attempts);
        $this->assertSame(
            'Alexandrite',
            json_decode(
                (string)$stored->payload_snapshot,
                true,
                512,
                JSON_THROW_ON_ERROR,
            )['material'],
        );
        $this->assertSame(2, $this->rowCount('queued_jobs'));
    }

    public function testNewerUploadQueuesChangedSystemForSamePendingId(): void
    {
        $account = $this->account();
        $service = new RhinoSpotterUploadService();
        $service->upload($account, [$this->incompleteDeposit()]);
        $pendingTable = $this->getTableLocator()
            ->get('PendingSourceDeposits');
        $claimed = $pendingTable->find()->firstOrFail();
        $pendingTable->patchEntity($claimed, [
            'processing_job_id' => 42,
            'claimed_at' => Chronos::now(),
        ]);
        $pendingTable->saveOrFail($claimed);
        $replacement = $this->incompleteDeposit();
        $replacement['system_address'] = 999999;
        $replacement['body_id'] = 99;
        $replacement['updated_at'] = '2026-12-23 20:01:00';

        $service->upload($account, [$replacement]);

        /** @var \App\Model\Entity\PendingSourceDeposit $stored */
        $stored = $this->getTableLocator()
            ->get('PendingSourceDeposits')
            ->find()
            ->firstOrFail();
        $this->assertSame(999999, $stored->system_address);
        $this->assertSame('Spansh Job System', $stored->system_name);
        $this->assertNull($stored->processing_job_id);
        $this->assertNull($stored->claimed_at);
        $this->assertSame(2, $this->rowCount('queued_jobs'));
    }

    public function testOlderPendingUploadDoesNotReplaceNewerState(): void
    {
        $account = $this->account();
        $service = new RhinoSpotterUploadService();
        $deposit = $this->incompleteDeposit();
        $deposit['updated_at'] = '2026-12-23 20:02:00';
        $deposit['material'] = 'Bromellite';
        $service->upload($account, [$deposit]);
        $older = $this->incompleteDeposit();
        $older['material'] = 'Monazite';
        $older['updated_at'] = '2026-12-23 20:01:00';

        $service->upload($account, [$older]);

        /** @var \App\Model\Entity\PendingSourceDeposit $stored */
        $stored = $this->getTableLocator()
            ->get('PendingSourceDeposits')
            ->find()
            ->firstOrFail();
        $payload = json_decode(
            (string)$stored->payload_snapshot,
            true,
            512,
            JSON_THROW_ON_ERROR,
        );
        $this->assertSame('Bromellite', $payload['material']);
        $this->assertSame(1, $this->rowCount('queued_jobs'));
    }

    public function testOlderCompleteUploadDoesNotRemoveNewerPendingState(): void
    {
        $account = $this->account();
        $service = new RhinoSpotterUploadService();
        $pending = $this->incompleteDeposit();
        $pending['updated_at'] = '2026-12-23 20:02:00';
        $service->upload($account, [$pending]);
        $complete = $this->incompleteDeposit();
        $complete['planet_radius'] = 1250000.0;
        $complete['updated_at'] = '2026-12-23 20:01:00';

        $service->upload($account, [$complete]);

        $this->assertSame(1, $this->accountRowCount(
            'pending_source_deposits',
            (int)$account->id,
        ));
        $this->assertSame(0, $this->accountRowCount(
            'deposits',
            (int)$account->id,
        ));
        $this->assertSame(1, $this->rowCount('queued_jobs'));
    }

    public function testNewerUploadUsesExistingIdentity(): void
    {
        $account = $this->account();
        $service = new RhinoSpotterUploadService();
        $complete = $this->incompleteDeposit();
        $complete['planet_radius'] = 1250000.0;
        $service->upload($account, [$complete]);
        $pending = $this->incompleteDeposit();
        unset($pending['system_address']);
        unset($pending['body_id']);
        unset($pending['planet_radius']);
        $pending['updated_at'] = '2026-12-23 20:01:00';

        $service->upload($account, [$pending]);

        $this->assertSame(1, $this->accountRowCount(
            'deposits',
            (int)$account->id,
        ));
        $this->assertSame(0, $this->accountRowCount(
            'pending_source_deposits',
            (int)$account->id,
        ));
        $event = $this->getTableLocator()
            ->get('PluginFeedEvents')
            ->find()
            ->where(['account_id' => $account->id])
            ->orderByDesc('revision')
            ->firstOrFail();
        $this->assertSame('upsert', $event->change_type);
        $this->assertSame(0, $this->rowCount('queued_jobs'));
    }

    public function testConflictingIdentityKeepsActiveSourceAndFailsPending(): void
    {
        $account = $this->account();
        $service = new RhinoSpotterUploadService();
        $complete = $this->incompleteDeposit();
        $complete['planet_radius'] = 1250000.0;
        $service->upload($account, [$complete]);
        $conflict = $complete;
        $conflict['system_address'] = 999999;
        $conflict['updated_at'] = '2026-12-23 20:01:00';

        $service->upload($account, [$conflict]);

        $this->assertSame(1, $this->accountRowCount(
            'deposits',
            (int)$account->id,
        ));
        $pending = $this->getTableLocator()
            ->get('PendingSourceDeposits')
            ->find()
            ->firstOrFail();
        $this->assertSame('failed', $pending->status);
        $this->assertStringContainsString(
            'system address conflicts',
            (string)$pending->last_error,
        );
        $this->assertSame(0, $this->rowCount('queued_jobs'));
        $latestEvent = $this->getTableLocator()
            ->get('PluginFeedEvents')
            ->find()
            ->where(['account_id' => $account->id])
            ->orderByDesc('revision')
            ->firstOrFail();
        $this->assertSame('upsert', $latestEvent->change_type);
    }

    public function testOldWorkerLeavesLatestReplacementForNewJob(): void
    {
        $account = $this->account();
        $service = new RhinoSpotterUploadService();
        $service->upload($account, [$this->incompleteDeposit()]);
        $pendingTable = $this->getTableLocator()
            ->get('PendingSourceDeposits');
        /** @var \App\Model\Entity\PendingSourceDeposit $old */
        $old = $pendingTable->find()->firstOrFail();
        $pendingTable->patchEntity($old, [
            'processing_job_id' => 1,
            'claimed_at' => Chronos::now(),
        ]);
        $pendingTable->saveOrFail($old);
        $replacement = $this->incompleteDeposit();
        $replacement['material'] = 'Alexandrite';
        $replacement['updated_at'] = '2026-12-23 20:01:00';
        $service->upload($account, [$replacement]);
        $worker = new SpanshJobWorker(
            $this->provider($this->completeDump()),
        );
        $system = (new SpanshSystemExtractor())->extractSystem(
            $this->completeDump(),
            self::SYSTEM_ADDRESS,
            'Spansh Job System',
        );
        $method = new ReflectionMethod(
            $worker,
            'processPendingUpload',
        );

        $complete = $method->invoke($worker, $old, $system, 1);

        $this->assertFalse($complete);
        $current = $pendingTable->find()->firstOrFail();
        $this->assertSame(2, $current->version);
        $this->assertSame('pending', $current->status);
        $this->assertSame(0, $this->accountRowCount(
            'deposits',
            (int)$account->id,
        ));
    }

    public function testStaleWorkerFailureDoesNotOverwriteReplacement(): void
    {
        $account = $this->account();
        $service = new RhinoSpotterUploadService();
        $oldDeposit = $this->incompleteDeposit();
        $oldDeposit['body'] = 'Missing Old Body';
        $service->upload($account, [$oldDeposit]);
        $pendingTable = $this->getTableLocator()
            ->get('PendingSourceDeposits');
        /** @var \App\Model\Entity\PendingSourceDeposit $old */
        $old = $pendingTable->find()->firstOrFail();
        $pendingTable->patchEntity($old, [
            'processing_job_id' => 1,
            'claimed_at' => Chronos::now(),
        ]);
        $pendingTable->saveOrFail($old);
        $replacement = $this->incompleteDeposit();
        $replacement['updated_at'] = '2026-12-23 20:01:00';
        $service->upload($account, [$replacement]);
        $worker = new SpanshJobWorker(
            $this->provider($this->completeDump()),
        );
        $system = (new SpanshSystemExtractor())->extractSystem(
            $this->completeDump(),
            self::SYSTEM_ADDRESS,
            'Spansh Job System',
        );
        $method = new ReflectionMethod(
            $worker,
            'processPendingUpload',
        );

        $complete = $method->invoke($worker, $old, $system, 1);

        $this->assertFalse($complete);
        $current = $pendingTable->find()->firstOrFail();
        $this->assertSame(2, $current->version);
        $this->assertSame('pending', $current->status);
    }

    public function testWorkerRecognizesSamePayloadWithNewerReceipt(): void
    {
        $account = $this->account();
        $service = new RhinoSpotterUploadService();
        $service->upload($account, [$this->incompleteDeposit()]);
        $pendingTable = $this->getTableLocator()
            ->get('PendingSourceDeposits');
        /** @var \App\Model\Entity\PendingSourceDeposit $old */
        $old = $pendingTable->find()->firstOrFail();
        $pendingTable->patchEntity($old, [
            'processing_job_id' => 1,
            'claimed_at' => Chronos::now(),
        ]);
        $pendingTable->saveOrFail($old);
        $originalNow = Chronos::getTestNow();
        $replacementTime = Chronos::instance($old->received_at)
            ->addSeconds(1);
        $pendingTable->updateAll([
            'received_at' => $replacementTime,
        ], [
            'id' => $old->id,
        ]);
        Chronos::setTestNow($replacementTime);
        $worker = new SpanshJobWorker(
            $this->provider($this->completeDump()),
        );
        $system = (new SpanshSystemExtractor())->extractSystem(
            $this->completeDump(),
            self::SYSTEM_ADDRESS,
            'Spansh Job System',
        );
        $method = new ReflectionMethod(
            $worker,
            'processPendingUpload',
        );

        try {
            $complete = $method->invoke($worker, $old, $system, 1);
        } finally {
            Chronos::setTestNow($originalNow);
        }

        $this->assertTrue($complete);
        $this->assertSame(0, $pendingTable->find()->count());
    }

    public function testNewerPendingUploadCreatesNewVersionAndClaim(): void
    {
        $account = $this->account();
        $service = new RhinoSpotterUploadService();
        $service->upload($account, [$this->incompleteDeposit()]);
        $pendingTable = $this->getTableLocator()
            ->get('PendingSourceDeposits');
        /** @var \App\Model\Entity\PendingSourceDeposit $pending */
        $pending = $pendingTable->find()->firstOrFail();
        $pendingTable->patchEntity($pending, [
            'processing_job_id' => 42,
            'claimed_at' => Chronos::now(),
        ]);
        $pendingTable->saveOrFail($pending);
        $replacement = $this->incompleteDeposit();
        $replacement['material'] = 'Grandidierite';
        $replacement['updated_at'] = '2026-12-23 20:01:00';

        $service->upload($account, [$replacement]);

        $stored = $pendingTable->find()->firstOrFail();
        $this->assertNull($stored->processing_job_id);
        $this->assertNull($stored->claimed_at);
        $this->assertSame(2, $stored->version);
        $this->assertSame(2, $this->rowCount('queued_jobs'));
    }

    public function testOneUnresolvedBodyDoesNotBlockAnotherPendingUpload(): void
    {
        $account = $this->account();
        (new RhinoSpotterUploadService())->upload(
            $account,
            [
                $this->incompleteDeposit(),
                $this->incompleteDeposit(7718, 18, 'Spansh Job Body 2'),
            ],
        );
        $dump = $this->completeDump();
        $dump['system']['bodies'][1]['radius'] = 0;

        $this->processAll($this->provider($dump));

        $pending = $this->getTableLocator()->get('PendingSourceDeposits')->find()
            ->where(['account_id' => $account->id])
            ->firstOrFail();
        $this->assertSame('failed', $pending->status);
        $this->assertSame(18, $pending->body_id);
        $this->assertSame(1, $this->accountRowCount(
            'deposits',
            (int)$account->id,
        ));
        $this->assertSame(
            1,
            $this->queuedJobs()->find()
                ->where(['status' => 'incomplete'])
                ->count(),
        );
    }

    public function testIncompleteScoutingDataStillResolvesBodyIdentity(): void
    {
        $account = $this->account();
        (new RhinoSpotterUploadService())->upload(
            $account,
            [$this->incompleteDeposit()],
        );
        $dump = $this->completeDump();
        unset($dump['system']['bodies'][0]['subType']);
        unset($dump['system']['bodies'][0]['signals']);

        $this->processAll($this->provider($dump));

        $body = $this->getTableLocator()->get('Bodies')->find()
            ->where([
                'system_address' => self::SYSTEM_ADDRESS,
                'body_id' => self::BODY_ID,
            ])
            ->firstOrFail();
        $this->assertNull($body->planet_type);
        $this->assertNull($body->location_count);
        $this->assertNull($body->spansh_checked_at);
        $this->assertSame(1, $this->accountRowCount(
            'deposits',
            (int)$account->id,
        ));
        $this->assertSame(
            'incomplete',
            $this->queuedJobs()->find()->firstOrFail()->status,
        );
    }

    public function testPendingUploadUsesLocalIdentityWithoutSpanshRequest(): void
    {
        $worker = new SpanshJobWorker($this->provider($this->completeDump()));
        $worker->resolveSystem([
            'system_address' => self::SYSTEM_ADDRESS,
            'system_name' => 'Spansh Job System',
        ]);
        (new RhinoSpotterUploadService())->upload(
            $this->account(),
            [$this->incompleteDeposit()],
        );
        $failure = new class implements SpanshProvider {
            public function isEnabled(): bool
            {
                return true;
            }

            public function systemByAddress(int $systemAddress): ?System
            {
                throw new RuntimeException('Spansh should not be called.');
            }

            public function systemByName(string $systemName): ?System
            {
                throw new RuntimeException('Spansh should not be called.');
            }
        };

        $this->processAll($failure);

        $this->assertSame(0, $this->getTableLocator()
            ->get('PendingSourceDeposits')
            ->find()
            ->count());
        $this->assertSame(1, $this->accountRowCount(
            'deposits',
            (int)$this->account()->id,
        ));
    }

    public function testIncompleteResultPreservesCompleteBodyData(): void
    {
        $worker = new SpanshJobWorker($this->provider($this->completeDump()));
        $payload = [
            'system_address' => self::SYSTEM_ADDRESS,
            'system_name' => 'Spansh Job System',
        ];
        $this->assertTrue($worker->resolveSystem($payload));
        $before = $this->getTableLocator()->get('Bodies')->find()
            ->where([
                'system_address' => self::SYSTEM_ADDRESS,
                'body_id' => self::BODY_ID,
            ])
            ->firstOrFail();
        $checkedAt = $before->spansh_checked_at;
        $dump = $this->completeDump();
        unset($dump['system']['bodies'][0]['subType']);
        unset($dump['system']['bodies'][0]['signals']);
        $worker = new SpanshJobWorker($this->provider($dump));
        $this->assertTrue($worker->resolveSystem($payload));
        $after = $this->getTableLocator()->get('Bodies')->get($before->id);

        $this->assertSame('High metal content body', $after->planet_type);
        $this->assertSame(0, $after->location_count);
        $this->assertSame(0.6, $after->gravity);
        $this->assertSame(310.0, $after->surface_temperature);
        $this->assertSame(1250000.0, $after->radius);
        $this->assertEquals($checkedAt, $after->spansh_checked_at);
    }

    public function testFailedRequestPreservesCompleteBodyData(): void
    {
        $worker = new SpanshJobWorker($this->provider($this->completeDump()));
        $payload = [
            'system_address' => self::SYSTEM_ADDRESS,
            'system_name' => 'Spansh Job System',
        ];
        $worker->resolveSystem($payload);
        $before = $this->getTableLocator()->get('Bodies')->find()
            ->where([
                'system_address' => self::SYSTEM_ADDRESS,
                'body_id' => self::BODY_ID,
            ])
            ->firstOrFail();
        $failure = new class implements SpanshProvider {
            public function isEnabled(): bool
            {
                return true;
            }

            public function systemByAddress(int $systemAddress): ?System
            {
                throw new RuntimeException('Spansh unavailable.');
            }

            public function systemByName(string $systemName): ?System
            {
                throw new RuntimeException('Spansh unavailable.');
            }
        };

        $this->expectException(RuntimeException::class);
        try {
            (new SpanshJobWorker($failure))->resolveSystem($payload);
        } finally {
            $after = $this->getTableLocator()->get('Bodies')->get($before->id);
            $this->assertSame('High metal content body', $after->planet_type);
            $this->assertSame(0, $after->location_count);
            $this->assertSame(1250000.0, $after->radius);
            $this->assertEquals(
                $before->spansh_checked_at,
                $after->spansh_checked_at,
            );
        }
    }

    public function testFailedSystemDumpFailsAllMatchingPendingUploadsOnce(): void
    {
        $account = $this->account();
        (new RhinoSpotterUploadService())->upload(
            $account,
            [
                $this->incompleteDeposit(),
                $this->incompleteDeposit(7718, 18, 'Spansh Job Body 2'),
            ],
        );

        $this->processAll($this->provider($this->incompleteSystemDump()));

        $pending = $this->getTableLocator()->get('PendingSourceDeposits')->find()
            ->where(['account_id' => $account->id])
            ->orderByAsc('body_id')
            ->all()
            ->toArray();
        $this->assertCount(2, $pending);
        foreach ($pending as $row) {
            $this->assertSame('failed', $row->status);
            $this->assertSame(1, $row->resolution_attempts);
        }
        $job = $this->queuedJobs()->find()->firstOrFail();
        $this->assertSame(QueuedJobsTable::STATUS_ABORTED, $job->status);
        (new SpanshJobQueue())->restorePendingIdentities();
        $this->assertSame(2, $this->rowCount('queued_jobs'));
    }

    public function testStartupRecoveryResetsFetchedPendingJob(): void
    {
        $account = $this->account();
        (new RhinoSpotterUploadService())->upload(
            $account,
            [$this->incompleteDeposit()],
        );
        $job = $this->queuedJobs()->find()->firstOrFail();
        $this->queuedJobs()->updateAll([
            'fetched' => Chronos::now(),
            'attempts' => 1,
            'workerkey' => 'dead-worker',
        ], [
            'id' => $job->id,
        ]);
        $this->getTableLocator()->get('PendingSourceDeposits')->updateAll([
            'processing_job_id' => $job->id,
            'claimed_at' => Chronos::now(),
        ], []);

        (new SpanshJobQueue())->restorePendingIdentities();

        $recovered = $this->queuedJobs()->get($job->id);
        $this->assertNull($recovered->fetched);
        $this->assertSame(0, $recovered->attempts);
        $this->assertNull($recovered->workerkey);
        $pending = $this->getTableLocator()
            ->get('PendingSourceDeposits')
            ->find()
            ->firstOrFail();
        $this->assertNull($pending->processing_job_id);
        $this->assertNull($pending->claimed_at);
        $this->assertSame(1, $this->rowCount('queued_jobs'));
    }

    private function processAll(SpanshProvider $provider): void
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
        $runJob = new ReflectionMethod($processor, 'runJob');
        while (($job = $this->queuedJobs()->requestJob($taskConfiguration)) !== null) {
            $runJob->invoke($processor, $job, 'spansh-test-worker');
        }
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
     * @return array<string, mixed>
     */
    private function incompleteDeposit(
        int $id = 7717,
        int $bodyId = self::BODY_ID,
        string $bodyName = 'Spansh Job Body',
    ): array {
        return [
            'id' => $id,
            'system_address' => self::SYSTEM_ADDRESS,
            'system' => 'Spansh Job System',
            'body_id' => $bodyId,
            'body' => $bodyName,
            'location' => 1,
            'commander' => 'Spansh Job Commander',
            'material' => 'Monazite',
            'updated_at' => '2026-12-23 20:00:00',
        ];
    }

    /**
     * @param array<string, mixed> $changes Field changes.
     * @return array<string, mixed>
     */
    private function seenSet(array $changes = []): array
    {
        return array_replace([
            'system' => 'Spansh Job System',
            'body' => 'Spansh Job Body 2',
            'location' => 1,
            'materials' => ['Gold'],
            'saved_at' => '2026-12-23T20:00:00+00:00',
        ], $changes);
    }

    private function pendingDeposit(Account $account): void
    {
        $deposit = $this->incompleteDeposit();
        $pending = $this->getTableLocator()->get('PendingSourceDeposits')
            ->newEntity([
                'account_id' => $account->id,
                'plugin_deposit_id' => $deposit['id'],
                'system_address' => $deposit['system_address'],
                'system_name' => $deposit['system'],
                'body_id' => $deposit['body_id'],
                'body_name' => $deposit['body'],
                'radius' => null,
                'payload_snapshot' => json_encode(
                    $deposit,
                    JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION,
                ),
                'status' => 'pending',
                'version' => 1,
                'resolution_attempts' => 0,
                'updated_at' => $deposit['updated_at'],
                'received_at' => date('Y-m-d H:i:s'),
            ]);
        $this->getTableLocator()->get('PendingSourceDeposits')
            ->saveOrFail($pending);
    }

    /**
     * @param array<string, mixed> $dump Spansh dump.
     * @return \App\Model\Integration\SpanshProvider
     */
    private function provider(array $dump): SpanshProvider
    {
        $system = (new SpanshSystemExtractor())->extractSystem(
            $dump,
            self::SYSTEM_ADDRESS,
            'Spansh Job System',
        );

        return new class ($system) implements SpanshProvider {
            /**
             * @param \App\Model\Entity\System|null $system Extracted system.
             */
            public function __construct(private ?System $system)
            {
            }

            public function isEnabled(): bool
            {
                return true;
            }

            public function systemByAddress(int $systemAddress): ?System
            {
                return $this->system;
            }

            public function systemByName(string $systemName): ?System
            {
                return $this->system;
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
                'name' => 'Spansh Job System',
                'coords' => ['x' => 12.5, 'y' => -3.5, 'z' => 6.25],
                'bodies' => [
                    [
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
                    ],
                    [
                        'bodyId' => 18,
                        'name' => 'Spansh Job Body 2',
                        'isLandable' => true,
                        'subType' => 'Rocky ice world',
                        'signals' => [
                            'signals' => [
                                '$PlanetaryMiningLocation_Name;' => 3,
                            ],
                        ],
                        'gravity' => 0.3,
                        'surfaceTemperature' => 190.0,
                        'volcanismType' => 'Minor silicate vapour geysers',
                        'radius' => 900.0,
                    ],
                    [
                        'bodyId' => 19,
                        'name' => 'Spansh Job Gas Giant',
                        'isLandable' => false,
                    ],
                ],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function incompleteSystemDump(): array
    {
        $dump = $this->completeDump();
        unset($dump['system']['coords']);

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
            $connection->delete('pending_location_materials', [
                'account_id' => $account['id'],
            ]);
            $connection->delete('location_materials', [
                'account_id' => $account['id'],
            ]);
            $connection->delete('pending_source_deposits', [
                'account_id' => $account['id'],
            ]);
            $connection->delete('deposits', [
                'account_id' => $account['id'],
            ]);
        }
        $connection->delete('bodies', [
            'system_address' => self::SYSTEM_ADDRESS,
        ]);
        $connection->delete('systems', [
            'system_address' => self::SYSTEM_ADDRESS,
        ]);
        $connection->delete('accounts', [
            'frontier_subject' => self::ACCOUNT_SUBJECT,
        ]);
    }
}
