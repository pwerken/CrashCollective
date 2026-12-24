<?php
declare(strict_types=1);

use Migrations\BaseMigration;

class AddPendingUploadClaims extends BaseMigration
{
    /**
     * Record which queue job owns a pending upload.
     *
     * @return void
     */
    public function change(): void
    {
        $this->table('pending_source_deposits')
            ->addColumn('processing_job_id', 'integer', ['null' => true])
            ->addColumn('claimed_at', 'datetime', ['null' => true])
            ->update();
    }
}
