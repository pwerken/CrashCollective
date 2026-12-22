<?php
declare(strict_types=1);

namespace App\Model\Service;

use App\Model\Entity\Account;
use App\Model\Entity\CrashMembership;
use App\Model\Entity\ShareIncludeRule;
use App\Model\Exception\CrashNotVisibleException;
use App\Model\Exception\InvalidCrashSharingException;
use Cake\ORM\TableRegistry;

/**
 * Changes one member's sharing settings and include rules.
 *
 * The service owns rule eligibility and existing-copy updates. Bookmark data
 * and the RhinoSpotter matching algorithm stay outside this class.
 */
final class CrashSharingService
{
    /**
     * @param \App\Model\Entity\Account $account Current member.
     * @param int $crashId Crash ID.
     * @return array{share_everything: bool, attribution_override: bool|null}
     */
    public function settings(Account $account, int $crashId): array
    {
        $this->requireMember($account, $crashId);
        /** @var \App\Model\Table\CrashShareSettingsTable $settings */
        $settings = TableRegistry::getTableLocator()->get('CrashShareSettings');
        /** @var \App\Model\Entity\CrashShareSetting|null $setting */
        $setting = $settings->find()
            ->where([
                'crash_id' => $crashId,
                'account_id' => $account->id,
            ])
            ->first();

        return [
            'share_everything' => (bool)$setting?->share_everything,
            'attribution_override' => $setting?->attribution_override,
        ];
    }

    /**
     * @param \App\Model\Entity\Account $account Current member.
     * @param int $crashId Crash ID.
     * @param bool $shareEverything Share all.
     * @param bool|null $attributionOverride Per-crash attribution.
     * @return array{share_everything: bool, attribution_override: bool|null}
     */
    public function replaceSettings(
        Account $account,
        int $crashId,
        bool $shareEverything,
        ?bool $attributionOverride,
    ): array {
        /** @var \App\Model\Table\CrashShareSettingsTable $settings */
        $settings = TableRegistry::getTableLocator()->get('CrashShareSettings');
        $result = $settings->getConnection()->transactional(
            function () use (
                $account,
                $crashId,
                $shareEverything,
                $attributionOverride,
                $settings,
            ): array {
                $this->requireMember($account, $crashId);
                $setting = $settings->find()
                    ->where([
                        'crash_id' => $crashId,
                        'account_id' => $account->id,
                    ])
                    ->first();
                if ($setting === null) {
                    $setting = $settings->newEntity([
                        'crash_id' => $crashId,
                        'account_id' => $account->id,
                        'share_everything' => $shareEverything,
                        'attribution_override' => $attributionOverride,
                    ]);
                } else {
                    $settings->patchEntity($setting, [
                        'share_everything' => $shareEverything,
                        'attribution_override' => $attributionOverride,
                    ]);
                }
                $settings->saveOrFail($setting);
                (new CrashBookmarkSynchronizer())
                    ->synchronizeAccountCrash($account, $crashId);
                (new CrashBookmarkAccessService())->reconcileAccount(
                    (int)$account->id,
                );

                return [
                    'share_everything' => $shareEverything,
                    'attribution_override' => $attributionOverride,
                ];
            },
        );

        return $result;
    }

    /**
     * @param \App\Model\Entity\Account $account Current member.
     * @param int $crashId Crash ID.
     * @return list<array<string, mixed>>
     */
    public function rules(Account $account, int $crashId): array
    {
        $this->requireMember($account, $crashId);
        /** @var \App\Model\Table\ShareIncludeRulesTable $rules */
        $rules = TableRegistry::getTableLocator()->get('ShareIncludeRules');
        $rows = $rules->find()
            ->where([
                'crash_id' => $crashId,
                'account_id' => $account->id,
            ])
            ->orderBy(['id' => 'ASC'])
            ->all();

        return array_map($this->ruleData(...), $rows->toArray());
    }

