<?php
declare(strict_types=1);

namespace App\Model\Service;

use App\Model\Entity\Account;
use App\Model\Entity\PendingSourceDeposit;
use App\Model\Exception\InvalidPendingUploadCursorException;
use App\Model\Exception\PendingUploadConflictException;
use App\Model\Table\PendingSourceDepositsTable;
use Cake\ORM\Query\SelectQuery;
use Cake\ORM\TableRegistry;
use DateTimeInterface;
use Queue\Model\Entity\QueuedJob;

final class PendingUploadManager
{
    private PendingSourceDepositsTable $pending;

    /**
     * @param \App\Model\Service\SpanshJobQueue $jobs Spansh queue service.
     */
    public function __construct(private SpanshJobQueue $jobs)
    {
        /** @var \App\Model\Table\PendingSourceDepositsTable $pending */
        $pending = TableRegistry::getTableLocator()
            ->get('PendingSourceDeposits');
        $this->pending = $pending;
    }

    /**
     * Read an account's pending and failed uploads.
     *
     * @return array{
     *     data: list<array<string, bool|int|string|null>>,
     *     next_cursor: string|null,
     *     total_count: int
     * }
     */
    public function accountPage(
        Account $account,
        ?string $cursor,
        int $limit,
    ): array {
        $query = $this->pending->find()
            ->where(['account_id' => $account->id]);

        return $this->page($query, $cursor, $limit, false);
    }

    /**
     * Read all pending and failed uploads for administrators.
     *
     * @return array{
     *     data: list<array<string, bool|int|string|null>>,
     *     next_cursor: string|null,
     *     total_count: int
     * }
     */
    public function adminPage(?string $cursor, int $limit): array
    {
        return $this->page(
            $this->pending->find()->contain(['Accounts']),
            $cursor,
            $limit,
            true,
        );
    }

    /**
     * Remove one account-owned failed upload.
     *
     * @param \App\Model\Entity\Account $account Current account.
     * @param int $pendingId Pending upload ID.
     * @return void
     */
    public function removeFailed(Account $account, int $pendingId): void
    {
        $pending = $this->pending->find()
            ->where([
                'id' => $pendingId,
                'account_id' => $account->id,
            ])
            ->firstOrFail();
        $this->deleteFailed($pending);
    }

    /**
     * Remove one failed upload as an administrator.
     *
     * @param int $pendingId Pending upload ID.
     * @return void
     */
    public function removeFailedAsAdmin(int $pendingId): void
    {
        $this->deleteFailed($this->pending->get($pendingId));
    }

    /**
     * Retry one failed upload and create or reuse its system job.
     *
     * @param int $pendingId Pending upload ID.
     * @return \Queue\Model\Entity\QueuedJob
     */
    public function retryFailedAsAdmin(int $pendingId): QueuedJob
    {
        return $this->pending->getConnection()->transactional(
            function () use ($pendingId): QueuedJob {
                $pending = $this->pending->get($pendingId);
                $this->requireFailed($pending);
                $changed = $this->pending->updateAll([
                    'status' => 'pending',
                    'last_error' => null,
                    'processing_job_id' => null,
                    'claimed_at' => null,
                    'version' => (int)$pending->version + 1,
                ], [
                    'id' => $pendingId,
                    'status' => 'failed',
                ]);
                if ($changed !== 1) {
                    throw new PendingUploadConflictException(
                        'The pending upload is no longer failed.',
                    );
                }
                $saved = $this->pending->get($pendingId);

                return $this->jobs->pendingSystem($saved);
            },
        );
    }

    /**
     * @param \Cake\ORM\Query\SelectQuery $query Pending upload query.
     * @return array{
     *     data: list<array<string, bool|int|string|null>>,
     *     next_cursor: string|null,
     *     total_count: int
     * }
     */
    private function page(
        SelectQuery $query,
        ?string $cursor,
        int $limit,
        bool $admin,
    ): array {
        $afterId = $cursor === null ? 0 : $this->decodeCursor($cursor);
        $total = (clone $query)->count();
        $rows = $query
            ->where(['PendingSourceDeposits.id >' => $afterId])
            ->orderByAsc('PendingSourceDeposits.id')
            ->limit($limit + 1)
            ->all()
            ->toList();
        $hasMore = count($rows) > $limit;
        if ($hasMore) {
            array_pop($rows);
        }
        $last = end($rows);

        return [
            'data' => array_values(array_map(
                fn(PendingSourceDeposit $pending): array => $this->pendingData(
                    $pending,
                    $admin,
                ),
                $rows,
            )),
            'next_cursor' => $hasMore && $last instanceof PendingSourceDeposit
                ? $this->encodeCursor((int)$last->id)
                : null,
            'total_count' => $total,
        ];
    }

    /**
     * @return array<string, bool|int|string|null>
     */
    private function pendingData(
        PendingSourceDeposit $pending,
        bool $admin,
    ): array {
        $data = [
            'id' => (int)$pending->id,
            'plugin_deposit_id' => (int)$pending->plugin_deposit_id,
            'system_address' => $pending->system_address === null
                ? null
                : (int)$pending->system_address,
            'system_name' => (string)$pending->system_name,
            'body_id' => $pending->body_id === null
                ? null
                : (int)$pending->body_id,
            'body_name' => (string)$pending->body_name,
            'status' => (string)$pending->status,
            'last_error' => $pending->last_error,
            'resolution_attempts' => (int)$pending->resolution_attempts,
            'updated_at' => $this->date($pending->updated_at),
            'received_at' => $this->date($pending->received_at),
        ];
        if ($admin) {
            /** @var \App\Model\Entity\Account $account */
            $account = $pending->account;
            $data['account_id'] = (int)$account->id;
            $data['commander_display_name'] =
                $account->commander_display_name;
        }

        return $data;
    }

    /**
     * @param \App\Model\Entity\PendingSourceDeposit $pending Pending upload.
     * @return void
     */
    private function deleteFailed(PendingSourceDeposit $pending): void
    {
        $deleted = $this->pending->deleteAll([
            'id' => $pending->id,
            'account_id' => $pending->account_id,
            'status' => 'failed',
        ]);
        if ($deleted !== 1) {
            throw new PendingUploadConflictException(
                'The pending upload is no longer failed.',
            );
        }
    }

    /**
     * @param \App\Model\Entity\PendingSourceDeposit $pending Pending upload.
     * @return void
     */
    private function requireFailed(PendingSourceDeposit $pending): void
    {
        if ($pending->status !== 'failed') {
            throw new PendingUploadConflictException(
                'Only a failed pending upload can be changed.',
            );
        }
    }

    /**
     * @param string $cursor Encoded cursor.
     * @return int
     */
    private function decodeCursor(string $cursor): int
    {
        if ($cursor === '' || preg_match('/\A[A-Za-z0-9_-]+\z/', $cursor) !== 1) {
            throw new InvalidPendingUploadCursorException(
                'The cursor is malformed.',
            );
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
            || $data['id'] < 0
        ) {
            throw new InvalidPendingUploadCursorException(
                'The cursor is malformed.',
            );
        }

        return $data['id'];
    }

    /**
     * @param int $id Pending upload ID.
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
