<?php
declare(strict_types=1);

namespace App\Model\Service;

use App\Model\Entity\Account;
use App\Model\Exception\InvalidFeedCursorException;
use App\Model\Table\PluginFeedEventsTable;
use Cake\ORM\TableRegistry;
use LogicException;

/**
 * Builds one account's paged RhinoSpotter download feed.
 *
 * The feed owns cursor rules, accessible source and crash rows, page limits,
 * and feature-aware tombstone handling. ORM tables persist its events.
 */
final class PluginDownloadFeed
{
    /**
     * Return one page after the account's exclusive cursor.
     *
     * @param \App\Model\Entity\Account $account Authenticated account.
     * @param int $after Exclusive revision cursor.
     * @return array{rev: int, deposits: list<array<string, mixed>>, more: bool}
     */
    public function pageAfter(Account $account, int $after): array
    {
        $feedEvents = $this->feedEvents();
        $accountId = (int)$account->id;
        if ($after > $feedEvents->currentRevision($accountId)) {
            throw new InvalidFeedCursorException(
                'The after field shall not exceed the current revision.',
            );
        }

        $page = $feedEvents->pageAfter($accountId, $after);

        return [
            'rev' => $page['revision'],
            'deposits' => $page['deposits'],
            'more' => $page['more'],
        ];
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
