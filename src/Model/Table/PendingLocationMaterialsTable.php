<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\Validation\Validator;

class PendingLocationMaterialsTable extends Table
{
    /**
     * @param array<string, mixed> $config Table configuration.
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('pending_location_materials');
        $this->setPrimaryKey('id');
        $this->addBehavior('StrictDateTime', [
            'fields' => ['saved_at', 'received_at', 'claimed_at'],
        ]);
        $this->addBehavior('Timestamp', [
            'events' => [
                'Model.beforeSave' => [
                    'created_at' => 'new',
                    'updated_at' => 'always',
                ],
            ],
        ]);
        $this->belongsTo('Accounts', [
            'foreignKey' => 'account_id',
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
            ->integer('account_id')
            ->requirePresence('account_id', 'create')
            ->notEmptyString('system_name')
            ->notEmptyString('body_name')
            ->integer('location_key')
            ->range('location_key', [1, 50])
            ->notEmptyString('payload_snapshot')
            ->dateTime('saved_at')
            ->requirePresence('saved_at', 'create')
            ->inList('status', ['pending', 'failed'])
            ->integer('processing_job_id')
            ->allowEmptyString('processing_job_id')
            ->dateTime('claimed_at')
            ->allowEmptyDateTime('claimed_at')
            ->integer('version')
            ->greaterThan('version', 0)
            ->integer('resolution_attempts')
            ->dateTime('received_at')
            ->requirePresence('received_at', 'create');
    }

    /**
     * @param \Cake\ORM\RulesChecker $rules Rules.
     * @return \Cake\ORM\RulesChecker
     */
    public function buildRules(RulesChecker $rules): RulesChecker
    {
        $rules->add(
            $rules->existsIn(['account_id'], 'Accounts'),
            'account_exists',
        );
        $rules->add(
            $rules->isUnique([
                'account_id',
                'system_name',
                'body_name',
                'location_key',
            ], 'This pending location material set already exists.'),
            'unique_pending_location_material',
        );

        return $rules;
    }
}
