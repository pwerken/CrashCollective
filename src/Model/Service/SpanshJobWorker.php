<?php
declare(strict_types=1);

namespace App\Model\Service;

use App\Model\Entity\PendingSourceDeposit;
use App\Model\Integration\SpanshBodyMetadataExtractor;
use App\Model\Integration\SpanshProvider;
use App\Model\Integration\SpanshSystemIdentityExtractor;
use App\Model\Table\AccountsTable;
use App\Model\Table\BodiesTable;
use App\Model\Table\PendingSourceDepositsTable;
use Cake\ORM\TableRegistry;
use RuntimeException;
use Throwable;
use UnexpectedValueException;

final class SpanshJobWorker
{
    private AccountsTable $accounts;

    private BodiesTable $bodies;

    private PendingSourceDepositsTable $pending;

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
        $this->accounts = $accounts;
        $this->bodies = $bodies;
        $this->pending = $pending;
    }

    /**
     * @return bool
     */
    public function isEnabled(): bool
    {
        return $this->provider->isEnabled();
    }

    /**
     * @param array<string, mixed> $payload Job payload.
     * @return void
     */
    public function bodyMetadata(array $payload): void
    {
        $this->requireEnabled();
        $systemAddress = $this->integer($payload, 'system_address');
        $bodyId = $this->integer($payload, 'body_id');
        /** @var \App\Model\Entity\Body|null $body */
        $body = $this->bodies->find()
            ->where([
                'system_address' => $systemAddress,
                'body_id' => $bodyId,
            ])
            ->first();
        if ($body === null) {
            throw new UnexpectedValueException(
                'The body for this Spansh lookup no longer exists.',
            );
        }
        $metadata = (new SpanshBodyMetadataExtractor())->extract(
            $this->provider->systemByAddress($systemAddress),
            $systemAddress,
            $bodyId,
            (string)$body->body,
        );
        if ($metadata === null) {
            throw new UnexpectedValueException(
                'Spansh did not return complete body metadata.',
            );
        }
        $this->bodies->storeSpanshMetadata($body, $metadata);
    }

    /**
     * @param array<string, mixed> $payload Job payload.
     * @return void
     */
    public function pendingIdentity(array $payload): void
    {
        $this->requireEnabled();
        $pendingId = $this->integer(
            $payload,
            'pending_source_deposit_id',
        );
        /** @var \App\Model\Entity\PendingSourceDeposit|null $pending */
        $pending = $this->pending->find()
            ->where(['id' => $pendingId])
            ->first();
        if ($pending === null || $pending->status !== 'pending') {
            return;
        }

        try {
            $this->resolvePendingIdentity($pending);
        } catch (Throwable $exception) {
            $this->pending->patchEntity($pending, [
                'status' => 'failed',
                'last_error' => $this->failureMessage($exception),
                'resolution_attempts' =>
                    (int)$pending->resolution_attempts + 1,
            ]);
            $this->pending->saveOrFail($pending);

            throw $exception;
        }
    }

    /**
     * @param \App\Model\Entity\PendingSourceDeposit $pending Pending upload.
     * @return void
     */
    private function resolvePendingIdentity(
        PendingSourceDeposit $pending,
    ): void {
        $systemAddress = $pending->system_address === null
            ? null
            : (int)$pending->system_address;
        $dump = $systemAddress === null
            ? $this->provider->systemByName((string)$pending->system_name)
            : $this->provider->systemByAddress($systemAddress);
        $identity = (new SpanshSystemIdentityExtractor())->extract(
            $dump,
            $systemAddress,
            (string)$pending->body_name,
        );
        if ($identity === null) {
            throw new UnexpectedValueException(
                'Spansh did not resolve the pending bookmark identity.',
            );
        }
        if (
            $pending->body_id !== null
            && (int)$pending->body_id !== $identity->bodyId
        ) {
            throw new UnexpectedValueException(
                'Spansh returned a different body identity.',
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
        $deposit['system_address'] = $identity->systemAddress;
        $deposit['body_id'] = $identity->bodyId;
        $deposit['planet_radius'] = $identity->radius;
        /** @var \App\Model\Entity\Account $account */
        $account = $this->accounts->get((int)$pending->account_id);
        (new RhinoSpotterUploadService())->upload($account, [$deposit]);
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
     * @param string $field Integer field.
     * @return int
     */
    private function integer(array $payload, string $field): int
    {
        $value = $payload[$field] ?? null;
        if (!is_int($value) || $value <= 0) {
            throw new UnexpectedValueException(
                sprintf('The queue job field %s is invalid.', $field),
            );
        }

        return $value;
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
