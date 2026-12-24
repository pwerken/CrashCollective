<?php
declare(strict_types=1);

namespace App\Model\Service;

use App\Model\Entity\PendingSourceDeposit;
use App\Model\Entity\System;
use App\Model\Integration\SpanshProvider;
use App\Model\Table\AccountsTable;
use App\Model\Table\BodiesTable;
use App\Model\Table\PendingSourceDepositsTable;
use App\Model\Table\SystemsTable;
use Cake\Chronos\Chronos;
use Cake\ORM\TableRegistry;
use RuntimeException;
use Throwable;
use UnexpectedValueException;

final class SpanshJobWorker
{
    private AccountsTable $accounts;

    private BodiesTable $bodies;

    private PendingSourceDepositsTable $pending;

    private SystemsTable $systems;

    /**
     * @param \App\Model\Integration\SpanshProvider $provider Spansh provider.
     */
    public function __construct(private SpanshProvider $provider)
    {
        $locator = TableRegistry::getTableLocator();
        /** @var \App\Model\Table\AccountsTable $accounts */
        $accounts = $locator->get('Accounts');
        /** @var \App\Model\Table\BodiesTable $bodies */
        $bodies = $locator->get('Bodies');
        /** @var \App\Model\Table\PendingSourceDepositsTable $pending */
        $pending = $locator->get('PendingSourceDeposits');
        /** @var \App\Model\Table\SystemsTable $systems */
        $systems = $locator->get('Systems');
        $this->accounts = $accounts;
        $this->bodies = $bodies;
        $this->pending = $pending;
        $this->systems = $systems;
    }

    /**
     * @return bool
     */
    public function isEnabled(): bool
    {
        return $this->provider->isEnabled();
    }

    /**
     * Resolve one system and all pending uploads that need it.
     *
     * @param array<string, mixed> $payload System job payload.
     * @return bool True when every matching pending upload has complete Spansh data.
     */
    public function resolveSystem(array $payload): bool
    {
        $this->requireEnabled();
        $systemAddress = $this->optionalInteger(
            $payload,
            'system_address',
        );
        $systemName = $this->string($payload, 'system_name');

        try {
            $system = $systemAddress === null
                ? $this->provider->systemByName($systemName)
                : $this->provider->systemByAddress($systemAddress);
            if ($system === null) {
                throw new UnexpectedValueException(
                    'Spansh did not return complete system data.',
                );
            }
            $this->storeSystem($system);

            return $this->processPendingUploads($system);
        } catch (Throwable $exception) {
            $this->failMatchingPending(
                $systemAddress,
                $systemName,
                $this->failureMessage($exception),
            );

            throw $exception;
        }
    }

    /**
     * Store the system and every complete landable body from the dump.
     *
     * @param \App\Model\Entity\System $system Spansh system.
     * @return void
     */
    private function storeSystem(System $system): void
    {
        $this->bodies->getConnection()->transactional(
            function () use ($system): void {
                $storedSystem = $this->systems->findOrCreateIdentity(
                    (int)$system->system_address,
                    (string)$system->name,
                );
                $this->systems->patchEntity($storedSystem, [
                    'coordinate_x' => $system->coordinate_x,
                    'coordinate_y' => $system->coordinate_y,
                    'coordinate_z' => $system->coordinate_z,
                    'spansh_checked_at' => Chronos::now(),
                ]);
                $this->systems->saveOrFail($storedSystem);
                foreach ($system->bodies as $body) {
                    $this->bodies->storeSpanshBody($body);
                }
            },
        );
    }

    /**
     * Process every pending upload resolved by the stored system.
     *
     * @param \App\Model\Entity\System $system Spansh system.
     * @return bool True when every pending upload resolved completely.
     */
    private function processPendingUploads(
        System $system,
    ): bool {
        $complete = true;
        $pendingUploads = $this->pending->find()
            ->where([
                'status' => 'pending',
                'OR' => [
                    ['system_address' => $system->system_address],
                    [
                        'system_address IS' => null,
                        'system_name' => $system->name,
                    ],
                ],
            ])
            ->all();
        foreach ($pendingUploads as $pending) {
            if (!$this->processPendingUpload($pending, $system)) {
                $complete = false;
            }
        }

        return $complete;
    }

