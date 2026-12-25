<?php
declare(strict_types=1);

namespace App\Model\Service;

use App\Model\Entity\PendingLocationMaterial;
use App\Model\Entity\PendingSourceDeposit;
use App\Model\Exception\InvalidQueueCursorException;
use App\Queue\Task\SpanshSystemTask;
use Cake\I18n\DateTime;
use Cake\ORM\TableRegistry;
use DateTimeInterface;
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
     * @param \App\Model\Entity\PendingLocationMaterial|\App\Model\Entity\PendingSourceDeposit $pending Pending upload.
     * @return \Queue\Model\Entity\QueuedJob
     */
    public function pendingSystem(
        PendingLocationMaterial|PendingSourceDeposit $pending,
    ): QueuedJob {
        $systemAddress = $pending instanceof PendingSourceDeposit
            && $pending->system_address !== null
            ? (int)$pending->system_address
            : null;
        $systemName = (string)$pending->system_name;
        $reference = $this->pendingReference($pending);
        $data = array_filter([
            'pending_kind' => $pending instanceof PendingLocationMaterial
                ? 'seen_material'
                : 'deposit',
            'pending_id' => (int)$pending->id,
            'version' => (int)$pending->version,
            'system_address' => $systemAddress,
            'system_name' => $systemName,
        ], static fn(mixed $value): bool => $value !== null);

        return $this->jobs->createJob(
            SpanshSystemTask::class,
            $data,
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
            $this->restorePendingDeposit($pendingDeposit);
        }
        /** @var \App\Model\Table\PendingLocationMaterialsTable $pendingMaterials */
        $pendingMaterials = TableRegistry::getTableLocator()
            ->get('PendingLocationMaterials');
        $pendingSets = $pendingMaterials->find()
            ->where(['status' => 'pending'])
            ->all();
        foreach ($pendingSets as $pendingSet) {
            $this->restorePendingMaterial($pendingSet);
        }
    }

    /**
     * Build the unique queue reference for one pending version.
     *
     * @param \App\Model\Entity\PendingLocationMaterial|\App\Model\Entity\PendingSourceDeposit $pending Pending upload.
     * @return string
     */
    private function pendingReference(
        PendingLocationMaterial|PendingSourceDeposit $pending,
    ): string {
        return sprintf(
            'spansh-%s:%d:%d',
            $pending instanceof PendingLocationMaterial
                ? 'seen-material'
                : 'pending',
            $pending->id,
            $pending->version,
        );
    }

    /**
     * @param \App\Model\Entity\PendingSourceDeposit $pending Pending deposit.
     * @return void
     */
    private function restorePendingDeposit(PendingSourceDeposit $pending): void
    {
        $this->resetFetchedJob($pending);
        TableRegistry::getTableLocator()->get('PendingSourceDeposits')->updateAll([
            'processing_job_id' => null,
            'claimed_at' => null,
        ], [
            'id' => $pending->id,
            'version' => $pending->version,
            'status' => 'pending',
        ]);
        $this->pendingSystem($pending);
    }

    /**
     * @param \App\Model\Entity\PendingLocationMaterial $pending Pending set.
     * @return void
     */
    private function restorePendingMaterial(
        PendingLocationMaterial $pending,
    ): void {
        $this->resetFetchedJob($pending);
        TableRegistry::getTableLocator()
            ->get('PendingLocationMaterials')
            ->updateAll([
                'processing_job_id' => null,
                'claimed_at' => null,
            ], [
                'id' => $pending->id,
                'version' => $pending->version,
                'status' => 'pending',
            ]);
        $this->pendingSystem($pending);
    }

    /**
     * @param \App\Model\Entity\PendingLocationMaterial|\App\Model\Entity\PendingSourceDeposit $pending Pending upload.
     * @return void
     */
    private function resetFetchedJob(
        PendingLocationMaterial|PendingSourceDeposit $pending,
    ): void {
        $job = $this->jobs->find()
            ->where([
                'reference' => $this->pendingReference($pending),
                'completed IS' => null,
            ])
            ->first();
        if ($job instanceof QueuedJob && $job->fetched !== null) {
            $this->jobs->reset((int)$job->id, true);
        }
    }

    /**
     * Read a descending page of Spansh jobs for administrators.
     *
     * @return array{
     *     data: list<array<string, bool|float|int|string|null>>,
     *     next_cursor: string|null,
     *     total_count: int,
     *     worker: array{running: int, last_run: string|null}
     * }
     */
    public function page(?string $cursor, int $limit): array
    {
        $beforeId = $cursor === null ? null : $this->decodeCursor($cursor);
        /** @var \Cake\ORM\Query\SelectQuery $base */
        $base = $this->jobs->find()
            ->where(['job_group' => 'spansh']);
        $total = (clone $base)->count();
        if ($beforeId !== null) {
            $base->where(['id <' => $beforeId]);
        }
        $rows = $base
            ->orderByDesc('id')
            ->limit($limit + 1)
            ->all()
            ->toList();
        $hasMore = count($rows) > $limit;
        if ($hasMore) {
            array_pop($rows);
        }
        $last = end($rows);
        /** @var \Queue\Model\Table\QueueProcessesTable $processes */
        $processes = TableRegistry::getTableLocator()
            ->get('Queue.QueueProcesses');
        $workerStatus = $processes->status();
        $lastRun = $workerStatus['time'] ?? null;

        return [
            'data' => array_values(array_map(
                $this->jobData(...),
                $rows,
            )),
            'next_cursor' => $hasMore && $last instanceof QueuedJob
                ? $this->encodeCursor((int)$last->id)
                : null,
            'total_count' => $total,
            'worker' => [
                'running' => (int)($workerStatus['workers'] ?? 0),
                'last_run' => $lastRun instanceof DateTime
                    ? $lastRun->format(DateTimeInterface::ATOM)
                    : null,
            ],
        ];
    }

    /**
     * @return array<string, bool|float|int|string|null>
     */
    private function jobData(QueuedJob $job): array
    {
        $data = is_array($job->data) ? $job->data : [];

        return [
            'id' => (int)$job->id,
            'system_address' => is_int($data['system_address'] ?? null)
                ? $data['system_address']
                : null,
            'system_name' => is_string($data['system_name'] ?? null)
                ? $data['system_name']
                : null,
            'state' => $this->jobState($job),
            'progress' => $job->progress === null
                ? null
                : (float)$job->progress,
            'attempts' => $job->attempts === null
                ? 0
                : (int)$job->attempts,
            'failure_message' => $job->failure_message,
            'created_at' => $this->date($job->created),
            'fetched_at' => $this->date($job->fetched),
            'completed_at' => $this->date($job->completed),
        ];
    }

    /**
     * @param \Queue\Model\Entity\QueuedJob $job Queue job.
     * @return string
     */
    private function jobState(QueuedJob $job): string
    {
        if ($job->status === QueuedJobsTable::STATUS_ABORTED) {
            return 'failed';
        }
        if ($job->completed !== null) {
            return $job->status === 'incomplete' ? 'incomplete' : 'completed';
        }
        if ($job->fetched !== null) {
            return 'running';
        }
        if ($job->notbefore !== null && $job->notbefore->isFuture()) {
            return 'scheduled';
        }

        return 'pending';
    }

    /**
     * @param string $cursor Encoded cursor.
     * @return int
     */
    private function decodeCursor(string $cursor): int
    {
        if ($cursor === '' || preg_match('/\A[A-Za-z0-9_-]+\z/', $cursor) !== 1) {
            throw new InvalidQueueCursorException('The cursor is malformed.');
        }
        $padding = (4 - strlen($cursor) % 4) % 4;
        $decoded = base64_decode(
            strtr($cursor, '-_', '+/') . str_repeat('=', $padding),
            true,
        );
        $data = $decoded === false
            ? null
            : json_decode($decoded, true);
        if (
            !is_array($data)
            || ($data['version'] ?? null) !== 1
            || !is_int($data['id'] ?? null)
            || $data['id'] < 1
        ) {
            throw new InvalidQueueCursorException('The cursor is malformed.');
        }

        return $data['id'];
    }

    /**
     * @param int $id Queue job ID.
     * @return string
     */
    private function encodeCursor(int $id): string
    {
        $json = (string)json_encode(
            ['version' => 1, 'id' => $id],
            JSON_THROW_ON_ERROR,
        );

        return rtrim(strtr(base64_encode($json), '+/', '-_'), '=');
    }

    /**
     * @param \DateTimeInterface|null $date Date value.
     * @return string|null
     */
    private function date(?DateTimeInterface $date): ?string
    {
        return $date?->format(DateTimeInterface::ATOM);
    }
}
