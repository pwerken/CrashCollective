<?php
declare(strict_types=1);

use Migrations\BaseMigration;

class DropSourceBookmarkDeletions extends BaseMigration
{
    /**
     * Drop the removed stable-ID mapping from upgraded databases.
     *
     * @return void
     */
    public function change(): void
    {
        if ($this->hasTable('source_bookmark_deletions')) {
            $this->table('source_bookmark_deletions')->drop()->save();
        }
    }
}
