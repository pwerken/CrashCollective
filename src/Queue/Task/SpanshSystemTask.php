<?php
declare(strict_types=1);

namespace App\Queue\Task;

use App\Model\Service\SpanshJobWorker;
use Queue\Queue\ServicesTrait;
use Queue\Queue\Task;

final class SpanshSystemTask extends Task
{
    use ServicesTrait;

    public ?int $retries = 0;

    /**
     * @param array<string, mixed> $data Job payload.
     * @param int $jobId Queue job ID.
     * @return void
     */
    public function run(array $data, int $jobId): void
    {
        $complete = $this->getService(SpanshJobWorker::class)
            ->resolveSystem($data, $jobId);
        if (!$complete) {
            $this->QueuedJobs->updateProgress(
                $jobId,
                1,
                'incomplete',
            );
        }
    }
}
