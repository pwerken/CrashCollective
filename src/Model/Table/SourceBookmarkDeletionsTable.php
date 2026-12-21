<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\Table;

class SourceBookmarkDeletionsTable extends Table
{
    /**
     * @param array<string, mixed> $config Table configuration.
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('source_bookmark_deletions');
        $this->belongsTo('Accounts', ['foreignKey' => 'account_id']);
        $this->addBehavior('Timestamp', [
            'events' => [
                'Model.beforeSave' => [
                    'created_at' => 'new',
                ],
            ],
        ]);
    }

    /**
     * Remember the stable server ID for one deleted plugin source.
     *
     * @param int $accountId Account ID.
     * @param int $pluginDepositId RhinoSpotter deposit ID.
     * @param int $depositId Stable server deposit ID.
     * @return void
     */
    public function remember(int $accountId, int $pluginDepositId, int $depositId): void
    {
        $deletion = $this->newEntity([
            'account_id' => $accountId,
            'plugin_deposit_id' => $pluginDepositId,
            'deposit_id' => $depositId,
        ]);
        $this->saveOrFail($deletion);
    }

    /**
     * Consume the retained server ID when a plugin source is uploaded again.
     *
     * @param int $accountId Account ID.
     * @param int $pluginDepositId RhinoSpotter deposit ID.
     * @return int|null Stable server deposit ID.
     */
    public function consume(int $accountId, int $pluginDepositId): ?int
    {
        $deletion = $this->find()
            ->where([
                'account_id' => $accountId,
                'plugin_deposit_id' => $pluginDepositId,
            ])
            ->first();
        if ($deletion === null) {
            return null;
        }

        $depositId = (int)$deletion->deposit_id;
        $this->deleteOrFail($deletion);

        return $depositId;
    }
}
