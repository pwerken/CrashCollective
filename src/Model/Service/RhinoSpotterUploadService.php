<?php
declare(strict_types=1);

namespace App\Model\Service;

use App\Model\Entity\Account;
use App\Model\Entity\Deposit;
use App\Model\Exception\InvalidDateTimeException;
use App\Model\Exception\InvalidUploadException;
use App\Model\Table\BodiesTable;
use App\Model\Table\DepositsTable;
use App\Model\Table\PluginFeedEventsTable;
use App\Model\Table\SourceBookmarkDeletionsTable;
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
        /** @var \App\Model\Table\BodiesTable $bodies */
        $bodies = TableRegistry::getTableLocator()->get('Bodies');
        /** @var \App\Model\Table\DepositsTable $depositTable */
        $depositTable = TableRegistry::getTableLocator()->get('Deposits');
        /** @var \App\Model\Table\PluginFeedEventsTable $feedEvents */
        $feedEvents = TableRegistry::getTableLocator()->get('PluginFeedEvents');
        /** @var \App\Model\Table\SourceBookmarkDeletionsTable $deletions */
        $deletions = TableRegistry::getTableLocator()->get('SourceBookmarkDeletions');

        $uploads = $this->depositEntities($account, $deposits, $bodies, $depositTable);
        $storedSources = $this->storeUploads(
            $uploads,
            $bodies,
            $depositTable,
            $feedEvents,
            $deletions,
        );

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
     * @param \App\Model\Table\BodiesTable $bodies Bodies Table.
     * @param \App\Model\Table\DepositsTable $depositTable Deposits Table.
     * @return list<array{body: \App\Model\Entity\Body, deposit: \App\Model\Entity\Deposit}>
     */
    private function depositEntities(
        Account $account,
        array $deposits,
        BodiesTable $bodies,
        DepositsTable $depositTable,
    ): array {
        $receivedAt = Chronos::now();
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
            $this->validateRawFields($index, $deposit);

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
                ], ['validate' => 'sourceUpload']);
            } catch (InvalidDateTimeException $exception) {
                throw new InvalidUploadException($index, $exception->getMessage());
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
     * @param \App\Model\Table\BodiesTable $bodies Bodies Table.
     * @param \App\Model\Table\DepositsTable $deposits Deposits Table.
     * @param \App\Model\Table\PluginFeedEventsTable $feedEvents Feed events Table.
     * @param \App\Model\Table\SourceBookmarkDeletionsTable $deletions Source deletion IDs.
     * @return list<\App\Model\Entity\Deposit>
     */
    private function storeUploads(
        array $uploads,
        BodiesTable $bodies,
        DepositsTable $deposits,
        PluginFeedEventsTable $feedEvents,
        SourceBookmarkDeletionsTable $deletions,
    ): array {
        $storedSources = [];
        $deposits->getConnection()->transactional(
            function () use (
                $uploads,
                $bodies,
                $deposits,
                $feedEvents,
                $deletions,
                &$storedSources,
            ): void {
                foreach ($uploads as $upload) {
                    $uploadedDeposit = $upload['deposit'];
                    $storedDeposit = $deposits->findSource(
                        (int)$uploadedDeposit->account_id,
                        (int)$uploadedDeposit->plugin_deposit_id,
                    );
                    if ($storedDeposit !== null && $this->isOlder($uploadedDeposit, $storedDeposit)) {
                        $storedSources[(int)$storedDeposit->id] = $storedDeposit;

                        continue;
                    }

                    $storedBody = $bodies->storeUploadIdentity($upload['body']);
                    if ($storedDeposit === null) {
                        $stableId = $deletions->consume(
                            (int)$uploadedDeposit->account_id,
                            (int)$uploadedDeposit->plugin_deposit_id,
                        );
                        if ($stableId !== null) {
                            $uploadedDeposit->id = $stableId;
                        }
                        $storedDeposit = $uploadedDeposit;
                        $changed = true;
                    } else {
                        $changed = $storedDeposit->payload_snapshot
                            !== $uploadedDeposit->payload_snapshot
                            || (int)$storedDeposit->body_record_id !== (int)$storedBody->id;
                        $storedDeposit = $deposits->patchEntity(
                            $storedDeposit,
                            $uploadedDeposit->toArray(),
                        );
                    }

                    $storedDeposit->body_record_id = $storedBody->id;
                    $saved = $deposits->saveOrFail($storedDeposit);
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
     * Check whether an upload is older than the stored source state.
     *
     * @param \App\Model\Entity\Deposit $upload Incoming source state.
     * @param \App\Model\Entity\Deposit $stored Stored source state.
     * @return bool
     */
    private function isOlder(Deposit $upload, Deposit $stored): bool
    {
        $uploadUpdatedAt = $upload->updated_at;
        $storedUpdatedAt = $stored->updated_at;

        if ($uploadUpdatedAt !== null || $storedUpdatedAt !== null) {
            if ($uploadUpdatedAt === null) {
                return true;
            }
            if ($storedUpdatedAt === null) {
                return false;
            }

            $comparison = $uploadUpdatedAt <=> $storedUpdatedAt;
            if ($comparison !== 0) {
                return $comparison < 0;
            }
        }

        return $upload->received_at < $stored->received_at;
    }

    /**
     * Validate upload fields before CakePHP type coercion.
     *
     * @param int $index Deposit array index.
     * @param array<string, mixed> $deposit Uploaded deposit.
     * @return void
     */
    private function validateRawFields(int $index, array $deposit): void
    {
        $this->validateRawInteger($index, $deposit, 'id', false);
        $this->validateRawInteger($index, $deposit, 'system_address', true);
        $this->validateRawInteger($index, $deposit, 'body_id', true);
        $this->validateRawInteger($index, $deposit, 'location', true, 0);
        $this->validateRawInteger($index, $deposit, 'rigs', true, 0);

        $this->validateRawNumber($index, $deposit, 'latitude', true, -90, 90);
        $this->validateRawNumber($index, $deposit, 'longitude', true, -180, 180);
        $this->validateRawNumber($index, $deposit, 'heading', true, 0, 360);
        $this->validateRawNumber($index, $deposit, 'planet_radius', true, 0);

        $stringFields = [
            'system',
            'body',
            'commander',
            'material',
            'amount',
            'density',
            'terrain',
        ];
        foreach ($stringFields as $field) {
            if (isset($deposit[$field]) && !is_string($deposit[$field])) {
                throw new InvalidUploadException($index, "The {$field} field shall be a string.");
            }
            if (isset($deposit[$field]) && strlen($deposit[$field]) > 255) {
                throw new InvalidUploadException(
                    $index,
                    "The {$field} field shall contain at most 255 characters.",
                );
            }
        }

        if (isset($deposit['depleted']) && !is_bool($deposit['depleted'])) {
            throw new InvalidUploadException($index, 'The depleted field shall be a boolean.');
        }
    }

    /**
     * @param int $index Deposit array index.
     * @param array<string, mixed> $deposit Uploaded deposit.
     * @param string $field Field name.
     * @param bool $nullable Whether null is accepted.
     * @param int|null $minimum Minimum value.
     * @return void
     */
    private function validateRawInteger(
        int $index,
        array $deposit,
        string $field,
        bool $nullable,
        ?int $minimum = null,
    ): void {
        if (!array_key_exists($field, $deposit) || $deposit[$field] === null) {
            if ($nullable) {
                return;
            }

            throw new InvalidUploadException($index, "The {$field} field shall be an integer.");
        }

        $value = $deposit[$field];
        if (!is_int($value) || ($minimum !== null && $value < $minimum)) {
            throw new InvalidUploadException($index, "The {$field} field shall be an integer.");
        }
    }

    /**
     * @param int $index Deposit array index.
     * @param array<string, mixed> $deposit Uploaded deposit.
     * @param string $field Field name.
     * @param bool $nullable Whether null is accepted.
     * @param float|int $minimum Minimum value.
     * @param float|int|null $maximum Maximum value.
     * @return void
     */
    private function validateRawNumber(
        int $index,
        array $deposit,
        string $field,
        bool $nullable,
        float|int $minimum,
        float|int|null $maximum = null,
    ): void {
        if (!array_key_exists($field, $deposit) || $deposit[$field] === null) {
            if ($nullable) {
                return;
            }

            throw new InvalidUploadException($index, "The {$field} field shall be a number.");
        }

        $value = $deposit[$field];
        if (
            (!is_int($value) && !is_float($value))
            || !is_finite($value)
            || $value < $minimum
            || ($maximum !== null && $value > $maximum)
        ) {
            throw new InvalidUploadException($index, "The {$field} field shall be a number.");
        }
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
}
