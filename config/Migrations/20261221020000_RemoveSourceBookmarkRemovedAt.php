<?php
declare(strict_types=1);

use Migrations\BaseMigration;

class RemoveSourceBookmarkRemovedAt extends BaseMigration
{
    /**
     * Remove the obsolete soft-deletion field.
     *
     * @return void
     */
    public function change(): void
    {
        $this->table('deposits')
            ->removeColumn('removed_at')
            ->update();
    }
}
