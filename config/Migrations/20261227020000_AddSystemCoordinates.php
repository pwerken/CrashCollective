<?php
declare(strict_types=1);

use Migrations\BaseMigration;

class AddSystemCoordinates extends BaseMigration
{
    /**
     * Add canonical system records and coordinates.
     *
     * @return void
     */
    public function change(): void
    {
        $this->table('systems')
            ->addColumn('system_address', 'biginteger', ['null' => true])
            ->addColumn('name', 'string', ['limit' => 255])
            ->addColumn('coordinate_x', 'float', ['null' => true])
            ->addColumn('coordinate_y', 'float', ['null' => true])
            ->addColumn('coordinate_z', 'float', ['null' => true])
            ->addColumn('spansh_checked_at', 'datetime', ['null' => true])
            ->addIndex(['system_address'], [
                'name' => 'systems_address_unique',
                'unique' => true,
            ])
            ->addIndex(['name'], ['name' => 'systems_name_lookup'])
            ->create();

        $this->table('bodies')
            ->addColumn('system_id', 'integer', ['null' => true])
            ->addForeignKey('system_id', 'systems', 'id', [
                'delete' => 'RESTRICT',
            ])
            ->update();
    }
}
