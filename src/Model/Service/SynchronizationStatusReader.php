<?php
declare(strict_types=1);

namespace App\Model\Service;

use App\Model\Entity\Account;
use App\Model\Entity\Deposit;
use Cake\Core\Configure;
use Cake\ORM\TableRegistry;
use DateTimeInterface;
use LogicException;

/**
 * Reads the development synchronization list and latest transfer status.
 *
 * The reader exposes authorized display data only. Upload and download
 * processing stay in their synchronization workflows.
 */
final class SynchronizationStatusReader
{
    /**
     * @return array{
     *     bookmarks: list<array<string, int|float|string|bool|null>>,
     *     status: array{
     *         bookmark_count: int,
     *         latest_upload_at: string|null,
     *         download_revision: int
     *     }
     * }|null
     */
    public function read(): ?array
    {
        $account = $this->developmentAccount();
        if ($account === null) {
            return null;
        }

        /** @var \App\Model\Table\DepositsTable $depositTable */
        $depositTable = TableRegistry::getTableLocator()->get('Deposits');
        $deposits = $depositTable->findSynchronizationSourcesForAccount(
            (int)$account->id,
        );
        $latestUploadAt = null;
        foreach ($deposits as $deposit) {
            if ($latestUploadAt === null || $deposit->received_at > $latestUploadAt) {
                $latestUploadAt = $deposit->received_at;
            }
        }
        /** @var \App\Model\Table\PluginFeedEventsTable $feedEvents */
        $feedEvents = TableRegistry::getTableLocator()->get('PluginFeedEvents');

        return [
            'bookmarks' => array_values(array_map(
                $this->bookmarkData(...),
                $deposits,
            )),
            'status' => [
                'bookmark_count' => count($deposits),
                'latest_upload_at' => $latestUploadAt?->format(DateTimeInterface::ATOM),
                'download_revision' => $feedEvents->currentRevision(
                    (int)$account->id,
                ),
            ],
        ];
    }

    /**
     * @return \App\Model\Entity\Account|null
     */
    private function developmentAccount(): ?Account
    {
        $email = (string)Configure::read(
            'CrashCollective.developmentAccountEmail',
            '',
        );
        if ($email === '') {
            return null;
        }

        /** @var \App\Model\Table\AccountsTable $accounts */
        $accounts = TableRegistry::getTableLocator()->get('Accounts');
        $account = $accounts->find()
            ->select(['id'])
            ->where(['email' => $email])
            ->first();
        if ($account === null) {
            return null;
        }

        return $account;
    }

    /**
     * @param \App\Model\Entity\Deposit $deposit Source deposit.
     * @return array<string, int|float|string|bool|null>
     */
    private function bookmarkData(Deposit $deposit): array
    {
        $body = $deposit->get('body');
        if ($body === null) {
            throw new LogicException('The synchronization bookmark has no body.');
        }

        return [
            'id' => (int)$deposit->id,
            'system' => $body->system,
            'body' => $body->body,
            'location' => (int)$deposit->location,
            'material' => $deposit->material,
            'commander' => $deposit->commander,
            'received_at' => $deposit->received_at->format(DateTimeInterface::ATOM),
        ];
    }
}
