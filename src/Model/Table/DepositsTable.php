<?php
declare(strict_types=1);

namespace App\Model\Table;

use App\Model\Entity\Deposit;
use Cake\Database\Expression\QueryExpression;
use Cake\ORM\Query\SelectQuery;
use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\ORM\TableRegistry;
use Cake\Validation\Validator;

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
        $this->belongsTo('Crashes', [
            'foreignKey' => 'crash_id',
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
        $rules->add(
            static fn(Deposit $deposit): bool => $deposit->deposit_type === 'source'
                || (
                    $deposit->deposit_type === 'crash'
                    && is_int($deposit->crash_id)
                    && $deposit->account_id === null
                    && $deposit->plugin_deposit_id === null
                    && $deposit->payload_snapshot === null
                ),
            'depositOwnership',
            [
                'errorField' => 'crash_id',
                'message' => 'A crash deposit shall belong only to a crash.',
            ],
        );
        $rules->add(
            $rules->existsInNullable('crash_id', 'Crashes'),
            'crashExists',
            [
                'errorField' => 'crash_id',
                'message' => 'The deposit crash does not exist.',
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
        return $this->find()
            ->where([
                'account_id' => $accountId,
                'deposit_type' => 'source',
            ])
            ->orderBy(['id' => 'ASC'])
            ->all()
            ->toList();
    }

    /**
     * Find active source deposits and body data for synchronization display.
     *
     * @param int $accountId Account ID.
     * @return list<\App\Model\Entity\Deposit>
     */
    public function findSynchronizationSourcesForAccount(int $accountId): array
    {
        return $this->find()
            ->contain(['Bodies' => ['Systems']])
            ->where([
                'Deposits.account_id' => $accountId,
                'Deposits.deposit_type' => 'source',
            ])
            ->orderBy(['Deposits.id' => 'ASC'])
            ->all()
            ->toList();
    }

    /**
     * Find active bookmarks visible to one account with AND-combined filters.
     *
     * @param \Cake\ORM\Query\SelectQuery $query Query to modify.
     * @param int $account_id Authenticated account ID.
     * @param string $scope Requested browser scope.
     * @param int|null $crash_id Crash ID filter.
     * @param int|null $system_address System address filter.
     * @param string|null $system_name System name filter.
     * @param int|null $body_id Body ID filter.
     * @param int|null $body_record_id Internal body record filter.
     * @param int|null $location_key Location key filter.
     * @param string|null $commodity Commodity filter.
     * @param string|null $density Density filter.
     * @param string|null $amount Amount filter.
     * @param int|null $rigs Rig count filter.
     * @return \Cake\ORM\Query\SelectQuery
     */
    public function findBrowser(
        SelectQuery $query,
        int $account_id,
        string $scope = 'all',
        ?int $crash_id = null,
        ?int $system_address = null,
        ?string $system_name = null,
        ?int $body_id = null,
        ?int $body_record_id = null,
        ?int $location_key = null,
        ?string $commodity = null,
        ?string $density = null,
        ?string $amount = null,
        ?int $rigs = null,
    ): SelectQuery {
        $query
            ->innerJoinWith('Bodies.Systems');
        /** @var \App\Model\Table\CrashMembershipsTable $memberships */
        $memberships = TableRegistry::getTableLocator()->get('CrashMemberships');
        $membershipIds = $memberships->find()
            ->select(['crash_id'])
            ->where(['account_id' => $account_id]);

        if ($scope === 'personal') {
            $query->where([
                'Deposits.deposit_type' => 'source',
                'Deposits.account_id' => $account_id,
            ]);
        } elseif ($scope === 'crash' || $crash_id !== null) {
            $query->where([
                'Deposits.deposit_type' => 'crash',
                'Deposits.crash_id IN' => $membershipIds,
            ]);
            if ($crash_id !== null) {
                $query->where(['Deposits.crash_id' => $crash_id]);
            }
        } else {
            $query->where([
                'OR' => [
                    [
                        'Deposits.deposit_type' => 'source',
                        'Deposits.account_id' => $account_id,
                    ],
                    [
                        'Deposits.deposit_type' => 'crash',
                        'Deposits.crash_id IN' => $membershipIds,
                    ],
                ],
            ]);
            if ($crash_id !== null) {
                $query->where(['Deposits.crash_id' => $crash_id]);
            }
        }

        $filters = [
            'Systems.system_address' => $system_address,
            'Bodies.body_id' => $body_id,
            'Deposits.body_record_id' => $body_record_id,
            'Deposits.location' => $location_key,
            'Deposits.material' => $commodity,
            'Deposits.density' => $density,
            'Deposits.amount' => $amount,
        ];
        foreach ($filters as $field => $value) {
            if ($value !== null) {
                $query->where([$field => $value]);
            }
        }
        if ($system_name !== null) {
            $search = '%' . mb_strtolower($this->escapeLike($system_name)) . '%';
            $query->where(
                static function (
                    QueryExpression $expression,
                    SelectQuery $select,
                ) use ($search): QueryExpression {
                    $select->bind(':system_search', $search, 'string');

                    return $expression->add(
                        "LOWER(Systems.name) LIKE :system_search ESCAPE '!'",
                    );
                },
            );
        }
        if ($rigs !== null) {
            $query->where(['Deposits.rigs >=' => $rigs]);
        }

        return $query;
    }

    /**
     * @param string $value Search text.
     * @return string
     */
    private function escapeLike(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }
}
