<?php
declare(strict_types=1);

namespace App\Model\Table;

use App\Model\Entity\PluginFeedEvent;
use App\Model\Exception\InvalidFeedCursorException;
use Cake\ORM\Table;
use Cake\ORM\TableRegistry;
use LogicException;

class PluginFeedEventsTable extends Table
{
    /**
     * @param array<string, mixed> $config Table configuration.
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('plugin_feed_events');
        $this->setPrimaryKey('id');
        $this->addBehavior('Timestamp', [
            'events' => [
                'Model.beforeSave' => [
                    'created_at' => 'new',
                ],
            ],
        ]);
    }

    /**
     * Return the latest revision for one account.
     *
     * @param int $accountId Account ID.
     * @return int
     */
    public function currentRevision(int $accountId): int
    {
        $account = $this->accounts()->find()
            ->select(['plugin_feed_revision'])
            ->where(['id' => $accountId])
            ->first();

        return $account === null ? 0 : (int)$account->plugin_feed_revision;
    }

    /**
     * Store the latest payload for one server deposit in its account feed.
     *
     * @param int $accountId Account ID.
     * @param int $serverId Stable server deposit ID.
     * @param array<string, mixed> $payload Persisted event payload.
     * @return \App\Model\Entity\PluginFeedEvent
     */
    public function upsert(
        int $accountId,
        int $serverId,
        array $payload,
    ): PluginFeedEvent {
        return $this->publish($accountId, $serverId, 'upsert', $payload);
    }

    /**
     * Store the compact tombstone for one unavailable server deposit.
     *
     * @param int $accountId Account ID.
     * @param int $serverId Stable server deposit ID.
     * @return \App\Model\Entity\PluginFeedEvent
     */
    public function deleted(int $accountId, int $serverId): PluginFeedEvent
    {
        return $this->publish(
            $accountId,
            $serverId,
            'deleted',
            ['id' => $serverId, 'deleted' => true],
        );
    }

    /**
     * Store the latest event for one server deposit.
     *
     * @param int $accountId Account ID.
     * @param int $serverId Stable server deposit ID.
     * @param string $changeType Event change type.
     * @param array<string, mixed> $payload Persisted event payload.
     * @return \App\Model\Entity\PluginFeedEvent
     */
    private function publish(
        int $accountId,
        int $serverId,
        string $changeType,
        array $payload,
    ): PluginFeedEvent {
        $saved = $this->getConnection()->transactional(
            function () use (
                $accountId,
                $serverId,
                $changeType,
                $payload,
            ): PluginFeedEvent {
                $values = [
                    'revision' => $this->nextRevision($accountId),
                    'change_type' => $changeType,
                    'payload_snapshot' => json_encode(
                        $payload,
                        JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION,
                    ),
                ];
                $event = $this->findOrCreate([
                    'account_id' => $accountId,
                    'server_id' => $serverId,
                ], $values);
                $this->patchEntity($event, $values);

                $savedEvent = $this->saveOrFail($event);
                if (!$savedEvent instanceof PluginFeedEvent) {
                    throw new LogicException(
                        'PluginFeedEventsTable saved an unexpected entity.',
                    );
                }

                return $savedEvent;
            },
        );
        if (!$saved instanceof PluginFeedEvent) {
            throw new LogicException('PluginFeedEventsTable saved an unexpected entity.');
        }

        return $saved;
    }

    /**
     * Atomically allocate the next revision for an account.
     *
     * @param int $accountId Account ID.
     * @return int
     */
    private function nextRevision(int $accountId): int
    {
        $accounts = $this->accounts();
        $expression = $accounts->selectQuery()
            ->expr('plugin_feed_revision + 1');
        $updated = $accounts->updateAll(
            ['plugin_feed_revision' => $expression],
            ['id' => $accountId],
        );
        if ($updated !== 1) {
            throw new LogicException('The plugin feed account does not exist.');
        }

        return $this->currentRevision($accountId);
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
     * Return a page of source change events after the cursor.
     *
     * @param int $accountId Account ID.
     * @param int $after Exclusive revision cursor.
     * @param bool $includeDeleted Whether deletion tombstones are supported.
     * @return array{revision: int, deposits: list<array<string, mixed>>, more: bool}
     */
    public function pageAfter(
        int $accountId,
        int $after,
        bool $includeDeleted = false,
    ): array {
        if ($after > $this->currentRevision($accountId)) {
            throw new InvalidFeedCursorException(
                'The after field shall not exceed the current revision.',
            );
        }

        $events = $this->find()
            ->select(['revision', 'change_type', 'payload_snapshot'])
            ->where([
                'account_id' => $accountId,
                'revision >' => $after,
            ])
            ->orderBy(['revision' => 'ASC'])
            ->limit(51)
            ->all();

        $pageEvents = [];
        foreach ($events as $event) {
            $payload = json_decode(
                $event->payload_snapshot,
                true,
                flags: JSON_THROW_ON_ERROR,
            );
            if (!is_array($payload)) {
                throw new LogicException('A plugin feed event payload is not an object.');
            }

            $pageEvents[] = [
                'revision' => (int)$event->revision,
                'change_type' => (string)$event->change_type,
                'payload' => $payload,
            ];
        }

        $page = [];
        $revision = $after;
        foreach ($pageEvents as $event) {
            if (count($page) === 50) {
                break;
            }
            if ($event['change_type'] === 'upsert' || $includeDeleted) {
                $page[] = $event;
            }
            $revision = $event['revision'];
        }
        $more = $this->find()
            ->where([
                'account_id' => $accountId,
                'revision >' => $revision,
            ])
            ->select(['id'])
            ->limit(1)
            ->all()
            ->count() > 0;

        return [
            'revision' => $revision,
            'deposits' => array_values(array_map(
                static fn(array $event): array => $event['payload'],
                $page,
            )),
            'more' => $more,
        ];
    }
}
