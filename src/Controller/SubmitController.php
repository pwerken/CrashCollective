<?php
declare(strict_types=1);

namespace App\Controller;

use App\Model\Entity\Account;
use App\Model\Entity\Body;
use App\Model\Entity\Deposit;
use App\Model\Exception\InvalidDateTimeException;
use App\Model\Table\AccountsTable;
use App\Model\Table\BodiesTable;
use App\Model\Table\DepositsTable;
use App\Security\PluginKeyDigest;
use App\Synchronization\InvalidUploadException;
use Cake\Chronos\Chronos;
use Cake\Datasource\EntityInterface;
use Cake\Http\Response;
use LogicException;

class SubmitController extends AppController
{
    /**
     * Authenticate and acknowledge a RhinoSpotter upload.
     *
     * @return \Cake\Http\Response
     */
    public function submit(): Response
    {
        $accessKey = $this->request->getData('access_key');
        $account = $this->findAccount($accessKey);

        if ($account === null) {
            return $this->jsonResponse(401, [
                'error' => [
                    'code' => 'invalid_access_key',
                    'message' => 'The access key is not valid.',
                ],
            ]);
        }

        $deposits = $this->request->getData('deposits');
        if (!is_array($deposits) || !array_is_list($deposits)) {
            return $this->jsonResponse(400, [
                'error' => [
                    'code' => 'invalid_deposits',
                    'message' => 'The deposits field shall be an array.',
                ],
            ]);
        }

        if (count($deposits) > 50) {
            return $this->jsonResponse(400, [
                'error' => [
                    'code' => 'too_many_deposits',
                    'message' => 'An upload shall contain at most 50 deposits.',
                ],
            ]);
        }

        try {
            $bodiesTable = $this->bodiesTable();
            $depositsTable = $this->depositsTable();
            $entities = $this->depositEntities(
                $account,
                $deposits,
                $bodiesTable,
                $depositsTable,
            );
            $this->storeUploads(
                $entities,
                $bodiesTable,
                $depositsTable,
            );
        } catch (InvalidUploadException $exception) {
            return $this->jsonResponse(400, [
                'error' => [
                    'code' => 'invalid_deposit',
                    'message' => $exception->getMessage(),
                    'index' => $exception->index,
                ],
            ]);
        }

        return $this->jsonResponse(200, [
            'rev' => 0,
            'deposits' => [],
            'more' => false,
        ]);
    }

    /**
     * Convert RhinoSpotter upload values to model entities.
     *
     * @param \App\Model\Entity\Account $account Authenticated account.
     * @param array<mixed> $deposits Uploaded deposits.
     * @param \App\Model\Table\BodiesTable $bodies Bodies model.
     * @param \App\Model\Table\DepositsTable $depositTable Deposits model.
     * @return list<array{body: \App\Model\Entity\Body, deposit: \App\Model\Entity\Deposit}>
     */
    private function depositEntities(
        Account $account,
        array $deposits,
        BodiesTable $bodies,
        DepositsTable $depositTable,
    ): array {
        $receivedAt = Chronos::now()->toDateTimeString();
        $entities = [];

        foreach ($deposits as $index => $deposit) {
            if (!is_array($deposit)) {
                throw new InvalidUploadException(
                    $index,
                    'Each deposit shall be an object.',
                );
            }

            $body = $bodies->newEntity([
                'system_address' => $deposit['system_address'] ?? null,
                'system_name' => $deposit['system'] ?? '',
                'body_id' => $deposit['body_id'] ?? null,
                'name' => $deposit['body'] ?? '',
            ]);
            try {
                $source = $depositTable->newEntity([
                'deposit_type' => 'source',
                'account_id' => $account->id,
                'crash_id' => null,
                'plugin_deposit_id' => $deposit['id'] ?? null,
                'location_key' => $deposit['location'] ?? 0,
                'attribution' => $deposit['commander'] ?? 'anonymous',
                'latitude' => $deposit['latitude'] ?? null,
                'longitude' => $deposit['longitude'] ?? null,
                'heading' => $deposit['heading'] ?? null,
                'planet_radius' => $deposit['planet_radius'] ?? null,
                'commodity' => $deposit['material'] ?? null,
                'rigs' => $deposit['rigs'] ?? null,
                'amount' => $deposit['amount'] ?? null,
                'density' => $deposit['density'] ?? null,
                'terrain' => $deposit['terrain'] ?? null,
                'depleted' => $deposit['depleted'] ?? null,
                'depleted_at' => $deposit['depleted_at'] ?? null,
                'mined_again_at' => $deposit['mined_again_at'] ?? null,
                'marked_at' => $deposit['marked_at'] ?? null,
                'source_updated_at' => $deposit['updated_at'] ?? null,
                'received_at' => $receivedAt,
                'payload_snapshot' => json_encode(
                    $deposit,
                    JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION,
                ),
                'removed_at' => null,
                ]);
            } catch (InvalidDateTimeException $exception) {
                throw new InvalidUploadException($index, $exception->getMessage());
            }

            if (!$body instanceof Body || !$source instanceof Deposit) {
                throw new LogicException('The upload models returned unexpected entities.');
            }

            $this->throwEntityErrors($index, $body);
            $this->throwEntityErrors($index, $source);

            $entities[] = [
                'body' => $body,
                'deposit' => $source,
            ];
        }

        return $entities;
    }

