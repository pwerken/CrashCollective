<?php
declare(strict_types=1);

use Migrations\BaseMigration;

class AddPendingUploadVersion extends BaseMigration
{
    /**
     * Version pending upload replacements.
     *
     * @return void
     */
    public function change(): void
    {
        $this->table('pending_source_deposits')
            ->addColumn('version', 'integer', ['default' => 1])
            ->update();
    }
}
