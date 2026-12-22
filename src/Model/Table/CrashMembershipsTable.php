<?php
declare(strict_types=1);

namespace App\Model\Table;

use App\Model\Entity\CrashMembership;
use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * Provides ORM access to crash membership records.
 *
 * Role permissions and unique-owner rules belong to crash workflows.
 */
class CrashMembershipsTable extends Table
{
    /**
     * @param array<string, mixed> $config Table configuration.
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('crash_memberships');
        $this->setPrimaryKey(['crash_id', 'account_id']);
        $this->addBehavior('Timestamp', [
            'events' => [
                'Model.beforeSave' => [
                    'created_at' => 'new',
                ],
            ],
        ]);
        $this->belongsTo('Crashes', [
            'foreignKey' => 'crash_id',
            'joinType' => 'INNER',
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
            ->integer('crash_id')
            ->requirePresence('crash_id', 'create')
            ->integer('account_id')
            ->requirePresence('account_id', 'create')
            ->inList('role', ['owner', 'moderator', 'member'])
            ->requirePresence('role', 'create');
    }

    /**
     * @param \Cake\ORM\RulesChecker $rules Rules.
     * @return \Cake\ORM\RulesChecker
     */
    public function buildRules(RulesChecker $rules): RulesChecker
    {
        $rules->add(
            $rules->existsIn(
                ['crash_id'],
                'Crashes',
                'The crash does not exist.',
            ),
            'crash_exists',
        );
        $rules->add(
            $rules->existsIn(
                ['account_id'],
                'Accounts',
                'The account does not exist.',
            ),
            'account_exists',
        );
        $rules->add(
            $rules->isUnique(
                ['crash_id', 'account_id'],
                'The account is already a crash member.',
            ),
            'unique_membership',
        );
        $rules->add(
            function (
                CrashMembership $membership,
                array $options,
            ): bool {
                if ($membership->role !== 'owner') {
                    return true;
                }

                $conditions = [
                    'crash_id' => $membership->crash_id,
                    'role' => 'owner',
                ];
                if (!$membership->isNew()) {
                    $conditions['account_id !='] = $membership->account_id;
                }

                return !$this->exists($conditions);
            },
            'unique_crash_owner',
            [
                'errorField' => 'role',
                'message' => 'The crash already has an owner.',
            ],
        );

        return $rules;
    }
}
