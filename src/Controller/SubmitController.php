<?php
declare(strict_types=1);

namespace App\Controller;

use App\Model\Entity\Account;
use App\Model\Entity\Body;
use App\Model\Entity\Deposit;
use App\Model\Table\AccountsTable;
use App\Model\Table\BodiesTable;
use App\Model\Table\DepositsTable;
use App\Security\PluginKeyDigest;
use App\Synchronization\InvalidUploadException;
use App\Synchronization\RhinoSpotterUploadService;
use Cake\Chronos\Chronos;
use Cake\Http\Response;
use DateMalformedStringException;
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
            (new RhinoSpotterUploadService(
                $bodiesTable,
                $depositsTable,
            ))->store($entities);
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

            $normalized = $this->normalizeDeposit($index, $deposit);
            $body = $bodies->newEntity([
                'system_address' => $normalized['system_address'],
                'system_name' => $normalized['system_name'],
                'body_id' => $normalized['body_id'],
                'name' => $normalized['body_name'],
            ]);
            $source = $depositTable->newEntity([
                'deposit_type' => 'source',
                'account_id' => $account->id,
                'crash_id' => null,
                'plugin_deposit_id' => $normalized['plugin_deposit_id'],
                'location_key' => $normalized['location_key'],
                'attribution' => $normalized['attribution'],
                'latitude' => $normalized['latitude'],
                'longitude' => $normalized['longitude'],
                'heading' => $normalized['heading'],
                'planet_radius' => $normalized['planet_radius'],
                'commodity' => $normalized['commodity'],
                'rigs' => $normalized['rigs'],
                'amount' => $normalized['amount'],
                'density' => $normalized['density'],
                'terrain' => $normalized['terrain'],
                'depleted' => $normalized['depleted'],
                'depleted_at' => $normalized['depleted_at'],
                'mined_again_at' => $normalized['mined_again_at'],
                'marked_at' => $normalized['marked_at'],
                'source_updated_at' => $normalized['source_updated_at'],
                'received_at' => $receivedAt,
                'payload_snapshot' => $normalized['payload_snapshot'],
                'removed_at' => null,
            ]);

            if (!$body instanceof Body || !$source instanceof Deposit) {
                throw new LogicException('The upload models returned unexpected entities.');
            }

            $entities[] = [
                'body' => $body,
                'deposit' => $source,
            ];
        }

        return $entities;
    }

    /**
     * @param int $index Deposit array index.
     * @param array<string, mixed> $deposit Uploaded deposit.
     * @return array<string, mixed>
     */
    private function normalizeDeposit(int $index, array $deposit): array
    {
        $pluginDepositId = $deposit['id'] ?? null;
        if (!is_int($pluginDepositId)) {
            throw new InvalidUploadException(
                $index,
                'The deposit id shall be an integer.',
            );
        }

        return [
            'plugin_deposit_id' => $pluginDepositId,
            'system_address' => $this->nullableInteger($index, $deposit, 'system_address'),
            'system_name' => $this->nullableString($index, $deposit, 'system') ?? '',
            'body_id' => $this->nullableInteger($index, $deposit, 'body_id'),
            'body_name' => $this->nullableString($index, $deposit, 'body') ?? '',
            'location_key' => $this->nullableInteger($index, $deposit, 'location', 0) ?? 0,
            'attribution' => $this->nullableString($index, $deposit, 'commander')
                ?? 'anonymous',
            'latitude' => $this->nullableNumber($index, $deposit, 'latitude'),
            'longitude' => $this->nullableNumber($index, $deposit, 'longitude'),
            'heading' => $this->nullableNumber($index, $deposit, 'heading'),
            'planet_radius' => $this->nullableInteger($index, $deposit, 'planet_radius'),
            'commodity' => $this->nullableString($index, $deposit, 'material'),
            'rigs' => $this->nullableInteger($index, $deposit, 'rigs'),
            'amount' => $this->nullableString($index, $deposit, 'amount'),
            'density' => $this->nullableString($index, $deposit, 'density'),
            'terrain' => $this->nullableString($index, $deposit, 'terrain'),
            'depleted' => $this->nullableBoolean($index, $deposit, 'depleted'),
            'depleted_at' => $this->nullableDateTime($index, $deposit, 'depleted_at'),
            'mined_again_at' => $this->nullableDateTime($index, $deposit, 'mined_again_at'),
            'marked_at' => $this->nullableDateTime($index, $deposit, 'marked_at'),
            'source_updated_at' => $this->nullableDateTime($index, $deposit, 'updated_at'),
            'payload_snapshot' => json_encode(
                $deposit,
                JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION,
            ),
        ];
    }

    /**
     * @param int $index Deposit array index.
     * @param array<string, mixed> $deposit Uploaded deposit.
     * @param string $field Field name.
     * @return int|null
     */
    private function nullableInteger(
        int $index,
        array $deposit,
        string $field,
        ?int $default = null,
    ): ?int {
        $value = array_key_exists($field, $deposit) ? $deposit[$field] : $default;

        if ($value === null || is_int($value)) {
            return $value;
        }

        if (is_float($value) && is_finite($value) && floor($value) === $value) {
            return (int)$value;
        }

        throw new InvalidUploadException(
            $index,
            sprintf('The %s field shall be an integer or null.', $field),
        );
    }

    /**
     * @param int $index Deposit array index.
     * @param array<string, mixed> $deposit Uploaded deposit.
     * @param string $field Field name.
     * @return float|null
     */
    private function nullableNumber(int $index, array $deposit, string $field): ?float
    {
        $value = $deposit[$field] ?? null;
        if ($value === null) {
            return null;
        }

        if (is_int($value) || is_float($value)) {
            $value = (float)$value;
            if (is_finite($value)) {
                return $value;
            }
        }

        throw new InvalidUploadException(
            $index,
            sprintf('The %s field shall be a number or null.', $field),
        );
    }

    /**
     * @param int $index Deposit array index.
     * @param array<string, mixed> $deposit Uploaded deposit.
     * @param string $field Field name.
     * @return string|null
     */
    private function nullableString(int $index, array $deposit, string $field): ?string
    {
        $value = $deposit[$field] ?? null;
        if ($value === null || is_string($value)) {
            return $value;
        }

        throw new InvalidUploadException(
            $index,
            sprintf('The %s field shall be a string or null.', $field),
        );
    }

    /**
     * @param int $index Deposit array index.
     * @param array<string, mixed> $deposit Uploaded deposit.
     * @param string $field Field name.
     * @return bool|null
     */
    private function nullableBoolean(int $index, array $deposit, string $field): ?bool
    {
        $value = $deposit[$field] ?? null;
        if ($value === null || is_bool($value)) {
            return $value;
        }

        throw new InvalidUploadException(
            $index,
            sprintf('The %s field shall be a boolean or null.', $field),
        );
    }

    /**
     * @param int $index Deposit array index.
     * @param array<string, mixed> $deposit Uploaded deposit.
     * @param string $field Field name.
     * @return string|null
     */
    private function nullableDateTime(int $index, array $deposit, string $field): ?string
    {
        $value = $this->nullableString($index, $deposit, $field);
        if ($value === null) {
            return null;
        }

        try {
            return Chronos::parse($value)
                ->setTimezone('UTC')
                ->toDateTimeString();
        } catch (DateMalformedStringException) {
            throw new InvalidUploadException(
                $index,
                sprintf('The %s field shall be a valid date and time.', $field),
            );
        }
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
