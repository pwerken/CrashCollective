<?php
declare(strict_types=1);

namespace App\Model\Service;

use App\Model\Entity\Deposit;
use Cake\ORM\TableRegistry;
use DateTimeInterface;

/**
 * Resolves source and crash bookmarks visible through crash membership.
 *
 * The service owns overlap handling, access removals, and required re-upserts.
 * General browser filtering remains in the browsing boundary.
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
            ->contain(['Bodies'])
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
            $body = $bodies->get((int)$copy->body_record_id);
        }

        return [
            'id' => (int)$copy->id,
            'system_address' => $body->system_address,
            'system' => $body->system,
            'body_id' => $body->body_id,
            'body' => $body->body,
            'location' => (int)$copy->location,
            'spotted_by' => $copy->commander,
            'latitude' => $copy->latitude,
            'longitude' => $copy->longitude,
            'heading' => $copy->heading,
            'planet_radius' => $copy->planet_radius,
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
