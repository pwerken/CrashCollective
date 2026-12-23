<?php
declare(strict_types=1);

namespace App\Model\Service;

use App\Model\Entity\Account;
use App\Model\Entity\Body;
use App\Model\Entity\Deposit;
use App\Model\Entity\ShareIncludeRule;
use Cake\ORM\TableRegistry;

/**
 * Synchronizes eligible source deposits into independent crash copies.
 *
 * The synchronizer owns copy creation, copy update ordering, and feed
 * publication for one affected crash. Matching is delegated to the matcher.
 * Membership and sharing-rule management stay outside this class.
 */
final class CrashBookmarkSynchronizer
{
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
            $crashId = (int)$membership->crash_id;
            $rule = $this->matchingRule($source, $crashId, $account);
            if ($rule !== null) {
                $copies[] = $this->synchronizeEligibleSource(
                    $source,
                    $crashId,
                    $rule,
                );
            } else {
                $this->removeShare((int)$source->id, $crashId);
            }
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
            $rule = $this->matchingRule($source, $crashId, $account);
            if ($rule !== null) {
                $copies[] = $this->synchronizeEligibleSource(
                    $source,
                    $crashId,
                    $rule,
                );
            } else {
                $this->removeShare((int)$source->id, $crashId);
            }
        }

        return $copies;
    }

    /**
     * @param \App\Model\Entity\Deposit $source Source deposit.
     * @param int $crashId Crash ID.
     * @param \App\Model\Entity\ShareIncludeRule $rule Matching share rule.
     * @return \App\Model\Entity\Deposit
     */
    private function synchronizeEligibleSource(
        Deposit $source,
        int $crashId,
        ShareIncludeRule $rule,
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
                $this->saveShare($source, $crashId, $copy, $rule);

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
        $this->saveShare($source, $crashId, $saved, $rule);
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
     * @param \App\Model\Entity\ShareIncludeRule $rule Include rule.
     * @return bool
     */
    private function ruleMatches(
        Deposit $source,
        ShareIncludeRule $rule,
    ): bool {
        if ($rule->target_type === 'everything') {
            return true;
        }
        if ($rule->target_type === 'source') {
            return (int)$rule->source_deposit_id === (int)$source->id;
        }
        if (!in_array($rule->target_type, ['body', 'location', 'system'], true)) {
            return false;
        }
        /** @var \App\Model\Table\BodiesTable $bodies */
        $bodies = TableRegistry::getTableLocator()->get('Bodies');
        /** @var \App\Model\Entity\Body $body */
        $body = $bodies->get((int)$source->body_record_id);
        if ($rule->target_type === 'system') {
            return $this->systemMatches($body, $rule);
        }
        if ((int)$rule->body_record_id !== (int)$source->body_record_id) {
            return false;
        }

        return $rule->target_type !== 'location'
            || (int)$rule->location_key === (int)$source->location;
    }

    /**
     * Select one matching rule. Specific rules win over broader rules.
     *
     * @param \App\Model\Entity\Deposit $source Source deposit.
     * @param int $crashId Crash ID.
     * @param \App\Model\Entity\Account $account Source owner.
     * @return \App\Model\Entity\ShareIncludeRule|null
     */
    private function matchingRule(
        Deposit $source,
        int $crashId,
        Account $account,
    ): ?ShareIncludeRule {
        /** @var \App\Model\Table\ShareIncludeRulesTable $rules */
        $rules = TableRegistry::getTableLocator()->get('ShareIncludeRules');
        $rows = $rules->find()
            ->where([
                'crash_id' => $crashId,
                'account_id' => $account->id,
            ])
            ->orderBy(['id' => 'ASC'])
            ->all()
            ->toList();
        $priority = [
            'source' => 1,
            'location' => 2,
            'body' => 3,
            'system' => 4,
            'everything' => 5,
        ];
        $matching = array_values(array_filter(
            $rows,
            fn(ShareIncludeRule $rule): bool => $this->ruleMatches(
                $source,
                $rule,
            ),
        ));
        usort(
            $matching,
            static fn(
                ShareIncludeRule $left,
                ShareIncludeRule $right,
            ): int => $priority[$left->target_type]
                    <=> $priority[$right->target_type]
                ?: ((int)$left->id <=> (int)$right->id),
        );

        return $matching[0] ?? null;
    }

    /**
     * @param \App\Model\Entity\Deposit $source Source deposit.
     * @param int $crashId Crash ID.
     * @param \App\Model\Entity\Deposit $copy Crash deposit.
     * @param \App\Model\Entity\ShareIncludeRule $rule Matching rule.
     * @return void
     */
    private function saveShare(
        Deposit $source,
        int $crashId,
        Deposit $copy,
        ShareIncludeRule $rule,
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
                'share_include_rule_id' => $rule->id,
            ]);
        } else {
            $shares->patchEntity($share, [
                'source_deposit_id' => $source->id,
                'crash_id' => $crashId,
                'crash_deposit_id' => $copy->id,
                'share_include_rule_id' => $rule->id,
            ]);
        }
        $shares->saveOrFail($share);
    }

    /**
     * @param int $sourceId Source deposit ID.
     * @param int $crashId Crash ID.
     * @return void
     */
    private function removeShare(int $sourceId, int $crashId): void
    {
        TableRegistry::getTableLocator()
            ->get('CrashDepositShares')
            ->deleteAll([
                'source_deposit_id' => $sourceId,
                'crash_id' => $crashId,
            ]);
    }

    /**
     * @param \App\Model\Entity\Body $body Source body.
     * @param \App\Model\Entity\ShareIncludeRule $rule Include rule.
     * @return bool
     */
    private function systemMatches(
        Body $body,
        ShareIncludeRule $rule,
    ): bool {
        $system = $body->get('system_record');
        if ($system === null) {
            return false;
        }
        if ($system->system_address !== null) {
            return $rule->system_address !== null
                && (int)$rule->system_address === (int)$system->system_address;
        }

        return $rule->system_name !== null
            && $rule->system_address === null
            && $rule->system_name === $system->name;
    }
}
