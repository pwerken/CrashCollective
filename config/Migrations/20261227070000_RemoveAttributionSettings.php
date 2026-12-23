<?php
declare(strict_types=1);

use Migrations\BaseMigration;

class RemoveAttributionSettings extends BaseMigration
{
    /**
     * Remove server-side bookmark attribution preferences.
     *
     * @return void
     */
    public function change(): void
    {
        $accounts = $this->table('accounts');
        if ($accounts->hasColumn('attribution_enabled')) {
            $accounts
                ->removeColumn('attribution_enabled')
                ->update();
        }

        $settings = $this->table('crash_share_settings');
        if ($settings->hasColumn('attribution_override')) {
            $settings
                ->removeColumn('attribution_override')
                ->update();
        }
    }
}
