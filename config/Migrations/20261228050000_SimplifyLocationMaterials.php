<?php
declare(strict_types=1);

use Migrations\BaseMigration;

class SimplifyLocationMaterials extends BaseMigration
{
    /**
     * Remove fields represented by material_key or not required for state.
     *
     * @return void
     */
    public function up(): void
    {
        $this->table('location_materials')
            ->removeColumn('material')
            ->removeColumn('created_at')
            ->update();
    }

    /**
     * @return void
     */
    public function down(): void
    {
        $this->table('location_materials')
            ->addColumn('material', 'string', [
                'limit' => 255,
                'null' => true,
            ])
            ->addColumn('created_at', 'datetime', [
                'null' => true,
            ])
            ->update();
        $this->execute(
            'UPDATE location_materials '
            . 'SET material = material_key, created_at = updated_at',
        );
        $this->table('location_materials')
            ->changeColumn('material', 'string', [
                'limit' => 255,
                'null' => false,
            ])
            ->changeColumn('created_at', 'datetime', [
                'null' => false,
            ])
            ->update();
    }
}
