<?php
declare(strict_types=1);

namespace App\Model\Table;

use App\Model\Entity\Deposit;
use App\Model\Entity\PluginFeedEvent;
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
     * Store the latest state of a source deposit in its account feed.
     *
     * @param int $accountId Account ID.
     * @param \App\Model\Entity\Deposit $deposit Stored source deposit.
     * @return \App\Model\Entity\PluginFeedEvent
     */
    public function upsert(int $accountId, Deposit $deposit): PluginFeedEvent
    {
        $saved = $this->getConnection()->transactional(
            function () use ($accountId, $deposit): PluginFeedEvent {
                $payload = $this->downloadPayload($deposit);
                $values = [
                    'revision' => $this->nextRevision($accountId),
                    'change_type' => 'upsert',
                    'payload_snapshot' => json_encode(
                        $payload,
                        JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION,
                    ),
                ];
                $event = $this->findOrCreate([
                    'account_id' => $accountId,
                    'server_id' => $deposit->id,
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
     * @return array{revision: int, deposits: list<array<string, mixed>>, more: bool}
     */
    public function pageAfter(int $accountId, int $after): array
    {
        $events = $this->find()
            ->select(['revision', 'payload_snapshot'])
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
                'payload' => $payload,
            ];
        }

        $more = count($pageEvents) > 50;
        $page = array_slice($pageEvents, 0, 50);
        $revision = $page === []
            ? $after
            : $page[array_key_last($page)]['revision'];

        return [
            'revision' => $revision,
            'deposits' => array_values(array_map(
                static fn(array $event): array => $event['payload'],
                $page,
            )),
            'more' => $more,
        ];
    }

    /**
     * Build the RhinoSpotter download shape from a stored source row.
     *
     * @param \App\Model\Entity\Deposit $deposit Stored source deposit.
     * @return array<string, mixed>
     */
    public function downloadPayload(Deposit $deposit): array
    {
        $payload = json_decode(
            (string)$deposit->payload_snapshot,
            true,
            flags: JSON_THROW_ON_ERROR,
        );
        if (!is_array($payload)) {
            throw new LogicException('A source deposit payload is not an object.');
        }

        $payload['id'] = (int)$deposit->id;
        $payload['spotted_by'] = $deposit->commander;

        return $payload;
    }
}
