<?php
declare(strict_types=1);

namespace App\Model\Service;

use App\Model\Entity\Account;
use App\Model\Entity\Body;
use App\Model\Entity\Deposit;
use App\Model\Entity\PendingSourceDeposit;
use App\Model\Entity\System;
use App\Model\Exception\InvalidDateTimeException;
use App\Model\Exception\InvalidUploadException;
use App\Model\Table\BodiesTable;
use App\Model\Table\DepositsTable;
use App\Model\Table\PendingSourceDepositsTable;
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
    private BodiesTable $bodies;

    private DepositsTable $deposits;

    private PendingSourceDepositsTable $pending;

    private PluginFeedEventsTable $feedEvents;

    private SpanshJobQueue $spanshJobs;

    /**
     * Resolve tables once for the upload transaction workflow.
     */
    public function __construct()
    {
        $locator = TableRegistry::getTableLocator();
        /** @var \App\Model\Table\BodiesTable $bodies */
        $bodies = $locator->get('Bodies');
        /** @var \App\Model\Table\DepositsTable $deposits */
        $deposits = $locator->get('Deposits');
        /** @var \App\Model\Table\PendingSourceDepositsTable $pending */
        $pending = $locator->get('PendingSourceDeposits');
        /** @var \App\Model\Table\PluginFeedEventsTable $feedEvents */
        $feedEvents = $locator->get('PluginFeedEvents');
        $this->bodies = $bodies;
        $this->deposits = $deposits;
        $this->pending = $pending;
        $this->feedEvents = $feedEvents;
        $this->spanshJobs = new SpanshJobQueue();
    }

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
        $storedSources = $this->storeUploads($account, $uploads);

        return [
            'rev' => $this->feedEvents->currentRevision((int)$account->id),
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
     * @return list<array{
     *   pending: bool,
     *   body: \App\Model\Entity\Body|null,
     *   deposit: \App\Model\Entity\Deposit|\App\Model\Entity\PendingSourceDeposit
     * }>
     */
    private function depositEntities(
        Account $account,
        array $deposits,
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
            $bodyValues['radius'] = $deposit['planet_radius'] ?? null;
            $bodyValues['system'] ??= '';
            $bodyValues['body'] ??= '';
            if (
                trim($bodyValues['system']) === ''
                || trim($bodyValues['body']) === ''
            ) {
                throw new InvalidUploadException(
                    $index,
                    'The system and body fields shall not be empty.',
                );
            }
            $bodyValues = $this->resolveKnownIdentity($bodyValues);
            $complete = $bodyValues['system_address'] !== null
                && $bodyValues['body_id'] !== null
                && $bodyValues['radius'] !== null;
            $body = $complete
                ? new Body([
                    'system_address' => (int)$bodyValues['system_address'],
                    'body_id' => (int)$bodyValues['body_id'],
                    'body' => (string)$bodyValues['body'],
                    'radius' => (float)$bodyValues['radius'],
                    'system_record' => new System([
                        'system_address' =>
                            (int)$bodyValues['system_address'],
                        'name' => (string)$bodyValues['system'],
                    ]),
                ])
                : null;

            try {
                $sourceValues = array_replace(
                    array_fill_keys(array_keys($depositFields), null),
                    array_intersect_key($deposit, $depositFields),
                );
                $sourceValues['location'] ??= 0;
                $sourceValues['commander'] ??= 'anonymous';
                $source = $this->deposits->newEntity($sourceValues + [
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
                'pending' => !$complete,
                'body' => $body,
                'deposit' => $complete
                    ? $source
                    : $this->pendingDeposit(
                        $account,
                        $deposit,
                        $bodyValues,
                        $receivedAt,
                    ),
            ];
        }

        return $entities;
    }

    /**
     * Fill upload identity from an already resolved body.
     *
     * @param array<string, mixed> $values Uploaded body values.
     * @return array<string, mixed>
     */
    private function resolveKnownIdentity(
        array $values,
    ): array {
        if (
            !is_string($values['system'] ?? null)
            || !is_string($values['body'] ?? null)
        ) {
            return $values;
        }
        $query = $this->bodies->find()
            ->innerJoinWith('Systems')
            ->where(['Bodies.body' => $values['body']]);
        if ($values['system_address'] !== null) {
            $query->where([
                'Systems.system_address' => $values['system_address'],
            ]);
        } else {
            $query->where(['Systems.name' => $values['system']]);
        }
        /** @var \App\Model\Entity\Body|null $known */
        $known = $query->contain(['Systems'])->first();
        if ($known === null) {
            return $values;
        }
        $values['system_address'] ??=
            $known->system_record->system_address;
        $values['body_id'] ??= $known->body_id;
        $values['radius'] ??= $known->radius;

        return $values;
    }

    /**
     * @param \App\Model\Entity\Account $account Authenticated account.
     * @param array<string, mixed> $deposit Uploaded deposit.
     * @param array<string, mixed> $bodyValues Body identity.
     * @param \Cake\Chronos\Chronos $receivedAt Receipt time.
     * @return \App\Model\Entity\PendingSourceDeposit
     */
    private function pendingDeposit(
        Account $account,
        array $deposit,
        array $bodyValues,
        Chronos $receivedAt,
    ): PendingSourceDeposit {
        /** @var \App\Model\Entity\PendingSourceDeposit $entity */
        $entity = $this->pending->newEntity([
            'account_id' => $account->id,
            'plugin_deposit_id' => $deposit['id'],
            'system_address' => $bodyValues['system_address'],
            'system_name' => $bodyValues['system'],
            'body_id' => $bodyValues['body_id'],
            'body_name' => $bodyValues['body'],
            'radius' => $bodyValues['radius'],
            'payload_snapshot' => json_encode(
                $deposit,
                JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION,
            ),
            'status' => 'pending',
            'resolution_attempts' => 0,
            'updated_at' => $deposit['updated_at'] ?? null,
            'received_at' => $receivedAt,
        ]);

        return $entity;
    }

    /**
     * @param list<array{body: \App\Model\Entity\Body, deposit: \App\Model\Entity\Deposit}> $uploads
     * @return list<\App\Model\Entity\Deposit>
     */
    private function storeUploads(
        Account $account,
        array $uploads,
    ): array {
        $storedSources = [];
        $this->deposits->getConnection()->transactional(
            function () use (
                $account,
                $uploads,
                &$storedSources,
            ): void {
                foreach ($uploads as $upload) {
                    $uploadedDeposit = $upload['deposit'];
                    if ($upload['pending']) {
                        $storedPending = $this->pending->find()
                            ->where([
                                'account_id' => $uploadedDeposit->account_id,
                                'plugin_deposit_id' =>
                                    $uploadedDeposit->plugin_deposit_id,
                            ])
                            ->first();
                        $storedSource = $this->deposits->findSource(
                            (int)$uploadedDeposit->account_id,
                            (int)$uploadedDeposit->plugin_deposit_id,
                        );
                        if (
                            (
                                $storedPending !== null
                                && $this->isOlder(
                                    $uploadedDeposit,
                                    $storedPending,
                                )
                            )
                            || (
                                $storedSource !== null
                                && $this->isOlder(
                                    $uploadedDeposit,
                                    $storedSource,
                                )
                            )
                        ) {
                            continue;
                        }
                        if ($storedPending === null) {
                            $storedPending = $uploadedDeposit;
                        } else {
                            $this->pending->patchEntity(
                                $storedPending,
                                $uploadedDeposit->toArray() + [
                                    'last_error' => null,
                                ],
                            );
                            $storedPending->last_error = null;
                            $storedPending->status = 'pending';
                            $storedPending->resolution_attempts = 0;
                        }
                        $storedPending = $this->pending->saveOrFail(
                            $storedPending,
                        );
                        if ($storedSource !== null) {
                            $this->removeActiveSource($account, $storedSource);
                        }
                        $this->spanshJobs->pendingSystem($storedPending);
                        continue;
                    }
                    $storedDeposit = $this->deposits->findSource(
                        (int)$uploadedDeposit->account_id,
                        (int)$uploadedDeposit->plugin_deposit_id,
                    );
                    $storedPending = $this->pending->find()
                        ->where([
                            'account_id' => $uploadedDeposit->account_id,
                            'plugin_deposit_id' =>
                                $uploadedDeposit->plugin_deposit_id,
                        ])
                        ->first();
                    if (
                        (
                            $storedPending !== null
                            && $this->isOlder(
                                $uploadedDeposit,
                                $storedPending,
                            )
                        )
                        || (
                            $storedDeposit !== null
                            && $this->isOlder(
                                $uploadedDeposit,
                                $storedDeposit,
                            )
                        )
                    ) {
                        if ($storedDeposit !== null) {
                            $storedSources[(int)$storedDeposit->id] =
                                $storedDeposit;
                        }

                        continue;
                    }
                    $this->pending->deleteAll([
                        'account_id' => $uploadedDeposit->account_id,
                        'plugin_deposit_id' =>
                            $uploadedDeposit->plugin_deposit_id,
                    ]);

                    $storedBody = $this->bodies->storeUploadBody($upload['body']);
                    if ($storedDeposit === null) {
                        $storedDeposit = $uploadedDeposit;
                        $changed = true;
                    } else {
                        $changed = $storedDeposit->payload_snapshot
                            !== $uploadedDeposit->payload_snapshot
                            || (int)$storedDeposit->body_record_id !== (int)$storedBody->id;
                        $storedDeposit = $this->deposits->patchEntity(
                            $storedDeposit,
                            $uploadedDeposit->toArray(),
                        );
                    }

                    $storedDeposit->body_record_id = $storedBody->id;
                    $saved = $this->deposits->saveOrFail($storedDeposit);
                    (new CrashBookmarkSynchronizer())
                        ->synchronizeSource($account, $saved);
                    if ($changed) {
                        $this->feedEvents->upsert(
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
     * Remove the active source state replaced by a pending upload.
     *
     * @param \App\Model\Entity\Account $account Authenticated account.
     * @param \App\Model\Entity\Deposit $source Stored source deposit.
     * @return void
     */
    private function removeActiveSource(Account $account, Deposit $source): void
    {
        $this->feedEvents->deleted(
            (int)$account->id,
            (int)$source->id,
        );
        $this->deposits->deleteOrFail($source);
        (new CrashBookmarkAccessService())->reconcileAccount(
            (int)$account->id,
        );
    }

    /**
     * Check whether an upload is older than the stored source state.
     *
     * @param \App\Model\Entity\Deposit|\App\Model\Entity\PendingSourceDeposit $upload Incoming state.
     * @param \App\Model\Entity\Deposit|\App\Model\Entity\PendingSourceDeposit $stored Stored state.
     * @return bool
     */
    private function isOlder(
        Deposit|PendingSourceDeposit $upload,
        Deposit|PendingSourceDeposit $stored,
    ): bool {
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
