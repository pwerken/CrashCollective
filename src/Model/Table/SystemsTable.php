<?php
declare(strict_types=1);

namespace App\Model\Table;

use App\Model\Entity\System;
use Cake\ORM\RulesChecker;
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
        $this->setPrimaryKey('id');
        $this->addBehavior('StrictDateTime', [
            'fields' => ['spansh_checked_at'],
        ]);
        $this->hasMany('Bodies', [
            'foreignKey' => 'system_id',
        ]);
    }

    /**
     * @param \Cake\Validation\Validator $validator Validator.
     * @return \Cake\Validation\Validator
     */
    public function validationDefault(Validator $validator): Validator
    {
        return $validator
            ->allowEmptyString('system_address')
            ->integer('system_address')
            ->notEmptyString('name')
            ->maxLength('name', 255)
            ->requirePresence('name', 'create');
    }

    /**
     * @param \Cake\ORM\RulesChecker $rules Rules.
     * @return \Cake\ORM\RulesChecker
     */
    public function buildRules(RulesChecker $rules): RulesChecker
    {
        $rules->add(
            $rules->isUnique(
                ['system_address'],
                'The system address is already in use.',
                ['allowNullableNulls' => true],
            ),
            'unique_system_address',
        );

        return $rules;
    }

    /**
     * Find or create a system identity from an uploaded body.
     *
     * @param int|null $systemAddress System address.
     * @param string $name System name.
     * @return \App\Model\Entity\System
     */
    public function findOrCreateIdentity(
        ?int $systemAddress,
        string $name,
    ): System {
        $query = $this->find();
        $query->where(
            $systemAddress === null
                ? ['system_address IS' => null, 'name' => $name]
                : ['system_address' => $systemAddress],
        );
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
