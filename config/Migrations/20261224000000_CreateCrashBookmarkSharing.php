<?php
declare(strict_types=1);

use Migrations\BaseMigration;

class CreateCrashBookmarkSharing extends BaseMigration
{
    /**
     * Add crash copies and sharing rules.
     *
     * @return void
     */
    public function change(): void
    {
        $this->table('deposits')
            ->addColumn('crash_id', 'integer', ['null' => true])
            ->addForeignKey('crash_id', 'crashes', 'id', ['delete' => 'CASCADE'])
            ->update();

        $this->table('crash_share_settings', [
            'id' => false,
            'primary_key' => ['crash_id', 'account_id'],
        ])
            ->addColumn('crash_id', 'integer')
            ->addColumn('account_id', 'integer')
            ->addColumn('share_everything', 'boolean', ['default' => false])
            ->addColumn('attribution_override', 'boolean', ['null' => true])
            ->addForeignKey('crash_id', 'crashes', 'id', ['delete' => 'CASCADE'])
            ->addForeignKey('account_id', 'accounts', 'id', ['delete' => 'CASCADE'])
            ->create();

        $this->table('share_include_rules')
            ->addColumn('crash_id', 'integer')
            ->addColumn('account_id', 'integer')
            ->addColumn('target_type', 'string', ['limit' => 16])
            ->addColumn('system_address', 'biginteger', ['null' => true])
            ->addColumn('system_name', 'string', ['limit' => 255, 'null' => true])
            ->addColumn('body_record_id', 'integer', ['null' => true])
            ->addColumn('location_key', 'integer', ['null' => true])
            ->addColumn('source_deposit_id', 'integer', ['null' => true])
            ->addIndex(['crash_id', 'account_id'], [
                'name' => 'share_include_rules_member_lookup',
            ])
            ->addForeignKey(['crash_id', 'account_id'], 'crash_share_settings', [
                'crash_id',
                'account_id',
            ], ['delete' => 'CASCADE'])
            ->addForeignKey('body_record_id', 'bodies', 'id', [
                'delete' => 'CASCADE',
            ])
            ->addForeignKey('source_deposit_id', 'deposits', 'id', [
                'delete' => 'CASCADE',
            ])
            ->create();

        $this->table('crash_deposit_sources')
            ->addColumn('crash_id', 'integer')
            ->addColumn('source_deposit_id', 'integer')
            ->addColumn('crash_deposit_id', 'integer')
            ->addIndex(['crash_id', 'source_deposit_id'], [
                'name' => 'crash_deposit_sources_unique',
                'unique' => true,
            ])
            ->addForeignKey('crash_id', 'crashes', 'id', ['delete' => 'CASCADE'])
            ->addForeignKey('source_deposit_id', 'deposits', 'id', [
                'delete' => 'CASCADE',
            ])
            ->addForeignKey('crash_deposit_id', 'deposits', 'id', [
                'delete' => 'CASCADE',
            ])
            ->create();
    }
}
