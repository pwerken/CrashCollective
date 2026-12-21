<?php
declare(strict_types=1);

namespace App\Model\Service;

use App\Model\Entity\Account;
use App\Model\Entity\Body;
use App\Model\Entity\Deposit;
use App\Model\Exception\InvalidDateTimeException;
use App\Model\Exception\InvalidUploadException;
use App\Model\Table\BodiesTable;
use App\Model\Table\DepositsTable;
use App\Model\Table\PluginFeedEventsTable;
use Cake\Chronos\Chronos;
use Cake\Datasource\EntityInterface;
use Cake\ORM\TableRegistry;
use LogicException;

/**
 * Coordinates one authenticated RhinoSpotter upload batch.
 *
 * The service owns protocol validation, idempotent source storage, and the
 * upload transaction. Controllers retain HTTP response translation.
 */
final class RhinoSpotterUploadService
{
    /**
     * Store one upload batch and return its RhinoSpotter response.
     *
     * @param \App\Model\Entity\Account $account Authenticated account.
     * @param array<mixed> $deposits Uploaded deposits.
     * @return array{rev: int, deposits: list<array<string, mixed>>, more: false}
     */
    public function upload(Account $account, array $deposits): array
    {
        $uploads = $this->depositEntities($account, $deposits);
        $storedSources = $this->storeUploads($uploads);
        $feedEvents = $this->feedEvents();

        return [
            'rev' => $feedEvents->currentRevision((int)$account->id),
            'deposits' => array_values(array_map(
                $this->downloadPayload(...),
                $storedSources,
            )),
            'more' => false,
        ];
    }

    /**
     * @param \App\Model\Entity\Account $account Authenticated account.
     * @param array<mixed> $deposits Uploaded deposits.
     * @return list<array{body: \App\Model\Entity\Body, deposit: \App\Model\Entity\Deposit}>
     */
    private function depositEntities(
        Account $account,
        array $deposits,
    ): array {
        $bodies = $this->bodies();
        $depositTable = $this->deposits();
        $receivedAt = Chronos::now()->toDateTimeString();
        $entities = [];
        $pluginDepositIds = [];
        $bodyFields = array_flip(['system_address', 'system', 'body_id', 'body']);
        $depositFields = array_flip([
            'location',
            'commander',
            'latitude',
            'longitude',
            'heading',
            'planet_radius',
            'material',
            'rigs',
            'amount',
            'density',
            'terrain',
            'depleted',
            'depleted_at',
            'mined_again_at',
            'marked_at',
            'updated_at',
        ]);

        foreach ($deposits as $index => $deposit) {
            if (!is_array($deposit)) {
                throw new InvalidUploadException(
                    $index,
                    'Each deposit shall be an object.',
                );
            }

            $bodyValues = array_replace(
                array_fill_keys(array_keys($bodyFields), null),
                ['system' => '', 'body' => ''],
                array_intersect_key($deposit, $bodyFields),
            );
            $bodyValues['system'] ??= '';
            $bodyValues['body'] ??= '';
            $body = $bodies->newEntity($bodyValues);

            try {
                $sourceValues = array_replace(
                    array_fill_keys(array_keys($depositFields), null),
                    array_intersect_key($deposit, $depositFields),
                );
                $sourceValues['location'] ??= 0;
                $sourceValues['commander'] ??= 'anonymous';
                $source = $depositTable->newEntity($sourceValues + [
                    'deposit_type' => 'source',
                    'account_id' => $account->id,
                    'plugin_deposit_id' => $deposit['id'] ?? null,
                    'received_at' => $receivedAt,
                    'payload_snapshot' => json_encode(
                        $deposit,
                        JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION,
                    ),
                    'removed_at' => null,
                ], ['validate' => 'sourceUpload']);
            } catch (InvalidDateTimeException $exception) {
                throw new InvalidUploadException($index, $exception->getMessage());
            }

            if (!$body instanceof Body || !$source instanceof Deposit) {
                throw new LogicException('The upload models returned unexpected entities.');
            }

            $this->throwEntityErrors($index, $body);
            $this->throwEntityErrors($index, $source);
            $pluginDepositId = (int)$source->plugin_deposit_id;
            if (isset($pluginDepositIds[$pluginDepositId])) {
                throw new InvalidUploadException(
                    $index,
                    'The id field shall occur only once in an upload.',
                );
            }
            $pluginDepositIds[$pluginDepositId] = true;

            $entities[] = [
                'body' => $body,
                'deposit' => $source,
            ];
        }

        return $entities;
    }

    /**
     * @param list<array{body: \App\Model\Entity\Body, deposit: \App\Model\Entity\Deposit}> $uploads
     * @return list<\App\Model\Entity\Deposit>
     */
    private function storeUploads(array $uploads): array
    {
        $bodies = $this->bodies();
        $deposits = $this->deposits();
        $feedEvents = $this->feedEvents();
        $storedSources = [];
        $deposits->getConnection()->transactional(
            function () use ($uploads, $bodies, $deposits, $feedEvents, &$storedSources): void {
                foreach ($uploads as $upload) {
                    $storedBody = $bodies->storeUploadIdentity($upload['body']);
                    $uploadedDeposit = $upload['deposit'];
                    $storedDeposit = $deposits->findSource(
                        (int)$uploadedDeposit->account_id,
                        (int)$uploadedDeposit->plugin_deposit_id,
                    );
                    if ($storedDeposit === null) {
                        $storedDeposit = $uploadedDeposit;
                        $changed = true;
                    } else {
                        $changed = $storedDeposit->payload_snapshot
                            !== $uploadedDeposit->payload_snapshot
                            || (int)$storedDeposit->body_record_id !== (int)$storedBody->id
                            || $storedDeposit->removed_at !== null;
                        $storedDeposit = $deposits->patchEntity(
                            $storedDeposit,
                            $uploadedDeposit->toArray(),
                        );
                    }

                    $storedDeposit->body_record_id = $storedBody->id;
                    $saved = $deposits->saveOrFail($storedDeposit);
                    if (!$saved instanceof Deposit) {
                        throw new LogicException('DepositsTable saved an unexpected entity.');
                    }
                    if ($changed) {
                        $feedEvents->upsert(
                            (int)$saved->account_id,
                            (int)$saved->id,
                            $this->downloadPayload($saved),
                        );
                    }
                    $storedSources[(int)$saved->id] = $saved;
                    unset($changed);
                }
            },
        );

        return array_values($storedSources);
    }

    /**
     * Build the RhinoSpotter download shape from a stored source row.
     *
     * @param \App\Model\Entity\Deposit $deposit Stored source deposit.
     * @return array<string, mixed>
     */
    private function downloadPayload(Deposit $deposit): array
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

    /**
     * @param int $index Deposit array index.
     * @param \Cake\Datasource\EntityInterface $entity Marshalled entity.
     * @return void
     */
    private function throwEntityErrors(
        int $index,
        EntityInterface $entity,
    ): void {
        if (!$entity->hasErrors()) {
            return;
        }

        $field = (string)array_key_first($entity->getErrors());
        throw new InvalidUploadException(
            $index,
            sprintf('The %s field is not valid.', $field),
        );
    }

    /**
     * @return \App\Model\Table\BodiesTable
     */
    private function bodies(): BodiesTable
    {
        $table = TableRegistry::getTableLocator()->get('Bodies');
        if (!$table instanceof BodiesTable) {
            throw new LogicException('The Bodies model table is not configured.');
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
