<?php
declare(strict_types=1);

use Migrations\BaseMigration;

class AddPluginDownloadsEnabled extends BaseMigration
{
    /**
     * Add the account download preference.
     *
     * @return void
     */
    public function change(): void
    {
        $this->table('accounts')
            ->addColumn('plugin_downloads_enabled', 'boolean', [
                'default' => true,
                'null' => false,
            ])
            ->update();
    }
}