    /**
     * Store a batch of RhinoSpotter bookmarks.
     *
     * @param list<array{body: \App\Model\Entity\Body, deposit: \App\Model\Entity\Deposit}> $uploads
     * @param \App\Model\Table\BodiesTable $bodies Bodies model.
     * @param \App\Model\Table\DepositsTable $deposits Deposits model.
     * @return void
     */
    private function storeUploads(
        array $uploads,
        BodiesTable $bodies,
        DepositsTable $deposits,
    ): void {
        $deposits->getConnection()->transactional(
            function () use ($uploads, $bodies, $deposits): void {
                foreach ($uploads as $upload) {
                    $storedBody = $bodies->storeUploadIdentity($upload['body']);
                    $uploadedDeposit = $upload['deposit'];
                    $storedDeposit = $deposits->findSource(
                        (int)$uploadedDeposit->account_id,
                        (int)$uploadedDeposit->plugin_deposit_id,
                    );
                    if ($storedDeposit === null) {
                        $storedDeposit = $uploadedDeposit;
                    } else {
                        $storedDeposit = $deposits->patchEntity(
                            $storedDeposit,
                            $uploadedDeposit->toArray(),
                        );
                    }

                    $storedDeposit->body_record_id = $storedBody->id;
                    $storedDeposit->created_at ??= $storedDeposit->received_at;
                    $saved = $deposits->saveOrFail($storedDeposit);
                    if (!$saved instanceof Deposit) {
                        throw new LogicException('DepositsTable saved an unexpected entity.');
                    }
                }
            },
        );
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
     * Find the account that owns a plugin key.
     *
     * @param mixed $accessKey Submitted plugin key.
     * @return \App\Model\Entity\Account|null
     */
    private function findAccount(mixed $accessKey): ?Account
    {
        if (!is_string($accessKey) || $accessKey === '') {
            return null;
        }

        return $this->accountsTable()->findByPluginKeyDigest(
            PluginKeyDigest::hash($accessKey),
        );
    }

    /**
     * @return \App\Model\Table\AccountsTable
     */
    private function accountsTable(): AccountsTable
    {
        $table = $this->fetchTable('Accounts');
        if (!$table instanceof AccountsTable) {
            throw new LogicException('The Accounts model table is not configured.');
        }

        return $table;
    }

    /**
     * @return \App\Model\Table\BodiesTable
     */
    private function bodiesTable(): BodiesTable
    {
        $table = $this->fetchTable('Bodies');
        if (!$table instanceof BodiesTable) {
            throw new LogicException('The Bodies model table is not configured.');
        }

        return $table;
    }

    /**
     * @return \App\Model\Table\DepositsTable
     */
    private function depositsTable(): DepositsTable
    {
        $table = $this->fetchTable('Deposits');
        if (!$table instanceof DepositsTable) {
            throw new LogicException('The Deposits model table is not configured.');
        }

        return $table;
    }

    /**
     * Build a non-cacheable JSON response.
     *
     * @param int $status HTTP status.
     * @param array<string, mixed> $body Response body.
     * @return \Cake\Http\Response
     */
    private function jsonResponse(int $status, array $body): Response
    {
        return $this->response
            ->withStatus($status)
            ->withType('application/json')
            ->withHeader('Cache-Control', 'no-store')
            ->withStringBody((string)json_encode($body, JSON_THROW_ON_ERROR));
    }
}
