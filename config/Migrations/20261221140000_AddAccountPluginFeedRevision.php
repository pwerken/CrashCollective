<?php
declare(strict_types=1);

use Migrations\BaseMigration;

class AddAccountPluginFeedRevision extends BaseMigration
{
    /**
     * Add and initialize the account feed revision counter.
     *
     * @return void
     */
    public function up(): void
    {
        $this->table('accounts')
            ->addColumn('plugin_feed_revision', 'integer', ['default' => 0])
            ->update();

        $this->execute(
            'UPDATE accounts SET plugin_feed_revision = COALESCE('
            . '(SELECT MAX(plugin_feed_events.revision) FROM plugin_feed_events '
            . 'WHERE plugin_feed_events.account_id = accounts.id), 0)',
        );
    }

    /**
     * Remove the account feed revision counter.
     *
     * @return void
     */
    public function down(): void
    {
        $this->table('accounts')
            ->removeColumn('plugin_feed_revision')
            ->update();
    }
}
