<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * Provides ORM access to crash join request records.
 *
 * Approval, rejection, and membership creation belong to the join workflow.
 */
class CrashJoinRequestsTable extends Table
{
    /**
     * @param array<string, mixed> $config Table configuration.
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('crash_join_requests');
        $this->setPrimaryKey('id');
        $this->belongsTo('Crashes', [
            'foreignKey' => 'crash_id',
            'joinType' => 'INNER',
        ]);
        $this->belongsTo('Accounts', [
            'foreignKey' => 'account_id',
            'joinType' => 'INNER',
        ]);
        $this->belongsTo('JoinTokens', [
            'className' => 'CrashJoinTokens',
            'foreignKey' => 'join_token_id',
            'joinType' => 'LEFT',
        ]);
        $this->belongsTo('Deciders', [
            'className' => 'Accounts',
            'foreignKey' => 'decided_by',
            'joinType' => 'LEFT',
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
            ->inList('join_method', ['link', 'code', 'public'])
            ->requirePresence('join_method', 'create')
            ->allowEmptyString('join_token_id')
            ->inList('status', ['pending', 'approved', 'rejected'])
            ->requirePresence('status', 'create')
            ->dateTime('requested_at')
            ->requirePresence('requested_at', 'create')
            ->allowEmptyDateTime('decided_at')
            ->allowEmptyString('decided_by');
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
            $rules->existsIn(
                ['join_token_id'],
                'JoinTokens',
                'The join token does not exist.',
                ['allowNullableNulls' => true],
            ),
            'token_exists',
        );
        $rules->add(
            $rules->existsIn(
                ['decided_by'],
                'Deciders',
                'The deciding account does not exist.',
                ['allowNullableNulls' => true],
            ),
            'decider_exists',
        );

        return $rules;
    }
}
