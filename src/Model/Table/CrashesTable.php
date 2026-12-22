<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * Provides ORM access to crash records.
 *
 * Membership creation and ownership transactions stay outside this table.
 */
class CrashesTable extends Table
{
    /**
     * @param array<string, mixed> $config Table configuration.
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('crashes');
        $this->setPrimaryKey('id');
        $this->addBehavior('Timestamp', [
            'events' => [
                'Model.beforeSave' => [
                    'created_at' => 'new',
                    'updated_at' => 'always',
                ],
            ],
        ]);
        $this->hasMany('CrashMemberships', [
            'foreignKey' => 'crash_id',
            'dependent' => true,
        ]);
        $this->hasOne('CrashJoinSettings', [
            'foreignKey' => 'crash_id',
            'dependent' => true,
        ]);
        $this->hasMany('CrashJoinTokens', [
            'foreignKey' => 'crash_id',
            'dependent' => true,
        ]);
        $this->hasMany('CrashJoinRequests', [
            'foreignKey' => 'crash_id',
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
            ->notEmptyString('name')
            ->maxLength('name', 255)
            ->requirePresence('name', 'create')
            ->allowEmptyString('description')
            ->maxLength('description', 2000)
            ->boolean('is_public');
    }
}
