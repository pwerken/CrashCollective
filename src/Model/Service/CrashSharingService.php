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
     * @return array{share_everything: bool}
     */
    public function settings(Account $account, int $crashId): array
    {
        $this->requireMember($account, $crashId);
        /** @var \App\Model\Table\ShareIncludeRulesTable $rules */
        $rules = TableRegistry::getTableLocator()->get('ShareIncludeRules');

        return [
            'share_everything' => $rules->exists([
                'crash_id' => $crashId,
                'account_id' => $account->id,
                'target_type' => 'everything',
            ]),
        ];
    }

    /**
     * @param \App\Model\Entity\Account $account Current member.
     * @param int $crashId Crash ID.
     * @param bool $shareEverything Share all.
     * @return array{share_everything: bool}
     */
    public function replaceSettings(
        Account $account,
        int $crashId,
        bool $shareEverything,
    ): array {
        /** @var \App\Model\Table\ShareIncludeRulesTable $rules */
        $rules = TableRegistry::getTableLocator()->get('ShareIncludeRules');
        $result = $rules->getConnection()->transactional(
            function () use (
                $account,
                $crashId,
                $shareEverything,
                $rules,
            ): array {
                $this->requireMember($account, $crashId);
                /** @var \App\Model\Entity\ShareIncludeRule|null $rule */
                $rule = $rules->find()
                    ->where([
                        'crash_id' => $crashId,
                        'account_id' => $account->id,
                        'target_type' => 'everything',
                    ])
                    ->first();
                if ($shareEverything && $rule === null) {
                    $this->requireNoOverlap(
                        $account,
                        $crashId,
                        ['target_type' => 'everything'],
                    );
                    $rule = $rules->newEntity([
                        'crash_id' => $crashId,
                        'account_id' => $account->id,
                        'target_type' => 'everything',
                    ]);
                    $rules->saveOrFail($rule);
                } elseif (!$shareEverything && $rule !== null) {
                    $rules->deleteOrFail($rule);
                }
                (new CrashBookmarkSynchronizer())
                    ->synchronizeAccountCrash($account, $crashId);
                (new CrashBookmarkAccessService())->reconcileAccount(
                    (int)$account->id,
                );

                return [
                    'share_everything' => $shareEverything,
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
                'target_type !=' => 'everything',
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

        return $rules->getConnection()->transactional(
            function () use (
                $account,
                $crashId,
                $values,
                $rules,
            ): array {
                $this->requireMember($account, $crashId);
                $this->validateRuleTarget($account, $values);
                $this->requireNoOverlap($account, $crashId, $values);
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
                (new CrashBookmarkSynchronizer())
                    ->synchronizeAccountCrash($account, $crashId);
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
     * Reject a sharing rule whose scope overlaps an existing rule.
     *
     * @param \App\Model\Entity\Account $account Current member.
     * @param int $crashId Crash ID.
     * @param array<string, int|string> $values Rule values.
     * @return void
     */
    private function requireNoOverlap(
        Account $account,
        int $crashId,
        array $values,
    ): void {
        /** @var \App\Model\Table\ShareIncludeRulesTable $rules */
        $rules = TableRegistry::getTableLocator()->get('ShareIncludeRules');
        $candidate = $this->ruleScope($values);
        $rows = $rules->find()
            ->where([
                'crash_id' => $crashId,
                'account_id' => $account->id,
            ])
            ->all();
        foreach ($rows as $rule) {
            if ($this->scopesOverlap($candidate, $this->ruleScope($rule))) {
                throw new InvalidCrashSharingException(
                    'The sharing rule overlaps an existing rule.',
                );
            }
        }
    }

    /**
     * @param \App\Model\Entity\ShareIncludeRule|array<string, int|string> $rule Rule.
     * @return array{
     *   type: string,
     *   system_address: int|null,
     *   system_name: string|null,
     *   body_record_id: int|null,
     *   location_key: int|null,
     *   source_deposit_id: int|null
     * }
     */
    private function ruleScope(ShareIncludeRule|array $rule): array
    {
        $value = static fn(string $field): mixed => is_array($rule)
            ? ($rule[$field] ?? null)
            : $rule->get($field);
        $type = (string)$value('target_type');
        $scope = [
            'type' => $type,
            'system_address' => null,
            'system_name' => is_string($value('system_name'))
                ? $value('system_name')
                : null,
            'body_record_id' => is_int($value('body_record_id'))
                ? $value('body_record_id')
                : null,
            'location_key' => is_int($value('location_key'))
                ? $value('location_key')
                : null,
            'source_deposit_id' => is_int($value('source_deposit_id'))
                ? $value('source_deposit_id')
                : null,
        ];
        $systemAddress = $value('system_address');
        if (is_int($systemAddress)) {
            $scope['system_address'] = $systemAddress;
        }
        if ($type === 'source' && $scope['source_deposit_id'] !== null) {
            /** @var \App\Model\Table\DepositsTable $deposits */
            $deposits = TableRegistry::getTableLocator()->get('Deposits');
            $source = $deposits->get($scope['source_deposit_id']);
            $scope['body_record_id'] = (int)$source->body_record_id;
            $scope['location_key'] = (int)$source->location;
            /** @var \App\Model\Table\BodiesTable $bodies */
            $bodies = TableRegistry::getTableLocator()->get('Bodies');
            $scope = $this->addBodySystem(
                $scope,
                $bodies->get((int)$source->body_record_id, contain: ['Systems']),
            );
        } elseif (
            in_array($type, ['body', 'location'], true)
            && $scope['body_record_id'] !== null
        ) {
            /** @var \App\Model\Table\BodiesTable $bodies */
            $bodies = TableRegistry::getTableLocator()->get('Bodies');
            $body = $bodies->get(
                $scope['body_record_id'],
                contain: ['Systems'],
            );
            $scope = $this->addBodySystem($scope, $body);
        }

        return $scope;
    }

    /**
     * @param array<string, int|string|null> $scope Rule scope.
     * @param mixed $body Body entity.
     * @return array<string, int|string|null>
     */
    private function addBodySystem(array $scope, mixed $body): array
    {
        $system = $body->get('system_record');
        if ($system === null) {
            return $scope;
        }
        $scope['system_address'] = (int)$system->system_address;
        $scope['system_name'] = $system->name;

        return $scope;
    }

    /**
     * @param array<string, int|string|null> $left Rule scope.
     * @param array<string, int|string|null> $right Rule scope.
     * @return bool
     */
    private function scopesOverlap(array $left, array $right): bool
    {
        if ($left['type'] === 'everything' || $right['type'] === 'everything') {
            return true;
        }
        if ($this->sameSystem($left, $right)) {
            if ($left['type'] === 'system' || $right['type'] === 'system') {
                return true;
            }
        } else {
            return false;
        }
        if ($left['body_record_id'] !== $right['body_record_id']) {
            return false;
        }
        if ($left['type'] === 'body' || $right['type'] === 'body') {
            return true;
        }
        if ($left['location_key'] !== $right['location_key']) {
            return false;
        }
        if ($left['type'] === 'location' || $right['type'] === 'location') {
            return true;
        }

        return $left['source_deposit_id'] === $right['source_deposit_id'];
    }

    /**
     * @param array<string, int|string|null> $left Rule scope.
     * @param array<string, int|string|null> $right Rule scope.
     * @return bool
     */
    private function sameSystem(array $left, array $right): bool
    {
        if (
            $left['system_address'] !== null
            && $right['system_address'] !== null
        ) {
            return $left['system_address'] === $right['system_address'];
        }

        return $left['system_name'] !== null
            && $left['system_name'] === $right['system_name'];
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
