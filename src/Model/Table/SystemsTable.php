<?php
declare(strict_types=1);

namespace App\Model\Table;

use App\Model\Entity\System;
use Cake\ORM\Table;
use Cake\Validation\Validator;

class SystemsTable extends Table
{
    /**
     * @param array<string, mixed> $config Table configuration.
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('systems');
        $this->setDisplayField('name');
        $this->setPrimaryKey('system_address');
        $this->addBehavior('StrictDateTime', [
            'fields' => ['spansh_checked_at'],
        ]);
        $this->hasMany('Bodies', [
            'foreignKey' => 'system_address',
            'bindingKey' => 'system_address',
        ]);
    }

    /**
     * @param \Cake\Validation\Validator $validator Validator.
     * @return \Cake\Validation\Validator
     */
    public function validationDefault(Validator $validator): Validator
    {
        return $validator
            ->integer('system_address')
            ->requirePresence('system_address', 'create')
            ->notEmptyString('name')
            ->maxLength('name', 255)
            ->requirePresence('name', 'create');
    }

    /**
     * @param \Cake\ORM\RulesChecker $rules Rules.
     * @return \Cake\ORM\RulesChecker
     */
    /**
     * Find or create a system identity from an uploaded body.
     *
     * @param int $systemAddress System address.
     * @param string $name System name.
     * @return \App\Model\Entity\System
     */
    public function findOrCreateIdentity(
        int $systemAddress,
        string $name,
    ): System {
        $query = $this->find();
        $query->where(['system_address' => $systemAddress]);
        $system = $query->first();
        if ($system !== null) {
            if ($system->name !== $name) {
                $this->patchEntity($system, ['name' => $name]);
                $system = $this->saveOrFail($system);
            }

            return $system;
        }

        $system = $this->newEntity([
            'system_address' => $systemAddress,
            'name' => $name,
        ]);

        return $this->saveOrFail($system);
    }
}