    /**
     * @param \App\Model\Entity\Account $account Current member.
     * @param int $crashId Crash ID.
     * @param array<string, int|string> $values Rule target.
     * @return array<string, mixed>
     */
    public function addRule(
        Account $account,
        int $crashId,
        array $values,
    ): array {
        /** @var \App\Model\Table\ShareIncludeRulesTable $rules */
        $rules = TableRegistry::getTableLocator()->get('ShareIncludeRules');
        /** @var \App\Model\Table\CrashShareSettingsTable $settings */
        $settings = TableRegistry::getTableLocator()->get('CrashShareSettings');

        return $rules->getConnection()->transactional(
            function () use (
                $account,
                $crashId,
                $values,
                $rules,
                $settings,
            ): array {
                $this->requireMember($account, $crashId);
                $this->validateRuleTarget($account, $values);
                if (
                    !$settings->exists([
                    'crash_id' => $crashId,
                    'account_id' => $account->id,
                    ])
                ) {
                    $setting = $settings->newEntity([
                        'crash_id' => $crashId,
                        'account_id' => $account->id,
                        'share_everything' => false,
                        'attribution_override' => null,
                    ]);
                    $settings->saveOrFail($setting);
                }
                $entity = $rules->newEntity([
                    'crash_id' => $crashId,
                    'account_id' => $account->id,
                ] + $values);
                $saved = $rules->saveOrFail($entity);
                (new CrashBookmarkSynchronizer())
                    ->synchronizeAccountCrash($account, $crashId);
                (new CrashBookmarkAccessService())->reconcileAccount(
                    (int)$account->id,
                );

                return $this->ruleData($saved);
            },
        );
    }

    /**
     * @param \App\Model\Entity\Account $account Current member.
     * @param int $crashId Crash ID.
     * @param int $ruleId Rule ID.
     * @return void
     */
    public function deleteRule(
        Account $account,
        int $crashId,
        int $ruleId,
    ): void {
        /** @var \App\Model\Table\ShareIncludeRulesTable $rules */
        $rules = TableRegistry::getTableLocator()->get('ShareIncludeRules');
        $rules->getConnection()->transactional(
            function () use ($account, $crashId, $ruleId, $rules): void {
                $this->requireMember($account, $crashId);
                /** @var \App\Model\Entity\ShareIncludeRule|null $rule */
                $rule = $rules->find()
                    ->where([
                        'id' => $ruleId,
                        'crash_id' => $crashId,
                        'account_id' => $account->id,
                    ])
                    ->first();
                if ($rule === null) {
                    throw new CrashNotVisibleException(
                        'The include rule does not exist.',
                    );
                }
                $rules->deleteOrFail($rule);
                (new CrashBookmarkAccessService())->reconcileAccount(
                    (int)$account->id,
                );
            },
        );
    }

    /**
     * @param \App\Model\Entity\Account $account Current account.
     * @param array<string, int|string> $values Rule target.
     * @return void
     */
    private function validateRuleTarget(Account $account, array $values): void
    {
        $type = $values['target_type'];
        if ($type === 'source') {
            /** @var \App\Model\Table\DepositsTable $deposits */
            $deposits = TableRegistry::getTableLocator()->get('Deposits');
            if (
                !$deposits->exists([
                'id' => $values['source_deposit_id'],
                'account_id' => $account->id,
                'deposit_type' => 'source',
                ])
            ) {
                throw new InvalidCrashSharingException(
                    'The source bookmark is not owned by this account.',
                );
            }

            return;
        }
        if (in_array($type, ['body', 'location'], true)) {
            /** @var \App\Model\Table\BodiesTable $bodies */
            $bodies = TableRegistry::getTableLocator()->get('Bodies');
            if (!$bodies->exists(['id' => $values['body_record_id']])) {
                throw new InvalidCrashSharingException('The body target does not exist.');
            }
        }
    }

    /**
     * @param \App\Model\Entity\ShareIncludeRule $rule Rule entity.
     * @return array<string, mixed>
     */
    private function ruleData(ShareIncludeRule $rule): array
    {
        return [
            'id' => (int)$rule->id,
            'target_type' => $rule->target_type,
            'system_address' => $rule->system_address === null
                ? null
                : (int)$rule->system_address,
            'system_name' => $rule->system_name,
            'body_record_id' => $rule->body_record_id === null
                ? null
                : (int)$rule->body_record_id,
            'location_key' => $rule->location_key === null
                ? null
                : (int)$rule->location_key,
            'source_deposit_id' => $rule->source_deposit_id === null
                ? null
                : (int)$rule->source_deposit_id,
        ];
    }

    /**
     * @param \App\Model\Entity\Account $account Current account.
     * @param int $crashId Crash ID.
     * @return \App\Model\Entity\CrashMembership
     */
    private function requireMember(
        Account $account,
        int $crashId,
    ): CrashMembership {
        /** @var \App\Model\Table\CrashMembershipsTable $memberships */
        $memberships = TableRegistry::getTableLocator()->get('CrashMemberships');
        /** @var \App\Model\Entity\CrashMembership|null $membership */
        $membership = $memberships->find()
            ->where([
                'crash_id' => $crashId,
                'account_id' => $account->id,
            ])
            ->first();
        if ($membership === null) {
            throw new CrashNotVisibleException(
                'The crash does not exist or is not visible to this account.',
            );
        }

        return $membership;
    }
}
