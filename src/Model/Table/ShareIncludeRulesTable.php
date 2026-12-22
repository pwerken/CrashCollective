<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * Provides ORM access to explicit crash sharing include rules.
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
            ->inList('target_type', ['system', 'body', 'location', 'source'])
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

        return $rules;
    }
}
