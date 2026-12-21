<?php
declare(strict_types=1);

use Migrations\BaseMigration;

class CreateSourceBookmarkDeletions extends BaseMigration
{
    /**
     * Retain stable server IDs after deleting source bookmark data.
     *
     * @return void
     */
    public function change(): void
    {
        $this->table('source_bookmark_deletions')
            ->addColumn('account_id', 'integer')
            ->addColumn('plugin_deposit_id', 'integer')
            ->addColumn('deposit_id', 'integer')
            ->addColumn('created_at', 'datetime')
            ->addIndex(
                ['account_id', 'plugin_deposit_id'],
                ['unique' => true, 'name' => 'source_bookmark_deletions_plugin_unique'],
            )
            ->addIndex(
                ['deposit_id'],
                ['unique' => true, 'name' => 'source_bookmark_deletions_deposit_unique'],
            )
            ->addForeignKey('account_id', 'accounts', 'id', ['delete' => 'CASCADE'])
            ->create();
    }
}
