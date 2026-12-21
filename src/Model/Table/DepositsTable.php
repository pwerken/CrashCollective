<?php
declare(strict_types=1);

namespace App\Model\Table;

use App\Model\Entity\Deposit;
use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\Validation\Validator;
use LogicException;

class DepositsTable extends Table
{
    /**
     * @param array<string, mixed> $config Table configuration.
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('deposits');
        $this->setPrimaryKey('id');
        $this->addBehavior('StrictDateTime', [
            'fields' => [
                'depleted_at',
                'mined_again_at',
                'marked_at',
                'updated_at',
            ],
        ]);
        $this->addBehavior('Timestamp', [
            'events' => [
                'Model.beforeSave' => [
                    'created_at' => 'new',
                ],
            ],
        ]);

        $this->belongsTo('Accounts', [
            'foreignKey' => 'account_id',
        ]);
        $this->belongsTo('Bodies', [
            'foreignKey' => 'body_record_id',
        ]);
    }

    /**
     * Validate a source deposit from a RhinoSpotter upload.
     *
     * @param \Cake\Validation\Validator $validator Validator instance.
     * @return \Cake\Validation\Validator
     */
    public function validationSourceUpload(Validator $validator): Validator
    {
        $validator
            ->requirePresence('plugin_deposit_id')
            ->add('plugin_deposit_id', 'integer', [
                'rule' => static fn(mixed $value): bool => is_int($value),
                'message' => 'The plugin deposit ID shall be an integer.',
            ]);

        return $validator;
    }

    /**
     * Add persistence rules for deposit ownership.
     *
     * @param \Cake\ORM\RulesChecker $rules Rules checker.
     * @return \Cake\ORM\RulesChecker
     */
    public function buildRules(RulesChecker $rules): RulesChecker
    {
        $rules->add($rules->existsInNullable('account_id', 'Accounts'), [
            'errorField' => 'account_id',
            'message' => 'The deposit account does not exist.',
        ]);
        $rules->add(
            static fn(Deposit $deposit): bool => $deposit->deposit_type !== 'source'
                || is_int($deposit->account_id),
            'sourceAccount',
            [
                'errorField' => 'account_id',
                'message' => 'A source deposit shall belong to an account.',
            ],
        );
        $rules->add(
            static fn(Deposit $deposit): bool => $deposit->deposit_type !== 'source'
                || is_int($deposit->plugin_deposit_id),
            'sourcePluginDepositId',
            [
                'errorField' => 'plugin_deposit_id',
                'message' => 'A source deposit shall have a plugin deposit ID.',
            ],
        );

        return $rules;
    }

    /**
     * Find a source deposit by its account and plugin ID.
     *
     * @param int $accountId Authenticated account ID.
     * @param int $pluginDepositId RhinoSpotter local deposit ID.
     * @return \App\Model\Entity\Deposit|null
     */
    public function findSource(int $accountId, int $pluginDepositId): ?Deposit
    {
        $deposit = $this->find()
            ->where([
                'account_id' => $accountId,
                'plugin_deposit_id' => $pluginDepositId,
                'deposit_type' => 'source',
            ])
            ->first();

        if ($deposit === null) {
            return null;
        }
        if (!$deposit instanceof Deposit) {
            throw new LogicException('DepositsTable returned an unexpected entity.');
        }

        return $deposit;
    }

    /**
     * Find all active source deposits for an account.
     *
     * @param int $accountId Account ID.
     * @return list<\App\Model\Entity\Deposit>
     */
    public function findActiveSourcesForAccount(int $accountId): array
    {
        $results = $this->find()
            ->where([
                'account_id' => $accountId,
                'deposit_type' => 'source',
                'removed_at IS' => null,
            ])
            ->orderBy(['id' => 'ASC'])
            ->all()
            ->toList();

        foreach ($results as $deposit) {
            if (!$deposit instanceof Deposit) {
                throw new LogicException('DepositsTable returned an unexpected entity.');
            }
        }

        return $results;
    }

    /**
     * Find active source deposits and body data for synchronization display.
     *
     * @param int $accountId Account ID.
     * @return list<\App\Model\Entity\Deposit>
     */
    public function findSynchronizationSourcesForAccount(int $accountId): array
    {
        $results = $this->find()
            ->contain(['Bodies'])
            ->where([
                'Deposits.account_id' => $accountId,
                'Deposits.deposit_type' => 'source',
                'Deposits.removed_at IS' => null,
            ])
            ->orderBy(['Deposits.id' => 'ASC'])
            ->all()
            ->toList();

        foreach ($results as $deposit) {
            if (!$deposit instanceof Deposit) {
                throw new LogicException('DepositsTable returned an unexpected entity.');
            }
        }

        return $results;
    }
}
