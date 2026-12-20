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
     * @param int $accountId Authenticated account ID.
     * @param \App\Model\Entity\Body $body Uploaded body identity.
     * @param array<string, mixed> $deposit Normalized deposit.
     * @param string $receivedAt Server receipt time.
     * @return \App\Model\Entity\Deposit
     */
    public function upsertSource(
        int $accountId,
        Body $body,
        array $deposit,
        string $receivedAt,
    ): Deposit {
        $source = $this->find()
            ->where([
                'account_id' => $accountId,
                'plugin_deposit_id' => $deposit['plugin_deposit_id'],
                'deposit_type' => 'source',
            ])
            ->first();
        $values = [
            'deposit_type' => 'source',
            'account_id' => $accountId,
            'crash_id' => null,
            'plugin_deposit_id' => $deposit['plugin_deposit_id'],
            'body_record_id' => $body->id,
            'location_key' => $deposit['location_key'],
            'attribution' => $deposit['attribution'],
            'latitude' => $deposit['latitude'],
            'longitude' => $deposit['longitude'],
            'heading' => $deposit['heading'],
            'planet_radius' => $deposit['planet_radius'],
            'commodity' => $deposit['commodity'],
            'rigs' => $deposit['rigs'],
            'amount' => $deposit['amount'],
            'density' => $deposit['density'],
            'terrain' => $deposit['terrain'],
            'depleted' => $deposit['depleted'],
            'depleted_at' => $deposit['depleted_at'],
            'mined_again_at' => $deposit['mined_again_at'],
            'marked_at' => $deposit['marked_at'],
            'source_updated_at' => $deposit['source_updated_at'],
            'received_at' => $receivedAt,
            'payload_snapshot' => $deposit['payload_snapshot'],
            'removed_at' => null,
        ];

        if ($source === null) {
            $values['created_at'] = $receivedAt;
            $source = $this->newEntity($values);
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
