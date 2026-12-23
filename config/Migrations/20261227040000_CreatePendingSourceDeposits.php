<?php
declare(strict_types=1);

use Migrations\BaseMigration;

class CreatePendingSourceDeposits extends BaseMigration
{
    /**
     * Stage uploads that wait for body identity resolution.
     *
     * @return void
     */
    public function change(): void
    {
        $this->table('pending_source_deposits')
            ->addColumn('account_id', 'integer')
            ->addColumn('plugin_deposit_id', 'integer')
            ->addColumn('system_address', 'biginteger', ['null' => true])
            ->addColumn('system_name', 'string', ['limit' => 255])
            ->addColumn('body_id', 'integer', ['null' => true])
            ->addColumn('body_name', 'string', ['limit' => 255])
            ->addColumn('radius', 'float', ['null' => true])
            ->addColumn('payload_snapshot', 'text')
            ->addColumn('status', 'string', ['limit' => 16])
            ->addColumn('last_error', 'text', ['null' => true])
            ->addColumn('resolution_attempts', 'integer', ['default' => 0])
            ->addColumn('updated_at', 'datetime', ['null' => true])
            ->addColumn('received_at', 'datetime')
            ->addColumn('created_at', 'datetime')
            ->addIndex(['account_id', 'plugin_deposit_id'], [
                'name' => 'pending_source_deposits_account_plugin_unique',
                'unique' => true,
            ])
            ->addForeignKey('account_id', 'accounts', 'id', [
                'delete' => 'CASCADE',
            ])
            ->create();
    }
}
