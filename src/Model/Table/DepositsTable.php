<?php
declare(strict_types=1);

namespace App\Model\Table;

use App\Model\Entity\Deposit;
use Cake\ORM\Table;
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
                'source_updated_at',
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
}
