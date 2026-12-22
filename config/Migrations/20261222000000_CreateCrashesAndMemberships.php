<?php
declare(strict_types=1);

use Migrations\BaseMigration;

class CreateCrashesAndMemberships extends BaseMigration
{
    /**
     * Create crash and membership records.
     *
     * @return void
     */
    public function change(): void
    {
        $this->table('crashes')
            ->addColumn('name', 'string', ['limit' => 255])
            ->addColumn('description', 'text', ['null' => true])
            ->addColumn('is_public', 'boolean', ['default' => false])
            ->addColumn('created_at', 'datetime')
            ->addColumn('updated_at', 'datetime')
            ->create();

        $this->table('crash_memberships', [
            'id' => false,
            'primary_key' => ['crash_id', 'account_id'],
        ])
            ->addColumn('crash_id', 'integer')
            ->addColumn('account_id', 'integer')
            ->addColumn('role', 'string', ['limit' => 16])
            ->addColumn('created_at', 'datetime')
            ->addIndex(
                ['account_id'],
                ['name' => 'crash_memberships_account_lookup'],
            )
            ->addForeignKey('crash_id', 'crashes', 'id', ['delete' => 'CASCADE'])
            ->addForeignKey('account_id', 'accounts', 'id', ['delete' => 'CASCADE'])
            ->create();
    }
}
