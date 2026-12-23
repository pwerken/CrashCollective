<?php
declare(strict_types=1);

use Migrations\BaseMigration;

class RequireResolvedBodyIdentity extends BaseMigration
{
    /**
     * Make resolved system and body identity mandatory.
     *
     * @return void
     */
    public function change(): void
    {
        $this->execute(
            'DELETE FROM deposits WHERE body_record_id IN ('
            . 'SELECT id FROM bodies WHERE system_address IS NULL '
            . 'OR body_id IS NULL OR radius IS NULL OR system_id IS NULL'
            . ')',
        );
        $this->execute(
            'DELETE FROM bodies WHERE system_address IS NULL '
            . 'OR body_id IS NULL OR radius IS NULL OR system_id IS NULL',
        );
        $this->execute(
            'DELETE FROM systems WHERE system_address IS NULL',
        );
        $this->table('systems')
            ->changeColumn('system_address', 'biginteger', ['null' => false])
            ->update();
        $this->table('bodies')
            ->changeColumn('system_address', 'biginteger', ['null' => false])
            ->changeColumn('body_id', 'integer', ['null' => false])
            ->changeColumn('radius', 'float', ['null' => false])
            ->changeColumn('system_id', 'integer', ['null' => false])
            ->update();
        $deposits = $this->table('deposits');
        if ($deposits->hasColumn('planet_radius')) {
            $deposits
                ->removeColumn('planet_radius')
                ->update();
        }
    }
}
