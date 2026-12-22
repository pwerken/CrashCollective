<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * Provides ORM access to per-player crash sharing settings.
 *
 * Sharing eligibility and copy synchronization stay outside this table.
 */
class CrashShareSettingsTable extends Table
{
    /**
     * @param array<string, mixed> $config Table configuration.
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('crash_share_settings');
        $this->setPrimaryKey(['crash_id', 'account_id']);
        $this->belongsTo('Crashes', [
            'foreignKey' => 'crash_id',
            'joinType' => 'INNER',
        ]);
        $this->belongsTo('Accounts', [
            'foreignKey' => 'account_id',
            'joinType' => 'INNER',
        ]);
        $this->hasMany('ShareIncludeRules', [
            'foreignKey' => ['crash_id', 'account_id'],
            'bindingKey' => ['crash_id', 'account_id'],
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
            ->boolean('share_everything')
            ->requirePresence('share_everything', 'create')
            ->allowEmptyString('attribution_override')
            ->boolean('attribution_override');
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
            $rules->isUnique(
                ['crash_id', 'account_id'],
                'The crash sharing settings already exist.',
            ),
            'unique_member_settings',
        );

        return $rules;
    }
}
