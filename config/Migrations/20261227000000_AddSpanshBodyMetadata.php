<?php
declare(strict_types=1);

use Migrations\BaseMigration;

class AddSpanshBodyMetadata extends BaseMigration
{
    /**
     * Store explicit Spansh body metadata.
     *
     * @return void
     */
    public function change(): void
    {
        $this->table('bodies')
            ->addColumn('planet_type', 'string', [
                'limit' => 255,
                'null' => true,
            ])
            ->addColumn('location_count', 'integer', ['null' => true])
            ->addColumn('spansh_checked_at', 'datetime', ['null' => true])
            ->update();
    }
}
