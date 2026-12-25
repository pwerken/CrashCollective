<?php
declare(strict_types=1);

use Migrations\BaseMigration;

class RemoveMaterialSortOrder extends BaseMigration
{
    /**
     * Remove the unused material display order.
     *
     * @return void
     */
    public function change(): void
    {
        $this->table('materials')
            ->removeIndexByName('materials_sort_order_unique')
            ->removeColumn('sort_order')
            ->update();
    }
}
