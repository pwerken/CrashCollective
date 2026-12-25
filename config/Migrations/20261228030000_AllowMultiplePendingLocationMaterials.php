<?php
declare(strict_types=1);

use Migrations\BaseMigration;

class AllowMultiplePendingLocationMaterials extends BaseMigration
{
    /**
     * Allow one pending row for every unresolved seen-material version.
     *
     * @return void
     */
    public function up(): void
    {
        $table = $this->table('pending_location_materials');
        if ($table->hasIndex(['account_id', 'system_name', 'body_name', 'location_key'])) {
            $table->removeIndex([
                'account_id',
                'system_name',
                'body_name',
                'location_key',
            ])->update();
        }
        $table->addIndex([
            'account_id',
            'system_name',
            'body_name',
            'location_key',
            'saved_at',
        ], [
            'name' => 'pending_location_materials_identity_saved_at',
        ])->update();
    }

    /**
     * @return void
     */
    public function down(): void
    {
        throw new RuntimeException(
            'Pending seen-material versions cannot be collapsed safely.',
        );
    }
}
