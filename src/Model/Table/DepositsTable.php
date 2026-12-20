<?php
declare(strict_types=1);

namespace App\Model\Table;

use App\Model\Entity\Body;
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

        $this->belongsTo('Accounts', [
            'foreignKey' => 'account_id',
        ]);
        $this->belongsTo('Bodies', [
            'foreignKey' => 'body_record_id',
        ]);
    }

    /**
     * Insert or update a source deposit.
     *
     * @param \App\Model\Entity\Body $body Uploaded body identity.
     * @param \App\Model\Entity\Deposit $uploadedDeposit Uploaded deposit.
     * @return \App\Model\Entity\Deposit
     */
    public function upsertSource(Body $body, Deposit $uploadedDeposit): Deposit
    {
        $source = $this->find()
            ->where([
                'account_id' => $uploadedDeposit->account_id,
                'plugin_deposit_id' => $uploadedDeposit->plugin_deposit_id,
                'deposit_type' => $uploadedDeposit->deposit_type,
            ])
            ->first();
        $values = $uploadedDeposit->extract([
            'deposit_type',
            'account_id',
            'crash_id',
            'plugin_deposit_id',
            'location_key',
            'attribution',
            'latitude',
            'longitude',
            'heading',
            'planet_radius',
            'commodity',
            'rigs',
            'amount',
            'density',
            'terrain',
            'depleted',
            'depleted_at',
            'mined_again_at',
            'marked_at',
            'source_updated_at',
            'received_at',
            'payload_snapshot',
            'removed_at',
        ]);
        $values += [
            'body_record_id' => $body->id,
        ];

        if ($source === null) {
            $values['created_at'] = $uploadedDeposit->received_at;
            $source = $this->patchEntity($uploadedDeposit, $values);
        } elseif ($source instanceof Deposit) {
            $source = $this->patchEntity($source, $values);
        } else {
            throw new LogicException('DepositsTable returned an unexpected entity.');
        }

        $saved = $this->saveOrFail($source);
        if (!$saved instanceof Deposit) {
            throw new LogicException('DepositsTable saved an unexpected entity.');
        }

        return $saved;
    }
}
