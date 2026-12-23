<?php
declare(strict_types=1);

namespace App\Model\Service;

use App\Model\Entity\Account;
use App\Model\Entity\Body;
use App\Model\Entity\PendingSourceDeposit;
use App\Queue\Task\SpanshBodyMetadataTask;
use App\Queue\Task\SpanshPendingIdentityTask;
use Cake\ORM\TableRegistry;
use Queue\Model\Entity\QueuedJob;
use Queue\Model\Table\QueuedJobsTable;

final class SpanshJobQueue
{
    private QueuedJobsTable $jobs;

    /**
     * Resolve the plugin queue table.
     */
    public function __construct()
    {
        /** @var \Queue\Model\Table\QueuedJobsTable $jobs */
        $jobs = TableRegistry::getTableLocator()->get('Queue.QueuedJobs');
        $this->jobs = $jobs;
    }

    /**
     * Queue one explicit metadata lookup for a stored body.
     *
     * @param \App\Model\Entity\Account $account Requesting account.
     * @param \App\Model\Entity\Body $body Stored body.
     * @return \Queue\Model\Entity\QueuedJob
     */
    public function bodyMetadata(Account $account, Body $body): QueuedJob
    {
        return $this->jobs->createJob(
            SpanshBodyMetadataTask::class,
            [
                'account_id' => (int)$account->id,
                'system_address' => (int)$body->system_address,
                'body_id' => (int)$body->body_id,
            ],
            [
                'reference' => sprintf(
                    'spansh-body:%d:%d:%d',
                    $account->id,
                    $body->system_address,
                    $body->body_id,
                ),
                'unique' => true,
                'group' => 'spansh',
            ],
        );
    }

    /**
     * Queue one identity-resolution attempt for a pending upload.
     *
     * @param \App\Model\Entity\PendingSourceDeposit $pending Pending upload.
     * @return \Queue\Model\Entity\QueuedJob
     */
    public function pendingIdentity(PendingSourceDeposit $pending): QueuedJob
    {
        return $this->jobs->createJob(
            SpanshPendingIdentityTask::class,
            ['pending_source_deposit_id' => (int)$pending->id],
            [
                'reference' => sprintf(
                    'spansh-pending:%d',
                    $pending->id,
                ),
                'unique' => true,
                'group' => 'spansh',
            ],
        );
    }

    /**
     * Restore missing active jobs after a process restart or new migration.
     *
     * Failed pending uploads remain failed until an explicit retry.
     *
     * @return void
     */
    public function restorePendingIdentities(): void
    {
        /** @var \App\Model\Table\PendingSourceDepositsTable $pending */
        $pending = TableRegistry::getTableLocator()
            ->get('PendingSourceDeposits');
        $pendingDeposits = $pending->find()
            ->where(['status' => 'pending'])
            ->all();
        foreach ($pendingDeposits as $pendingDeposit) {
            $this->pendingIdentity($pendingDeposit);
        }
    }
}
