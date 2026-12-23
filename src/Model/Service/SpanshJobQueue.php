<?php
declare(strict_types=1);

namespace App\Model\Service;

use App\Model\Entity\PendingSourceDeposit;
use App\Queue\Task\SpanshSystemTask;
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
     * Queue one system-resolution job for a pending upload.
     *
     * @param \App\Model\Entity\PendingSourceDeposit $pending Pending upload.
     * @return \Queue\Model\Entity\QueuedJob
     */
    public function pendingSystem(PendingSourceDeposit $pending): QueuedJob
    {
        $systemAddress = $pending->system_address === null
            ? null
            : (int)$pending->system_address;
        $systemName = (string)$pending->system_name;
        $reference = 'spansh-system:name:' .
            hash('sha256', mb_strtolower($systemName));

        return $this->jobs->createJob(
            SpanshSystemTask::class,
            array_filter([
                'system_address' => $systemAddress,
                'system_name' => $systemName,
            ], static fn(mixed $value): bool => $value !== null),
            [
                'reference' => $reference,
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
            $this->pendingSystem($pendingDeposit);
        }
    }
}
