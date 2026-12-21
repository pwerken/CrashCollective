<?php
declare(strict_types=1);

namespace App\Model\Service;

use App\Model\Entity\Account;
use App\Model\Table\DepositsTable;
use App\Model\Table\PluginFeedEventsTable;
use Cake\Chronos\Chronos;
use Cake\ORM\TableRegistry;

/**
 * Removes one account-owned source bookmark through the browser workflow.
 *
 * The service owns authorization and feed tombstone publication. Uploaded
 * values remain immutable, and crash copies remain available.
 */
final class SourceBookmarkRemover
{
    /**
     * Remove one active source bookmark owned by the authenticated account.
     *
     * @param \App\Model\Entity\Account $account Authenticated account.
     * @param int $serverId Stable source deposit ID.
     * @return bool Whether the source was removed.
     */
    public function remove(Account $account, int $serverId): bool
    {
        $deposits = $this->deposits();
        $feedEvents = $this->feedEvents();

        return $deposits->getConnection()->transactional(
            function () use ($account, $serverId, $deposits, $feedEvents): bool {
                $deposit = $deposits->find()
                    ->where([
                        'id' => $serverId,
                        'account_id' => $account->id,
                        'deposit_type' => 'source',
                        'removed_at IS' => null,
                    ])
                    ->first();
                if ($deposit === null) {
                    return false;
                }
                $deposit->removed_at = Chronos::now();
                $deposits->saveOrFail($deposit);

                $feedEvents->deleted((int)$account->id, $serverId);

                return true;
            },
        );
    }

    /**
     * @return \App\Model\Table\DepositsTable
     */
    private function deposits(): DepositsTable
    {
        /** @var \App\Model\Table\DepositsTable $table */
        $table = TableRegistry::getTableLocator()->get('Deposits');

        return $table;
    }

    /**
     * @return \App\Model\Table\PluginFeedEventsTable
     */
    private function feedEvents(): PluginFeedEventsTable
    {
        /** @var \App\Model\Table\PluginFeedEventsTable $table */
        $table = TableRegistry::getTableLocator()->get('PluginFeedEvents');

        return $table;
    }
}
