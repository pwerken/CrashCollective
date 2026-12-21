<?php
declare(strict_types=1);

use Migrations\BaseMigration;

class AllowFractionalPlanetRadius extends BaseMigration
{
    /**
     * Store the numeric radius supplied by RhinoSpotter.
     *
     * @return void
     */
    public function change(): void
    {
        $this->table('deposits')
            ->changeColumn('planet_radius', 'float', ['null' => true])
            ->update();
    }
}
