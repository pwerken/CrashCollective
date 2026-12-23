<?php
declare(strict_types=1);

namespace App\Model\Service;

use App\Model\Entity\Account;
use App\Model\Entity\Deposit;
use Cake\ORM\TableRegistry;

/**
 * Synchronizes source deposits into each crash collection the owner joined.
 *
 * The synchronizer owns copy creation, copy update ordering, and feed
 * publication for one affected crash. Matching is delegated to the matcher.
 * Membership management stays outside this class.
 */
final class CrashBookmarkSynchronizer
{
    /**
     * Backfill all current membership contributions after schema changes.
     *
     * @return int Number of synchronized crash copies.
     */
    public function synchronizeAllMemberships(): int
    {
        /** @var \App\Model\Table\CrashMembershipsTable $memberships */
        $memberships = TableRegistry::getTableLocator()->get('CrashMemberships');
        /** @var \App\Model\Table\AccountsTable $accounts */
        $accounts = TableRegistry::getTableLocator()->get('Accounts');
        $rows = $memberships->find()
            ->select(['crash_id', 'account_id'])
            ->orderBy(['crash_id' => 'ASC', 'account_id' => 'ASC'])
            ->all();
        $count = 0;
        foreach ($rows as $membership) {
            $account = $accounts->get((int)$membership->account_id);
            $count += count($this->synchronizeAccountCrash(
                $account,
                (int)$membership->crash_id,
            ));
        }

        return $count;
    }

    /**
     * Apply one accepted source state to all eligible crash collections.
     *
     * @param \App\Model\Entity\Account $account Source owner.
     * @param \App\Model\Entity\Deposit $source Source deposit.
     * @return list<\App\Model\Entity\Deposit>
     */
    public function synchronizeSource(Account $account, Deposit $source): array
    {
        /** @var \App\Model\Table\CrashMembershipsTable $memberships */
        $memberships = TableRegistry::getTableLocator()->get('CrashMemberships');
        $rows = $memberships->find()
            ->select(['crash_id'])
            ->where(['account_id' => $account->id])
            ->orderBy(['crash_id' => 'ASC'])
            ->all();
        $copies = [];
        foreach ($rows as $membership) {
            $copies[] = $this->synchronizeEligibleSource(
                $source,
                (int)$membership->crash_id,
            );
        }

        return $copies;
    }

    /**
     * Apply all current source rows for one account and crash.
     *
     * @param \App\Model\Entity\Account $account Source owner.
     * @param int $crashId Crash ID.
     * @return list<\App\Model\Entity\Deposit>
     */
    public function synchronizeAccountCrash(
        Account $account,
        int $crashId,
    ): array {
        /** @var \App\Model\Table\DepositsTable $deposits */
        $deposits = TableRegistry::getTableLocator()->get('Deposits');
        $copies = [];
        foreach ($deposits->findActiveSourcesForAccount((int)$account->id) as $source) {
            $copies[] = $this->synchronizeEligibleSource($source, $crashId);
        }

        return $copies;
    }

    /**
     * @param \App\Model\Entity\Deposit $source Source deposit.
     * @param int $crashId Crash ID.
     * @return \App\Model\Entity\Deposit
     */
    private function synchronizeEligibleSource(
        Deposit $source,
        int $crashId,
    ): Deposit {
        /** @var \App\Model\Table\DepositsTable $deposits */
        $deposits = TableRegistry::getTableLocator()->get('Deposits');
        /** @var \App\Model\Table\BodiesTable $bodies */
        $bodies = TableRegistry::getTableLocator()->get('Bodies');
        $body = $bodies->get((int)$source->body_record_id);
        $candidates = $deposits->find()
            ->where([
                'deposit_type' => 'crash',
                'crash_id' => $crashId,
                'body_record_id' => $source->body_record_id,
            ])
            ->orderBy(['id' => 'ASC'])
            ->all()
            ->toList();
        $copy = (new RhinoSpotterBookmarkMatcher())->match(
            $source,
            $candidates,
            (float)$body->radius,
        );
        if ($copy !== null) {
            if ($this->isOlderOrEqual($source, $copy)) {
                $this->saveShare($source, $crashId, $copy);

                return $copy;
            }
        } else {
            $copy = $deposits->newEntity([
                'deposit_type' => 'crash',
                'crash_id' => $crashId,
            ]);
        }

        $values = [
            'deposit_type' => 'crash',
            'account_id' => null,
            'crash_id' => $crashId,
            'plugin_deposit_id' => null,
            'body_record_id' => $source->body_record_id,
            'location' => $source->location,
            'latitude' => $source->latitude,
            'longitude' => $source->longitude,
            'heading' => $source->heading,
            'material' => $source->material,
            'rigs' => $source->rigs,
            'amount' => $source->amount,
            'density' => $source->density,
            'terrain' => $source->terrain,
            'depleted' => $source->depleted,
            'depleted_at' => $source->depleted_at,
            'mined_again_at' => $source->mined_again_at,
            'marked_at' => $source->marked_at,
            'updated_at' => $source->updated_at,
            'received_at' => $source->received_at,
            'payload_snapshot' => null,
            'commander' => $source->commander,
        ];
        $deposits->patchEntity($copy, $values);
        $saved = $deposits->saveOrFail($copy);
        $this->saveShare($source, $crashId, $saved);
        (new CrashBookmarkAccessService())->publishCrashCopy($saved);

        return $saved;
    }

    /**
     * @param \App\Model\Entity\Deposit $source Source state.
     * @param \App\Model\Entity\Deposit $copy Existing crash copy.
     * @return bool
     */
    private function isOlderOrEqual(Deposit $source, Deposit $copy): bool
    {
        if ($source->updated_at !== null || $copy->updated_at !== null) {
            if ($source->updated_at === null) {
                return true;
            }
            if ($copy->updated_at !== null) {
                $comparison = $source->updated_at <=> $copy->updated_at;
                if ($comparison !== 0) {
                    return $comparison < 0;
                }
            }
        }

        return $source->received_at <= $copy->received_at;
    }

    /**
     * @param \App\Model\Entity\Deposit $source Source deposit.
     * @param int $crashId Crash ID.
     * @param \App\Model\Entity\Deposit $copy Crash deposit.
     * @return void
     */
    private function saveShare(
        Deposit $source,
        int $crashId,
        Deposit $copy,
    ): void {
        /** @var \App\Model\Table\CrashDepositSharesTable $shares */
        $shares = TableRegistry::getTableLocator()->get('CrashDepositShares');
        /** @var \App\Model\Entity\CrashDepositShare|null $share */
        $share = $shares->find()
            ->where([
                'source_deposit_id' => $source->id,
                'crash_id' => $crashId,
            ])
            ->first();
        if ($share === null) {
            $share = $shares->newEntity([
                'source_deposit_id' => $source->id,
                'crash_id' => $crashId,
                'crash_deposit_id' => $copy->id,
            ]);
        } else {
            $shares->patchEntity($share, [
                'source_deposit_id' => $source->id,
                'crash_id' => $crashId,
                'crash_deposit_id' => $copy->id,
            ]);
        }
        $shares->saveOrFail($share);
    }
}
