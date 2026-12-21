<?php
declare(strict_types=1);

namespace App\Model\Table;

use App\Model\Entity\Deposit;
use App\Model\Entity\PluginFeedEvent;
use Cake\ORM\Table;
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
        $event = $this->find()
            ->select(['revision'])
            ->where(['account_id' => $accountId])
            ->orderBy(['revision' => 'DESC'])
            ->first();

        return $event === null ? 0 : (int)$event->revision;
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
        $payload = $this->downloadPayload($deposit);
        $revision = $this->currentRevision($accountId) + 1;
        $event = $this->newEntity([
            'account_id' => $accountId,
            'revision' => $revision,
            'server_id' => $deposit->id,
            'change_type' => 'upsert',
            'payload_snapshot' => json_encode(
                $payload,
                JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION,
            ),
        ]);

        $this->deleteAll([
            'account_id' => $accountId,
            'server_id' => $deposit->id,
        ]);
        $saved = $this->saveOrFail($event);
        if (!$saved instanceof PluginFeedEvent) {
            throw new LogicException('PluginFeedEventsTable saved an unexpected entity.');
        }

        return $saved;
    }

    /**
     * Publish active source deposits that existed before the feed was introduced.
     *
     * @param int $accountId Account ID.
     * @param list<\App\Model\Entity\Deposit> $deposits Current source deposits.
     * @return void
     */
    public function publishUntrackedSources(int $accountId, array $deposits): void
    {
        $trackedIds = $this->find()
            ->select(['server_id'])
            ->where(['account_id' => $accountId])
            ->all()
            ->map(static fn(PluginFeedEvent $event): int => (int)$event->server_id)
            ->toList();
        $tracked = array_fill_keys($trackedIds, true);

        foreach ($deposits as $deposit) {
            if (!isset($tracked[(int)$deposit->id])) {
                $this->upsert($accountId, $deposit);
            }
        }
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
