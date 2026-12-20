<?php
declare(strict_types=1);

namespace App\Synchronization;

use Cake\Chronos\Chronos;
use Cake\Database\Connection;
use DateMalformedStringException;

class RhinoSpotterUploadService
{
    /**
     * @param \Cake\Database\Connection $connection Database connection.
     */
    public function __construct(private Connection $connection)
    {
    }

    /**
     * Store a batch of RhinoSpotter bookmarks.
     *
     * @param int $accountId Authenticated account ID.
     * @param array<mixed> $deposits Uploaded deposits.
     * @return void
     */
    public function store(int $accountId, array $deposits): void
    {
        $normalized = [];
        foreach ($deposits as $index => $deposit) {
            if (!is_array($deposit)) {
                throw new InvalidUploadException(
                    $index,
                    'Each deposit shall be an object.',
                );
            }

            $normalized[] = $this->normalizeDeposit($index, $deposit);
        }

        $receivedAt = Chronos::now()->toDateTimeString();
        $this->connection->transactional(
            function () use ($accountId, $normalized, $receivedAt): void {
                foreach ($normalized as $deposit) {
                    $this->storeDeposit($accountId, $deposit, $receivedAt);
                }
            },
        );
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
     * @param int $accountId Authenticated account ID.
     * @param array<string, mixed> $deposit Normalized deposit.
     * @param string $receivedAt Server receipt time.
     * @return void
     */
    private function storeDeposit(int $accountId, array $deposit, string $receivedAt): void
    {
        $bodyId = $this->storeBody($deposit, $receivedAt);
        $values = [
            'deposit_type' => 'source',
            'account_id' => $accountId,
            'crash_id' => null,
            'plugin_deposit_id' => $deposit['plugin_deposit_id'],
            'body_record_id' => $bodyId,
            'location_key' => $deposit['location_key'],
            'attribution' => $deposit['attribution'],
            'latitude' => $deposit['latitude'],
            'longitude' => $deposit['longitude'],
            'heading' => $deposit['heading'],
            'planet_radius' => $deposit['planet_radius'],
            'commodity' => $deposit['commodity'],
            'rigs' => $deposit['rigs'],
            'amount' => $deposit['amount'],
            'density' => $deposit['density'],
            'terrain' => $deposit['terrain'],
            'depleted' => $deposit['depleted'],
            'depleted_at' => $deposit['depleted_at'],
            'mined_again_at' => $deposit['mined_again_at'],
            'marked_at' => $deposit['marked_at'],
            'source_updated_at' => $deposit['source_updated_at'],
            'received_at' => $receivedAt,
            'payload_snapshot' => $deposit['payload_snapshot'],
            'removed_at' => null,
        ];
        $existing = $this->connection->selectQuery()
            ->select(['id'])
            ->from('deposits')
            ->where([
                'account_id' => $accountId,
                'plugin_deposit_id' => $deposit['plugin_deposit_id'],
                'deposit_type' => 'source',
            ])
            ->execute()
            ->fetch('assoc');

        if ($existing === false) {
            $values['created_at'] = $receivedAt;
            $this->connection->insert('deposits', $values);

            return;
        }

        $this->connection->update('deposits', $values, ['id' => $existing['id']]);
    }

    /**
     * @param array<string, mixed> $deposit Normalized deposit.
     * @param string $receivedAt Server receipt time.
     * @return int
     */
    private function storeBody(array $deposit, string $receivedAt): int
    {
        $conditions = $this->bodyIdentityConditions($deposit);
        $existing = $this->connection->selectQuery()
            ->select(['id'])
            ->from('bodies')
            ->where($conditions)
            ->execute()
            ->fetch('assoc');

        $values = [
            'system_address' => $deposit['system_address'],
            'system_name' => $deposit['system_name'],
            'body_id' => $deposit['body_id'],
            'name' => $deposit['body_name'],
            'updated_at' => $receivedAt,
        ];
        if ($existing !== false) {
            $this->connection->update('bodies', $values, ['id' => $existing['id']]);

            return (int)$existing['id'];
        }

        $values['created_at'] = $receivedAt;
        $statement = $this->connection->insert('bodies', $values);

        return (int)$statement->lastInsertId('bodies', 'id');
    }

    /**
     * @param array<string, mixed> $deposit Normalized deposit.
     * @return array<string, mixed>
     */
    private function bodyIdentityConditions(array $deposit): array
    {
        $systemAddress = $deposit['system_address'];
        $bodyId = $deposit['body_id'];

        if ($systemAddress !== null && $bodyId !== null) {
            return [
                'system_address' => $systemAddress,
                'body_id' => $bodyId,
            ];
        }

        if ($systemAddress !== null) {
            return [
                'system_address' => $systemAddress,
                'body_id' => null,
                'name' => $deposit['body_name'],
            ];
        }

        return [
            'system_address' => null,
            'system_name' => $deposit['system_name'],
            'body_id' => $bodyId,
            'name' => $deposit['body_name'],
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
}
