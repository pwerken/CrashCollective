<?php
declare(strict_types=1);

use Migrations\BaseMigration;

class CreateLocationMaterials extends BaseMigration
{
    /**
     * Store private plugin-owned location materials and unresolved sets.
     *
     * @return void
     */
    public function change(): void
    {
        $this->table('accounts')
            ->addColumn('plugin_seen_revision', 'integer', ['default' => 0])
            ->update();

        $this->table('location_materials')
            ->addColumn('account_id', 'integer')
            ->addColumn('body_record_id', 'integer')
            ->addColumn('location_key', 'integer')
            ->addColumn('material_key', 'string', ['limit' => 255])
            ->addColumn('material', 'string', [
                'limit' => 255,
                'null' => true,
            ])
            ->addColumn('saved_at', 'datetime')
            ->addColumn('revision', 'integer')
            ->addColumn('deleted', 'boolean', ['default' => false])
            ->addColumn('created_at', 'datetime')
            ->addColumn('updated_at', 'datetime')
            ->addIndex([
                'account_id',
                'body_record_id',
                'location_key',
                'material_key',
            ], [
                'name' => 'location_materials_set_material_unique',
                'unique' => true,
            ])
            ->addIndex(
                ['account_id', 'revision'],
                ['name' => 'location_materials_account_revision'],
            )
            ->addForeignKey('account_id', 'accounts', 'id', [
                'delete' => 'CASCADE',
            ])
            ->addForeignKey('body_record_id', 'bodies', 'id', [
                'delete' => 'RESTRICT',
            ])
            ->create();

        $this->table('pending_location_materials')
            ->addColumn('account_id', 'integer')
            ->addColumn('system_name', 'string', ['limit' => 255])
            ->addColumn('body_name', 'string', ['limit' => 255])
            ->addColumn('location_key', 'integer')
            ->addColumn('payload_snapshot', 'text')
            ->addColumn('saved_at', 'datetime')
            ->addColumn('status', 'string', ['limit' => 16])
            ->addColumn('processing_job_id', 'integer', ['null' => true])
            ->addColumn('claimed_at', 'datetime', ['null' => true])
            ->addColumn('version', 'integer', ['default' => 1])
            ->addColumn('last_error', 'text', ['null' => true])
            ->addColumn('resolution_attempts', 'integer', ['default' => 0])
            ->addColumn('received_at', 'datetime')
            ->addColumn('created_at', 'datetime')
            ->addColumn('updated_at', 'datetime')
            ->addIndex([
                'account_id',
                'system_name',
                'body_name',
                'location_key',
            ], [
                'name' => 'pending_location_materials_identity_unique',
                'unique' => true,
            ])
            ->addForeignKey('account_id', 'accounts', 'id', [
                'delete' => 'CASCADE',
            ])
            ->create();
    }
}
