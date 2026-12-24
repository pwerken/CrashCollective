<?php
declare(strict_types=1);

use Migrations\BaseMigration;

class CreateMaterials extends BaseMigration
{
    /**
     * Store the RhinoSpotter material catalogue.
     *
     * @return void
     */
    public function change(): void
    {
        $this->table('materials')
            ->addColumn('name', 'string', ['limit' => 255])
            ->addColumn('abbreviation', 'string', ['limit' => 8])
            ->addColumn('category', 'string', ['limit' => 32])
            ->addColumn('sort_order', 'integer')
            ->addIndex(['name'], [
                'name' => 'materials_name_unique',
                'unique' => true,
            ])
            ->addIndex(['abbreviation'], [
                'name' => 'materials_abbreviation_unique',
                'unique' => true,
            ])
            ->addIndex(['sort_order'], [
                'name' => 'materials_sort_order_unique',
                'unique' => true,
            ])
            ->create();
    }
}