    /**
     * @param \App\Model\Entity\PendingSourceDeposit $pending Pending upload.
     * @param \App\Model\Entity\System $system Spansh system.
     * @return bool True when the body identity and scouting data are complete.
     */
    private function processPendingUpload(
        PendingSourceDeposit $pending,
        System $system,
    ): bool {
        try {
            $body = null;
            foreach ($system->bodies as $candidate) {
                if (
                    $candidate->body === $pending->body_name
                    && (
                        $pending->body_id === null
                        || (int)$pending->body_id === $candidate->body_id
                    )
                ) {
                    $body = $candidate;
                    break;
                }
            }
            if ($body === null) {
                throw new UnexpectedValueException(
                    'Spansh did not resolve the pending bookmark body.',
                );
            }
            $deposit = json_decode(
                (string)$pending->payload_snapshot,
                true,
                512,
                JSON_THROW_ON_ERROR,
            );
            if (!is_array($deposit)) {
                throw new UnexpectedValueException(
                    'The pending bookmark payload is invalid.',
                );
            }
            $deposit['system_address'] = $system->system_address;
            $deposit['body_id'] = $body->body_id;
            $deposit['planet_radius'] = $body->radius;
            /** @var \App\Model\Entity\Account $account */
            $account = $this->accounts->get((int)$pending->account_id);
            (new RhinoSpotterUploadService())->upload($account, [$deposit]);
            /** @var \App\Model\Entity\PendingSourceDeposit|null $current */
            $current = $this->pending->find()
                ->where(['id' => $pending->id])
                ->first();
            if ($current !== null) {
                if (
                    $current->payload_snapshot !==
                    $pending->payload_snapshot
                ) {
                    return $this->processPendingUpload($current, $system);
                }

                return false;
            }

            return $body->hasCompleteSpanshData();
        } catch (Throwable $exception) {
            $values = [
                'status' => 'failed',
                'last_error' => $this->failureMessage($exception),
                'resolution_attempts' =>
                    (int)$pending->resolution_attempts + 1,
            ];
            $this->pending->updateAll($values, [
                'id' => $pending->id,
                'status' => 'pending',
                'payload_snapshot' => $pending->payload_snapshot,
            ]);

            return false;
        }
    }

    /**
     * Mark all pending rows selected by one failed system task.
     *
     * @param int|null $systemAddress Known system address.
     * @param string $systemName Known system name.
     * @param string $message Failure reason.
     * @return void
     */
    private function failMatchingPending(
        ?int $systemAddress,
        string $systemName,
        string $message,
    ): void {
        $conditions = ['status' => 'pending'];
        if ($systemAddress === null) {
            $conditions['system_name'] = $systemName;
        } else {
            $conditions['OR'] = [
                ['system_address' => $systemAddress],
                [
                    'system_address IS' => null,
                    'system_name' => $systemName,
                ],
            ];
        }
        $pendingUploads = $this->pending->find()
            ->where($conditions)
            ->all();
        foreach ($pendingUploads as $pending) {
            $this->pending->patchEntity($pending, [
                'status' => 'failed',
                'last_error' => $message,
                'resolution_attempts' =>
                    (int)$pending->resolution_attempts + 1,
            ]);
            $this->pending->saveOrFail($pending);
        }
    }

    /**
     * Ensure the provider has configured endpoints.
     *
     * @return void
     */
    private function requireEnabled(): void
    {
        if (!$this->provider->isEnabled()) {
            throw new RuntimeException(
                'The Spansh integration is not configured.',
            );
        }
    }

    /**
     * @param array<string, mixed> $payload Job payload.
     * @param string $field Optional integer field.
     * @return int|null
     */
    private function optionalInteger(
        array $payload,
        string $field,
    ): ?int {
        if (!array_key_exists($field, $payload)) {
            return null;
        }
        $value = $payload[$field];
        if (!is_int($value) || $value <= 0) {
            throw new UnexpectedValueException(
                sprintf('The queue job field %s is invalid.', $field),
            );
        }

        return $value;
    }

    /**
     * @param array<string, mixed> $payload Job payload.
     * @param string $field String field.
     * @return string
     */
    private function string(array $payload, string $field): string
    {
        $value = $payload[$field] ?? null;
        if (!is_string($value) || trim($value) === '') {
            throw new UnexpectedValueException(
                sprintf('The queue job field %s is invalid.', $field),
            );
        }

        return trim($value);
    }

    /**
     * @param \Throwable $exception Processing failure.
     * @return string
     */
    private function failureMessage(Throwable $exception): string
    {
        $message = trim($exception->getMessage());

        return $message === ''
            ? 'The Spansh job failed.'
            : $message;
    }
}
