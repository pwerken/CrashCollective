<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * Provides ORM access to crash join settings.
 *
 * Join method authorization belongs to the crash join workflow.
 */
class CrashJoinSettingsTable extends Table
{
    /**
     * @param array<string, mixed> $config Table configuration.
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('crash_join_settings');
        $this->setPrimaryKey('crash_id');
        $this->belongsTo('Crashes', [
            'foreignKey' => 'crash_id',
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
            ->boolean('link_enabled')
            ->requirePresence('link_enabled', 'create')
            ->boolean('link_requires_approval')
            ->requirePresence('link_requires_approval', 'create')
            ->boolean('public_join_requires_approval')
            ->requirePresence('public_join_requires_approval', 'create');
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
            $rules->isUnique(
                ['crash_id'],
                'The crash already has join settings.',
            ),
            'unique_crash_settings',
        );

        return $rules;
    }
}
