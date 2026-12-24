<?php
declare(strict_types=1);

namespace App\Model\Table;

use App\Model\Entity\LocationMaterial;
use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\Validation\Validator;

class LocationMaterialsTable extends Table
{
    public const EMPTY_MATERIAL_KEY = '__empty__';

    /**
     * @param array<string, mixed> $config Table configuration.
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('location_materials');
        $this->setPrimaryKey('id');
        $this->addBehavior('StrictDateTime', ['fields' => ['saved_at']]);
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
        $this->belongsTo('Bodies', [
            'foreignKey' => 'body_record_id',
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
            ->integer('body_record_id')
            ->requirePresence('body_record_id', 'create')
            ->integer('location_key')
            ->range('location_key', [1, 50])
            ->requirePresence('location_key', 'create')
            ->notEmptyString('material_key')
            ->requirePresence('material_key', 'create')
            ->maxLength('material', 255)
            ->allowEmptyString('material')
            ->dateTime('saved_at')
            ->requirePresence('saved_at', 'create')
            ->integer('revision')
            ->greaterThan('revision', 0)
            ->requirePresence('revision', 'create')
            ->boolean('deleted')
            ->requirePresence('deleted', 'create');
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
            $rules->existsIn(['body_record_id'], 'Bodies'),
            'body_exists',
        );
        $rules->add(
            $rules->isUnique([
                'account_id',
                'body_record_id',
                'location_key',
                'material_key',
            ], 'This location material state already exists.'),
            'unique_location_material',
        );
        $rules->add(
            function (LocationMaterial $material): bool {
                $expected = $material->material ?? self::EMPTY_MATERIAL_KEY;
                if ($material->material_key === $expected) {
                    return true;
                }
                $material->setError('material_key', [
                    'match' => 'The material key shall match the material.',
                ]);

                return false;
            },
            'material_key_matches_material',
        );

        return $rules;
    }
}
