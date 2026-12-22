<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\Validation\Validator;

class CrashDepositSourcesTable extends Table
{
    /**
     * @param array<string, mixed> $config Table configuration.
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('crash_deposit_sources');
        $this->setPrimaryKey('id');
        $this->belongsTo('Crashes', [
            'foreignKey' => 'crash_id',
            'joinType' => 'INNER',
        ]);
        $this->belongsTo('SourceDeposits', [
            'className' => 'Deposits',
            'foreignKey' => 'source_deposit_id',
            'joinType' => 'INNER',
        ]);
        $this->belongsTo('CrashDeposits', [
            'className' => 'Deposits',
            'foreignKey' => 'crash_deposit_id',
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
            ->integer('crash_id')
            ->requirePresence('crash_id', 'create')
            ->integer('source_deposit_id')
            ->requirePresence('source_deposit_id', 'create')
            ->integer('crash_deposit_id')
            ->requirePresence('crash_deposit_id', 'create');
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
            $rules->existsIn(['source_deposit_id'], 'SourceDeposits'),
            'source_exists',
        );
        $rules->add(
            $rules->existsIn(['crash_deposit_id'], 'CrashDeposits'),
            'copy_exists',
        );
        $rules->add(
            $rules->isUnique(
                ['crash_id', 'source_deposit_id'],
                'The source already has a crash copy.',
            ),
            'unique_source_copy',
        );

        return $rules;
    }
}
