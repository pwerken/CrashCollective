<?php
declare(strict_types=1);

use Migrations\BaseMigration;

class RemoveRedundantBodySystemFields extends BaseMigration
{
    /**
     * Remove duplicated system identity from bodies.
     *
     * @return void
     */
    public function change(): void
    {
        $this->table('bodies')
            ->removeColumn('system_address')
            ->removeColumn('system')
            ->update();
    }
}
