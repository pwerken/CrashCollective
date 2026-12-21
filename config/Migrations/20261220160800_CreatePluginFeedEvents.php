<?php
declare(strict_types=1);

use Migrations\BaseMigration;

class CreatePluginFeedEvents extends BaseMigration
{
    /**
     * Create the account-scoped plugin change feed.
     *
     * @return void
     */
    public function change(): void
    {
        $this->table('plugin_feed_events')
            ->addColumn('account_id', 'integer')
            ->addColumn('revision', 'integer')
            ->addColumn('server_id', 'integer')
            ->addColumn('change_type', 'string', ['limit' => 16])
            ->addColumn('payload_snapshot', 'text')
            ->addColumn('created_at', 'datetime')
            ->addIndex(
                ['account_id', 'revision'],
                ['unique' => true, 'name' => 'plugin_feed_events_account_revision_unique'],
            )
            ->addIndex(
                ['account_id', 'server_id'],
                [
                    'unique' => true,
                    'name' => 'plugin_feed_events_account_server_unique',
                ],
            )
            ->addForeignKey('account_id', 'accounts', 'id', ['delete' => 'CASCADE'])
            ->create();
    }
}
