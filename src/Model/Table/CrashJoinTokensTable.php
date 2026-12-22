<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * Provides ORM access to crash join token metadata.
 *
 * Secret generation, expiry checks, consumption, and revocation stay outside
 * this table.
 */
class CrashJoinTokensTable extends Table
{
    /**
     * @param array<string, mixed> $config Table configuration.
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('crash_join_tokens');
        $this->setPrimaryKey('id');
        $this->addBehavior('Timestamp', [
            'events' => [
                'Model.beforeSave' => [
                    'created_at' => 'new',
                ],
            ],
        ]);
        $this->addBehavior('StrictDateTime', [
            'fields' => ['expires_at'],
        ]);
        $this->belongsTo('Crashes', [
            'foreignKey' => 'crash_id',
            'joinType' => 'INNER',
        ]);
        $this->belongsTo('Creators', [
            'className' => 'Accounts',
            'foreignKey' => 'created_by',
            'joinType' => 'INNER',
        ]);
        $this->hasMany('CrashJoinRequests', [
            'foreignKey' => 'join_token_id',
            'dependent' => false,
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
            ->inList('token_type', ['link', 'code'])
            ->requirePresence('token_type', 'create')
            ->notEmptyString('token_digest')
            ->maxLength('token_digest', 64)
            ->requirePresence('token_digest', 'create')
            ->integer('created_by')
            ->requirePresence('created_by', 'create')
            ->inList('use_policy', ['one-use', 'time-limited', 'permanent'])
            ->requirePresence('use_policy', 'create')
            ->allowEmptyDateTime('expires_at');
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
            $rules->existsIn(['created_by'], 'Creators'),
            'creator_exists',
        );
        $rules->add(
            $rules->isUnique(
                ['token_digest'],
                'The token digest is already in use.',
            ),
            'unique_token_digest',
        );

        return $rules;
    }
}
