<?php
declare(strict_types=1);

use Migrations\BaseMigration;

class AddAccountAdminFlag extends BaseMigration
{
    /**
     * Store explicit site administrator grants on accounts.
     *
     * @return void
     */
    public function change(): void
    {
        $this->table('accounts')
            ->addColumn('is_admin', 'boolean', ['default' => false])
            ->update();
    }
}
