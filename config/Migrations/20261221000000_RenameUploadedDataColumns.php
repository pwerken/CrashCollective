<?php
declare(strict_types=1);

use Migrations\BaseMigration;

class RenameUploadedDataColumns extends BaseMigration
{
    public function change(): void
    {
        $this->table('bodies')
            ->renameColumn('system_name', 'system')
            ->renameColumn('name', 'body')
            ->update();

        $this->table('deposits')
            ->renameColumn('location_key', 'location')
            ->renameColumn('attribution', 'commander')
            ->renameColumn('commodity', 'material')
            ->renameColumn('source_updated_at', 'updated_at')
            ->update();
    }
}
