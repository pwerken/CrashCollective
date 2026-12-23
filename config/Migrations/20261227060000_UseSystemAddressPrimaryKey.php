<?php
declare(strict_types=1);

use Migrations\BaseMigration;

class UseSystemAddressPrimaryKey extends BaseMigration
{
    /**
     * Replace the surrogate system ID with its address.
     *
     * @return void
     */
    public function change(): void
    {
        $this->table('bodies')
            ->dropForeignKey('system_id')
            ->addColumn('system_address', 'biginteger')
            ->update();
        $this->execute(
            'UPDATE bodies SET system_address = ('
            . 'SELECT system_address FROM systems '
            . 'WHERE systems.id = bodies.system_id'
            . ')',
        );
        $this->table('bodies')
            ->removeColumn('system_id')
            ->update();
        $this->table('systems_new', [
            'id' => false,
            'primary_key' => 'system_address',
        ])
            ->addColumn('system_address', 'biginteger')
            ->addColumn('name', 'string', ['limit' => 255])
            ->addColumn('coordinate_x', 'float', ['null' => true])
            ->addColumn('coordinate_y', 'float', ['null' => true])
            ->addColumn('coordinate_z', 'float', ['null' => true])
            ->addColumn('spansh_checked_at', 'datetime', ['null' => true])
            ->create();
        $this->execute(
            'INSERT INTO systems_new ('
            . 'system_address, name, coordinate_x, coordinate_y, '
            . 'coordinate_z, spansh_checked_at'
            . ') SELECT system_address, name, coordinate_x, coordinate_y, '
            . 'coordinate_z, spansh_checked_at FROM systems',
        );
        $this->table('systems')->drop()->save();
        $this->table('systems_new')->rename('systems')->save();
        $this->table('bodies')
            ->addForeignKey('system_address', 'systems', 'system_address', [
                'delete' => 'RESTRICT',
            ])
            ->update();
    }
}
