<?php
declare(strict_types=1);

use Migrations\BaseMigration;

class RemoveOrphanCrashMemberships extends BaseMigration
{
    /**
     * Remove stale local memberships left by repeated seed cleanup.
     *
     * @return void
     */
    public function up(): void
    {
        $this->execute(
            'DELETE FROM crash_memberships '
            . 'WHERE crash_id NOT IN (SELECT id FROM crashes)',
        );
    }

    /**
     * Irreversibly remove orphaned rows.
     *
     * @return void
     */
    public function down(): void
    {
    }
}
