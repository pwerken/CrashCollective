<?php
declare(strict_types=1);

namespace App\Model\Service;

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
