<?php
declare(strict_types=1);

use Migrations\BaseMigration;

class RemoveEmptyLocationMaterialMarkers extends BaseMigration
{
    /**
     * Remove synthetic empty-set rows and require real material names.
     *
     * @return void
     */
    public function up(): void
    {
        $this->execute(
            'DELETE FROM location_materials WHERE material IS NULL',
        );
        $this->table('location_materials')
            ->changeColumn('material', 'string', [
                'limit' => 255,
                'null' => false,
            ])
            ->update();
    }

    /**
     * @return void
     */
    public function down(): void
    {
        $this->table('location_materials')
            ->changeColumn('material', 'string', [
                'limit' => 255,
                'null' => true,
            ])
            ->update();
    }
}
