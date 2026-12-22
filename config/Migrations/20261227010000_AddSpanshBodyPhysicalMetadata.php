<?php
declare(strict_types=1);

use Migrations\BaseMigration;

class AddSpanshBodyPhysicalMetadata extends BaseMigration
{
    /**
     * Add physical body properties from Spansh and plugin uploads.
     *
     * @return void
     */
    public function change(): void
    {
        $this->table('bodies')
            ->addColumn('gravity', 'float', ['null' => true])
            ->addColumn('surface_temperature', 'float', ['null' => true])
            ->addColumn('volcanism', 'string', [
                'limit' => 255,
                'null' => true,
            ])
            ->addColumn('radius', 'float', ['null' => true])
            ->update();
    }
}
