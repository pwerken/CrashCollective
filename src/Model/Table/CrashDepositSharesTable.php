<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\I18n\DateTime;
use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * Provides ORM access to source-to-crash share provenance.
 */
class CrashDepositSharesTable extends Table
{
    /**
     * @param array<string, mixed> $config Table configuration.
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('crash_deposit_shares');
        $this->setPrimaryKey(['source_deposit_id', 'crash_id']);
        $this->belongsTo('SourceDeposits', [
            'className' => 'Deposits',
            'foreignKey' => 'source_deposit_id',
            'joinType' => 'INNER',
        ]);
        $this->belongsTo('Crashes', [
            'foreignKey' => 'crash_id',
            'joinType' => 'INNER',
        ]);
        $this->belongsTo('CrashDeposits', [
            'className' => 'Deposits',
            'foreignKey' => 'crash_deposit_id',
            'joinType' => 'INNER',
        ]);
        $this->belongsTo('ShareIncludeRules', [
            'foreignKey' => 'share_include_rule_id',
            'joinType' => 'INNER',
        ]);
    }

    /**
     * @param \Cake\Validation\Validator $validator Validator.
     * @return \Cake\Validation\Validator
     */
    public function validationDefault(Validator $validator): Validator
    {
        return $validator
            ->integer('source_deposit_id')
            ->requirePresence('source_deposit_id', 'create')
            ->integer('crash_id')
            ->requirePresence('crash_id', 'create')
            ->integer('crash_deposit_id')
            ->requirePresence('crash_deposit_id', 'create')
            ->integer('share_include_rule_id')
            ->requirePresence('share_include_rule_id', 'create');
    }

    /**
     * @param \Cake\ORM\RulesChecker $rules Rules.
     * @return \Cake\ORM\RulesChecker
     */
    public function buildRules(RulesChecker $rules): RulesChecker
    {
        $rules->add(
            $rules->existsIn(['source_deposit_id'], 'SourceDeposits'),
            'source_deposit_exists',
        );
        $rules->add(
            $rules->existsIn(['crash_id'], 'Crashes'),
            'crash_exists',
        );
        $rules->add(
            $rules->existsIn(['crash_deposit_id'], 'CrashDeposits'),
            'crash_deposit_exists',
        );
        $rules->add(
            $rules->existsIn(
                ['share_include_rule_id'],
                'ShareIncludeRules',
            ),
            'share_rule_exists',
        );
        $rules->add(
            $rules->isUnique(
                ['source_deposit_id', 'crash_id'],
                'The source bookmark is already shared with this crash.',
            ),
            'unique_source_crash',
        );
        $rules->add(
            function ($share): bool {
                $source = $this->SourceDeposits->find()
                    ->select(['account_id', 'deposit_type'])
                    ->where(['id' => $share->source_deposit_id])
                    ->first();
                $copy = $this->CrashDeposits->find()
                    ->select(['crash_id', 'deposit_type'])
                    ->where(['id' => $share->crash_deposit_id])
                    ->first();
                $rule = $this->ShareIncludeRules->find()
                    ->select(['crash_id', 'account_id'])
                    ->where(['id' => $share->share_include_rule_id])
                    ->first();
                if ($source === null || $copy === null || $rule === null) {
                    return true;
                }

                return $source->deposit_type === 'source'
                    && $copy->deposit_type === 'crash'
                    && (int)$copy->crash_id === (int)$share->crash_id
                    && (int)$rule->crash_id === (int)$share->crash_id
                    && (int)$rule->account_id === (int)$source->account_id;
            },
            'consistent_share_relationships',
            [
                'errorField' => 'share_include_rule_id',
                'message' => 'The share link shall use one source, rule, '
                    . 'and crash copy from the same member contribution.',
            ],
        );

        return $rules;
    }

    /**
     * Summarize current source contributions for each member of one crash.
     *
     * @param int $crashId Crash ID.
     * @return array<int, array{
     *   shared_bookmark_count: int,
     *   last_shared_bookmark_updated_at: string|null
     * }>
     */
    public function summariesForCrash(int $crashId): array
    {
        $query = $this->find()
            ->innerJoinWith('SourceDeposits')
            ->where(['CrashDepositShares.crash_id' => $crashId]);
        $query->select([
            'account_id' => 'SourceDeposits.account_id',
            'shared_bookmark_count' => $query->func()->count(
                'CrashDepositShares.source_deposit_id',
            ),
            'last_shared_bookmark_updated_at' => $query->func()->max(
                'SourceDeposits.updated_at',
                ['datetime'],
            ),
        ]);
        $rows = $query
            ->groupBy(['SourceDeposits.account_id'])
            ->disableHydration()
            ->all();
        $summaries = [];
        foreach ($rows as $row) {
            $updatedAt = $row['last_shared_bookmark_updated_at'];
            $summaries[(int)$row['account_id']] = [
                'shared_bookmark_count' => (int)$row['shared_bookmark_count'],
                'last_shared_bookmark_updated_at' => $updatedAt === null
                    ? null
                    : (new DateTime((string)$updatedAt))->toRfc3339String(),
            ];
        }

        return $summaries;
    }

    /**
     * @param int $crashId Crash ID.
     * @param int $accountId Member account ID.
     * @return array{
     *   shared_bookmark_count: int,
     *   last_shared_bookmark_updated_at: string|null
     * }
     */
    public function summaryForMember(int $crashId, int $accountId): array
    {
        return $this->summariesForCrash($crashId)[$accountId] ?? [
            'shared_bookmark_count' => 0,
            'last_shared_bookmark_updated_at' => null,
        ];
    }
}
