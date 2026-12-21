<?php
declare(strict_types=1);

namespace App\Model\Service;

use App\Model\Entity\Account;
use App\Model\Entity\Deposit;
use App\Model\Table\DepositsTable;
use App\Model\Table\PluginFeedEventsTable;
use Cake\Chronos\Chronos;
use Cake\ORM\TableRegistry;
use LogicException;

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
                if (!$deposit instanceof Deposit) {
                    throw new LogicException('DepositsTable returned an unexpected entity.');
                }

                $deposit->removed_at = Chronos::now();
                $saved = $deposits->saveOrFail($deposit);
                if (!$saved instanceof Deposit) {
                    throw new LogicException('DepositsTable saved an unexpected entity.');
                }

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
