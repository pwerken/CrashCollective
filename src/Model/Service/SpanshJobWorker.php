<?php
declare(strict_types=1);

namespace App\Model\Service;

use App\Model\Entity\PendingSourceDeposit;
use App\Model\Entity\System;
use App\Model\Exception\PendingUploadConflictException;
use App\Model\Integration\SpanshProvider;
use App\Model\Table\AccountsTable;
use App\Model\Table\BodiesTable;
use App\Model\Table\PendingSourceDepositsTable;
use App\Model\Table\SystemsTable;
use Cake\Chronos\Chronos;
use Cake\ORM\TableRegistry;
use DateTimeInterface;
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
     * @param int $jobId Queue job ID.
     * @return bool True when every matching pending upload has complete Spansh data.
     */
    public function resolveSystem(array $payload, int $jobId = 0): bool
    {
        $this->requireEnabled();
        $systemAddress = $this->optionalInteger(
            $payload,
            'system_address',
        );
        $systemName = $this->string($payload, 'system_name');
        $pendingId = $this->optionalInteger($payload, 'pending_id');
        $version = $this->optionalInteger($payload, 'version');
        if (
            ($pendingId === null) !== ($version === null)
        ) {
            throw new UnexpectedValueException(
                'The queue job pending identity is incomplete.',
            );
        }
        if ($pendingId === null) {
            $system = $systemAddress === null
                ? $this->provider->systemByName($systemName)
                : $this->provider->systemByAddress($systemAddress);
            if ($system === null) {
                throw new UnexpectedValueException(
                    'Spansh did not return complete system data.',
                );
            }
            $this->storeSystem($system);

            return true;
        }

        try {
            $claimed = $this->claimPendingUploads(
                $pendingId,
                $version,
                $jobId,
            );
            if ($claimed !== 1) {
                return true;
            }
            $pending = $this->pending->find()
                ->where([
                    'id' => $pendingId,
                    'version' => $version,
                    'status' => 'pending',
                    'processing_job_id' => $jobId,
                ])
                ->first();
            if ($pending instanceof PendingSourceDeposit) {
                $localSystem = $this->localSystem($pending);
                if ($localSystem !== null) {
                    return $this->processPendingUpload(
                        $pending,
                        $localSystem,
                        $jobId,
                    );
                }
            }
            $system = $systemAddress === null
                ? $this->provider->systemByName($systemName)
                : $this->provider->systemByAddress($systemAddress);
            if ($system === null) {
                throw new UnexpectedValueException(
                    'Spansh did not return complete system data.',
                );
            }
            $this->storeSystem($system);
            $this->claimPendingUploads(
                $pendingId,
                $version,
                $jobId,
            );

            return $this->processPendingUploads($system, $jobId);
        } catch (Throwable $exception) {
            $this->failMatchingPending(
                $pendingId,
                $version,
                $jobId,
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
        int $jobId,
    ): bool {
        $complete = true;
        $pendingUploads = $this->pending->find()
            ->where([
                'status' => 'pending',
                'processing_job_id' => $jobId,
                'AND' => [
                    'OR' => [
                        ['system_address' => $system->system_address],
                        [
                            'system_address IS' => null,
                            'system_name' => $system->name,
                        ],
                    ],
                ],
            ])
            ->all();
        foreach ($pendingUploads as $pending) {
            if (!$this->processPendingUpload($pending, $system, $jobId)) {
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
        int $jobId,
    ): bool {
        try {
            /** @var \App\Model\Entity\PendingSourceDeposit|null $current */
            $current = $this->pending->find()
                ->where(['id' => $pending->id])
                ->first();
            if ($current === null) {
                return true;
            }
            if ((int)$current->processing_job_id !== $jobId) {
                return false;
            }
            if ((int)$current->version !== (int)$pending->version) {
                return false;
            }
            if (!$this->pendingMatchesSystem($current, $system)) {
                return false;
            }
            $pending = $current;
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
            (new RhinoSpotterUploadService())->upload(
                $account,
                [$deposit],
                $pending,
                $jobId,
            );
            /** @var \App\Model\Entity\PendingSourceDeposit|null $current */
            $current = $this->pending->find()
                ->where(['id' => $pending->id])
                ->first();
            if ($current !== null) {
                if ((int)$current->processing_job_id !== $jobId) {
                    return false;
                }
                if (!$this->pendingMatchesSystem($current, $system)) {
                    return false;
                }
                if (!$this->samePendingVersion($current, $pending)) {
                    return $this->processPendingUpload(
                        $current,
                        $system,
                        $jobId,
                    );
                }

                return false;
            }

            return $body->hasCompleteSpanshData();
        } catch (PendingUploadConflictException) {
            /** @var \App\Model\Entity\PendingSourceDeposit|null $current */
            $current = $this->pending->find()
                ->where(['id' => $pending->id])
                ->first();
            if (
                $current === null
                || (int)$current->processing_job_id !== $jobId
                || !$this->pendingMatchesSystem($current, $system)
            ) {
                return false;
            }

            return $this->processPendingUpload(
                $current,
                $system,
                $jobId,
            );
        } catch (Throwable $exception) {
            $values = [
                'status' => 'failed',
                'processing_job_id' => null,
                'claimed_at' => null,
                'last_error' => $this->failureMessage($exception),
                'resolution_attempts' =>
                    (int)$pending->resolution_attempts + 1,
            ];
            $this->pending->updateAll($values, [
                'id' => $pending->id,
                'status' => 'pending',
                'processing_job_id' => $jobId,
                'version' => (int)$pending->version,
            ]);

            return false;
        }
    }

    /**
     * Check whether a pending upload belongs to the fetched system.
     *
     * @param \App\Model\Entity\PendingSourceDeposit $pending Pending upload.
     * @param \App\Model\Entity\System $system Fetched system.
     * @return bool
     */
    private function pendingMatchesSystem(
        PendingSourceDeposit $pending,
        System $system,
    ): bool {
        if ($pending->system_address !== null) {
            return (int)$pending->system_address ===
                (int)$system->system_address;
        }

        return $pending->system_name === $system->name;
    }

    /**
     * Claim pending uploads for the current system job.
     *
     * @param int|null $systemAddress System address when known.
     * @param string $systemName System name.
     * @param int $jobId Queue job ID.
     * @return void
     */
    private function claimPendingUploads(
        int $pendingId,
        int $version,
        int $jobId,
    ): int {
        return $this->pending->updateAll([
            'processing_job_id' => $jobId,
            'claimed_at' => Chronos::now(),
        ], [
            'id' => $pendingId,
            'version' => $version,
            'status' => 'pending',
            'OR' => [
                ['processing_job_id IS' => null],
                ['processing_job_id' => $jobId],
            ],
        ]);
    }

    /**
     * Resolve a pending upload from persisted system and body data.
     *
     * @param \App\Model\Entity\PendingSourceDeposit $pending Pending upload.
     * @return \App\Model\Entity\System|null
     */
    private function localSystem(PendingSourceDeposit $pending): ?System
    {
        $query = $this->systems->find()->contain(['Bodies']);
        if ($pending->system_address !== null) {
            $query->where([
                'Systems.system_address' => $pending->system_address,
            ]);
        } else {
            $query->where(['Systems.name' => $pending->system_name]);
        }
        /** @var \App\Model\Entity\System|null $system */
        $system = $query->first();
        if ($system === null) {
            return null;
        }
        foreach ($system->bodies as $body) {
            if (
                $body->body === $pending->body_name
                && (
                    $pending->body_id === null
                    || (int)$pending->body_id === (int)$body->body_id
                )
                && (float)$body->radius > 0
            ) {
                return $system;
            }
        }

        return null;
    }

    /**
     * Check whether two snapshots represent the same pending upload version.
     *
     * @param \App\Model\Entity\PendingSourceDeposit $left First snapshot.
     * @param \App\Model\Entity\PendingSourceDeposit $right Second snapshot.
     * @return bool
     */
    private function samePendingVersion(
        PendingSourceDeposit $left,
        PendingSourceDeposit $right,
    ): bool {
        return $left->payload_snapshot === $right->payload_snapshot
            && $left->updated_at?->format(DateTimeInterface::ATOM)
                === $right->updated_at?->format(DateTimeInterface::ATOM)
            && $left->received_at->format(DateTimeInterface::ATOM)
                === $right->received_at->format(DateTimeInterface::ATOM);
    }

    /**
     * Mark all pending rows selected by one failed system task.
     *
     * @param int|null $systemAddress Known system address.
     * @param string $systemName Known system name.
     * @param int $jobId Queue job ID.
     * @param string $message Failure reason.
     * @return void
     */
    private function failMatchingPending(
        int $pendingId,
        int $version,
        int $jobId,
        string $message,
    ): void {
        $conditions = [
            'id' => $pendingId,
            'version' => $version,
            'status' => 'pending',
            'processing_job_id' => $jobId,
        ];
        $pendingUploads = $this->pending->find()
            ->where($conditions)
            ->all();
        foreach ($pendingUploads as $pending) {
            $this->pending->updateAll([
                'status' => 'failed',
                'processing_job_id' => null,
                'claimed_at' => null,
                'last_error' => $message,
                'resolution_attempts' =>
                    (int)$pending->resolution_attempts + 1,
            ], [
                'id' => $pending->id,
                'status' => 'pending',
                'processing_job_id' => $jobId,
            ]);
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
