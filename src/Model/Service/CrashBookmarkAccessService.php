<?php
declare(strict_types=1);

namespace App\Model\Service;

use App\Model\Entity\Deposit;
use Cake\ORM\TableRegistry;
use DateTimeInterface;
use JsonException;
use LogicException;

/**
 * Resolves source and crash bookmarks visible through crash membership.
 *
 * The service owns feed publication and reconciliation after access changes.
 * Bookmark visibility queries remain in the browsing boundary.
 */
final class CrashBookmarkAccessService
{
    /**
     * Publish one crash copy to each current member feed.
     *
     * @param \App\Model\Entity\Deposit $copy Crash deposit.
     * @return void
     */
    public function publishCrashCopy(Deposit $copy): void
    {
        if ($copy->deposit_type !== 'crash' || $copy->crash_id === null) {
            return;
        }
        /** @var \App\Model\Table\CrashMembershipsTable $memberships */
        $memberships = TableRegistry::getTableLocator()->get('CrashMemberships');
        /** @var \App\Model\Table\PluginFeedEventsTable $feedEvents */
        $feedEvents = TableRegistry::getTableLocator()->get('PluginFeedEvents');
        $payload = $this->downloadPayload($copy);
        $rows = $memberships->find()
            ->select(['account_id'])
            ->where(['crash_id' => $copy->crash_id])
            ->all();
        foreach ($rows as $membership) {
            $feedEvents->upsert(
                (int)$membership->account_id,
                (int)$copy->id,
                $payload,
            );
        }
    }

    /**
     * Publish all current crash copies to one new member.
     *
     * @param int $accountId Member account ID.
     * @param int $crashId Crash ID.
     * @return void
     */
    public function publishCrashCopiesForMember(
        int $accountId,
        int $crashId,
    ): void {
        /** @var \App\Model\Table\DepositsTable $deposits */
        $deposits = TableRegistry::getTableLocator()->get('Deposits');
        /** @var \App\Model\Table\PluginFeedEventsTable $feedEvents */
        $feedEvents = TableRegistry::getTableLocator()->get('PluginFeedEvents');
        $copies = $deposits->find()
            ->contain(['Bodies' => ['Systems']])
            ->where([
                'Deposits.deposit_type' => 'crash',
                'Deposits.crash_id' => $crashId,
            ])
            ->orderBy(['Deposits.id' => 'ASC'])
            ->all();
        foreach ($copies as $copy) {
            $feedEvents->upsert(
                $accountId,
                (int)$copy->id,
                $this->downloadPayload($copy),
            );
        }
    }

    /**
     * Reconcile one account feed after access changes.
     *
     * Inaccessible IDs are tombstoned first. Every still-accessible row is
     * then upserted so RhinoSpotter can restore a locally merged bookmark.
     *
     * @param int $accountId Member account ID.
     * @return void
     */
    public function reconcileAccount(int $accountId): void
    {
        /** @var \App\Model\Table\DepositsTable $deposits */
        $deposits = TableRegistry::getTableLocator()->get('Deposits');
        /** @var \App\Model\Table\PluginFeedEventsTable $feedEvents */
        $feedEvents = TableRegistry::getTableLocator()->get('PluginFeedEvents');
        $accessible = $deposits->find(
            'browser',
            account_id: $accountId,
        )->contain([
            'Bodies' => ['Systems'],
        ])->orderBy(['Deposits.id' => 'ASC'])->all()->toList();
        $accessibleIds = array_fill_keys(
            array_map(
                static fn(Deposit $deposit): int => (int)$deposit->id,
                $accessible,
            ),
            true,
        );
        $events = $feedEvents->find()
            ->select(['deposit_id', 'change_type'])
            ->where([
                'account_id' => $accountId,
                'change_type' => 'upsert',
            ])
            ->orderBy(['revision' => 'ASC'])
            ->all();
        foreach ($events as $event) {
            if (!isset($accessibleIds[(int)$event->deposit_id])) {
                $feedEvents->deleted(
                    $accountId,
                    (int)$event->deposit_id,
                );
            }
        }
        foreach ($accessible as $deposit) {
            $feedEvents->upsert(
                $accountId,
                (int)$deposit->id,
                $this->downloadPayload($deposit),
            );
        }
    }

    /**
     * Build the RhinoSpotter download shape for a crash copy.
     *
     * @param \App\Model\Entity\Deposit $copy Crash deposit.
     * @return array<string, mixed>
     */
    private function downloadPayload(Deposit $copy): array
    {
        $body = $copy->get('body');
        if ($body === null) {
            /** @var \App\Model\Table\BodiesTable $bodies */
            $bodies = TableRegistry::getTableLocator()->get('Bodies');
            $body = $bodies->get(
                (int)$copy->body_record_id,
                contain: ['Systems'],
            );
        }
        $system = $body->get('system_record');
        if ($system === null) {
            throw new LogicException('The downloaded bookmark has no system.');
        }

        if ($copy->deposit_type === 'source') {
            if ($copy->payload_snapshot === null) {
                return $this->typedPayload($copy, $body);
            }
            try {
                $payload = json_decode(
                    (string)$copy->payload_snapshot,
                    true,
                    flags: JSON_THROW_ON_ERROR,
                );
            } catch (JsonException $exception) {
                throw new LogicException(
                    'A source deposit payload is invalid.',
                    previous: $exception,
                );
            }
            if (!is_array($payload)) {
                throw new LogicException('A source deposit payload is not an object.');
            }
            $payload['id'] = (int)$copy->id;
            $payload['spotted_by'] = $copy->commander;

            return $payload;
        }

        return $this->typedPayload($copy, $body);
    }

    /**
     * @param \App\Model\Entity\Deposit $copy Stored deposit.
     * @param mixed $body Associated body.
     * @return array<string, mixed>
     */
    private function typedPayload(Deposit $copy, mixed $body): array
    {
        $system = $body->get('system_record');
        if ($system === null) {
            throw new LogicException('The downloaded bookmark has no system.');
        }

        return [
            'id' => (int)$copy->id,
            'system_address' => $system->system_address,
            'system' => $system->name,
            'body_id' => $body->body_id,
            'body' => $body->body,
            'location' => (int)$copy->location,
            'spotted_by' => $copy->commander,
            'latitude' => $copy->latitude,
            'longitude' => $copy->longitude,
            'heading' => $copy->heading,
            'planet_radius' => $body->radius,
            'material' => $copy->material,
            'rigs' => $copy->rigs,
            'amount' => $copy->amount,
            'density' => $copy->density,
            'terrain' => $copy->terrain,
            'depleted' => $copy->depleted,
            'depleted_at' => $copy->depleted_at?->format(
                DateTimeInterface::ATOM,
            ),
            'mined_again_at' => $copy->mined_again_at?->format(
                DateTimeInterface::ATOM,
            ),
            'marked_at' => $copy->marked_at?->format(DateTimeInterface::ATOM),
            'updated_at' => $copy->updated_at?->format(
                DateTimeInterface::ATOM,
            ),
        ];
    }
}
