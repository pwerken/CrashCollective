<?php
declare(strict_types=1);

namespace App\Synchronization;

use App\Model\Table\BodiesTable;
use App\Model\Table\DepositsTable;
use Cake\Chronos\Chronos;
use DateMalformedStringException;

class RhinoSpotterUploadService
{
    /**
     * @param \App\Model\Table\BodiesTable $bodies Bodies model.
     * @param \App\Model\Table\DepositsTable $deposits Deposits model.
     */
    public function __construct(
        private BodiesTable $bodies,
        private DepositsTable $deposits,
    ) {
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
        $this->deposits->getConnection()->transactional(
            function () use ($accountId, $normalized, $receivedAt): void {
                foreach ($normalized as $deposit) {
                    $body = $this->bodies->storeUploadIdentity($deposit, $receivedAt);
                    $this->deposits->upsertSource(
                        $accountId,
                        $body,
                        $deposit,
                        $receivedAt,
                    );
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
