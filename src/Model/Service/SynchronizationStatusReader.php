<?php
declare(strict_types=1);

namespace App\Model\Service;

use App\Model\Entity\Account;
use App\Model\Entity\Body;
use App\Model\Entity\Deposit;
use App\Model\Table\AccountsTable;
use App\Model\Table\DepositsTable;
use App\Model\Table\PluginFeedEventsTable;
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

        $deposits = $this->deposits()->findSynchronizationSourcesForAccount(
            (int)$account->id,
        );
        $latestUploadAt = null;
        foreach ($deposits as $deposit) {
            if ($latestUploadAt === null || $deposit->received_at > $latestUploadAt) {
                $latestUploadAt = $deposit->received_at;
            }
        }

        return [
            'bookmarks' => array_values(array_map(
                $this->bookmarkData(...),
                $deposits,
            )),
            'status' => [
                'bookmark_count' => count($deposits),
                'latest_upload_at' => $latestUploadAt?->format(DateTimeInterface::ATOM),
                'download_revision' => $this->feedEvents()->currentRevision(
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

        $account = $this->accounts()->find()
            ->select(['id'])
            ->where(['email' => $email])
            ->first();
        if ($account === null) {
            return null;
        }
        if (!$account instanceof Account) {
            throw new LogicException('AccountsTable returned an unexpected entity.');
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
        if (!$body instanceof Body) {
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

    /**
     * @return \App\Model\Table\AccountsTable
     */
    private function accounts(): AccountsTable
    {
        $table = TableRegistry::getTableLocator()->get('Accounts');
        if (!$table instanceof AccountsTable) {
            throw new LogicException('The Accounts model table is not configured.');
        }

        return $table;
    }

    /**
     * @return \App\Model\Table\DepositsTable
     */
    private function deposits(): DepositsTable
    {
        $table = TableRegistry::getTableLocator()->get('Deposits');
        if (!$table instanceof DepositsTable) {
            throw new LogicException('The Deposits model table is not configured.');
        }

        return $table;
    }

    /**
     * @return \App\Model\Table\PluginFeedEventsTable
     */
    private function feedEvents(): PluginFeedEventsTable
    {
        $table = TableRegistry::getTableLocator()->get('PluginFeedEvents');
        if (!$table instanceof PluginFeedEventsTable) {
            throw new LogicException('The PluginFeedEvents model table is not configured.');
        }

        return $table;
    }
}
