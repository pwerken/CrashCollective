<?php
declare(strict_types=1);

namespace App\Model\Table;

use App\Model\Entity\Material;
use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\Validation\Validator;

class MaterialsTable extends Table
{
    /**
     * @param array<string, mixed> $config Table configuration.
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('materials');
        $this->setDisplayField('name');
        $this->setPrimaryKey('id');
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
            ->notEmptyString('abbreviation')
            ->maxLength('abbreviation', 8)
            ->requirePresence('abbreviation', 'create')
            ->notEmptyString('category')
            ->maxLength('category', 32)
            ->requirePresence('category', 'create')
            ->integer('sort_order')
            ->greaterThan('sort_order', 0)
            ->requirePresence('sort_order', 'create');
    }

    /**
     * @param \Cake\ORM\RulesChecker $rules Rules.
     * @return \Cake\ORM\RulesChecker
     */
    public function buildRules(RulesChecker $rules): RulesChecker
    {
        $rules->add(
            $rules->isUnique(
                ['name'],
                'This material name already exists.',
            ),
            'unique_name',
        );
        $rules->add(
            $rules->isUnique(
                ['sort_order'],
                'This material sort order already exists.',
            ),
            'unique_sort_order',
        );

        return $rules;
    }

    /**
     * @return list<string>
     */
    public function names(): array
    {
        return array_map(
            static fn(Material $material): string => (string)$material->name,
            $this->find()
                ->orderByAsc('sort_order')
                ->all()
                ->toList(),
        );
    }

    /**
     * Return a complete selection in stable catalogue order.
     *
     * @param list<mixed> $names Submitted material names.
     * @return list<string>|null Null when values are invalid or duplicated.
     */
    public function validSelection(array $names): ?array
    {
        return $this->validSelectionFromNames($names, $this->names());
    }

    /**
     * Validate a selection from a previously loaded catalogue.
     *
     * @param list<mixed> $names Submitted material names.
     * @param list<string> $ordered Ordered catalogue names.
     * @return list<string>|null Null when values are invalid or duplicated.
     */
    public function validSelectionFromNames(
        array $names,
        array $ordered,
    ): ?array {
        if (!array_is_list($names)) {
            return null;
        }
        $selection = [];
        foreach ($names as $name) {
            if (!is_string($name) || isset($selection[$name])) {
                return null;
            }
            $selection[$name] = true;
        }
        foreach (array_keys($selection) as $name) {
            if (!in_array($name, $ordered, true)) {
                return null;
            }
        }

        return array_values(array_filter(
            $ordered,
            static fn(string $name): bool => isset($selection[$name]),
        ));
    }
}
