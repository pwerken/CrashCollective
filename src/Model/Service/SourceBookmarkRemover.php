<?php
declare(strict_types=1);

namespace App\Model\Service;

use App\Model\Entity\Account;
use Cake\ORM\TableRegistry;

/**
 * Removes one account-owned source bookmark through the browser workflow.
 *
 * The service owns authorization and feed tombstone publication. Uploaded
 * values are deleted, and crash copies remain available.
 */
final class SourceBookmarkRemover
{
    /**
     * Remove one active source bookmark owned by the authenticated account.
     *
     * @param \App\Model\Entity\Account $account Authenticated account.
     * @param int $depositId Stable source deposit ID.
     * @return bool Whether the source was removed.
     */
    public function remove(Account $account, int $depositId): bool
    {
        /** @var \App\Model\Table\DepositsTable $deposits */
        $deposits = TableRegistry::getTableLocator()->get('Deposits');
        /** @var \App\Model\Table\PluginFeedEventsTable $feedEvents */
        $feedEvents = TableRegistry::getTableLocator()->get('PluginFeedEvents');

        return $deposits->getConnection()->transactional(
            function () use (
                $account,
                $depositId,
                $deposits,
                $feedEvents,
            ): bool {
                $deposit = $deposits->find()
                    ->where([
                        'id' => $depositId,
                        'account_id' => $account->id,
                        'deposit_type' => 'source',
                    ])
                    ->first();
                if ($deposit === null) {
                    return false;
                }
                $feedEvents->deleted((int)$account->id, $depositId);
                $deposits->deleteOrFail($deposit);
                (new CrashBookmarkAccessService())->reconcileAccount(
                    (int)$account->id,
                );

                return true;
            },
        );
    }
}
