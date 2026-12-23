<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * Provides ORM access to crash sharing include rules.
 *
 * Matching targets and applying rule changes belong to sharing workflows.
 */
class ShareIncludeRulesTable extends Table
{
    /**
     * @param array<string, mixed> $config Table configuration.
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('share_include_rules');
        $this->setPrimaryKey('id');
        $this->belongsTo('Crashes', [
            'foreignKey' => 'crash_id',
            'joinType' => 'INNER',
        ]);
        $this->belongsTo('Accounts', [
            'foreignKey' => 'account_id',
            'joinType' => 'INNER',
        ]);
        $this->belongsTo('Bodies', [
            'foreignKey' => 'body_record_id',
        ]);
        $this->belongsTo('SourceDeposits', [
            'className' => 'Deposits',
            'foreignKey' => 'source_deposit_id',
        ]);
        $this->hasMany('CrashDepositShares', [
            'foreignKey' => 'share_include_rule_id',
            'dependent' => true,
        ]);
    }

    /**
     * @param \Cake\Validation\Validator $validator Validator.
     * @return \Cake\Validation\Validator
     */
    public function validationDefault(Validator $validator): Validator
    {
        return $validator
            ->integer('crash_id')
            ->requirePresence('crash_id', 'create')
            ->integer('account_id')
            ->requirePresence('account_id', 'create')
            ->inList(
                'target_type',
                ['everything', 'system', 'body', 'location', 'source'],
            )
            ->requirePresence('target_type', 'create')
            ->allowEmptyString('system_address')
            ->integer('system_address')
            ->allowEmptyString('system_name')
            ->maxLength('system_name', 255)
            ->allowEmptyString('body_record_id')
            ->integer('body_record_id')
            ->allowEmptyString('location_key')
            ->integer('location_key')
            ->greaterThan('location_key', 0)
            ->allowEmptyString('source_deposit_id')
            ->integer('source_deposit_id');
    }

    /**
     * @param \Cake\ORM\RulesChecker $rules Rules.
     * @return \Cake\ORM\RulesChecker
     */
    public function buildRules(RulesChecker $rules): RulesChecker
    {
        $rules->add(
            $rules->existsIn(['crash_id'], 'Crashes'),
            'crash_exists',
        );
        $rules->add(
            $rules->existsIn(['account_id'], 'Accounts'),
            'account_exists',
        );
        $rules->add(
            $rules->existsInNullable('body_record_id', 'Bodies'),
            'body_exists',
        );
        $rules->add(
            $rules->existsInNullable('source_deposit_id', 'SourceDeposits'),
            'source_exists',
        );
        $rules->add(
            static function ($rule): bool {
                return $rule->target_type !== 'everything'
                    || $rule->system_address === null
                    && $rule->system_name === null
                    && $rule->body_record_id === null
                    && $rule->location_key === null
                    && $rule->source_deposit_id === null;
            },
            'everything_has_no_target',
            [
                'errorField' => 'target_type',
                'message' => 'The everything rule shall not have a target.',
            ],
        );
        $rules->add(
            function ($rule): bool {
                if ($rule->target_type !== 'everything') {
                    return true;
                }
                $conditions = [
                    'crash_id' => $rule->crash_id,
                    'account_id' => $rule->account_id,
                    'target_type' => 'everything',
                ];
                if (!$rule->isNew()) {
                    $conditions['id !='] = $rule->id;
                }

                return !$this->exists($conditions);
            },
            'unique_everything_rule',
            [
                'errorField' => 'target_type',
                'message' => 'Only one everything rule is allowed per member and crash.',
            ],
        );

        return $rules;
    }
}
