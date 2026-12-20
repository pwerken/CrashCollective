<?php
declare(strict_types=1);

use Migrations\BaseMigration;

class CreatePersistentBookmarkStorage extends BaseMigration
{
    public function change(): void
    {
        $this->table('accounts')
            ->addColumn('email', 'string', ['limit' => 320, 'null' => true])
            ->addColumn('password_hash', 'string', ['limit' => 255, 'null' => true])
            ->addColumn('attribution_enabled', 'boolean', ['default' => false])
            ->addColumn('commander_display_name', 'string', ['limit' => 255, 'null' => true])
            ->addColumn('plugin_key_ciphertext', 'text', ['null' => true])
            ->addColumn('plugin_key_digest', 'string', ['limit' => 255, 'null' => true])
            ->addColumn('plugin_key_issued_at', 'datetime', ['null' => true])
            ->addColumn('created_at', 'datetime')
            ->addColumn('updated_at', 'datetime')
            ->addIndex(['email'], ['unique' => true, 'name' => 'accounts_email_unique'])
            ->addIndex(
                ['plugin_key_digest'],
                ['unique' => true, 'name' => 'accounts_plugin_key_digest_unique'],
            )
            ->create();

        $this->table('bodies')
            ->addColumn('system_address', 'biginteger', ['null' => true])
            ->addColumn('system_name', 'string', ['limit' => 255])
            ->addColumn('body_id', 'integer', ['null' => true])
            ->addColumn('name', 'string', ['limit' => 255])
            ->addColumn('created_at', 'datetime')
            ->addColumn('updated_at', 'datetime')
            ->addIndex(['system_address', 'body_id'], ['name' => 'bodies_system_body_lookup'])
            ->addIndex(['system_name', 'name'], ['name' => 'bodies_system_name_lookup'])
            ->create();

        $this->table('deposits')
            ->addColumn('deposit_type', 'string', ['limit' => 16])
            ->addColumn('account_id', 'integer', ['null' => true])
            ->addColumn('crash_id', 'integer', ['null' => true])
            ->addColumn('plugin_deposit_id', 'integer', ['null' => true])
            ->addColumn('body_record_id', 'integer')
            ->addColumn('location_key', 'integer')
            ->addColumn('attribution', 'string', ['limit' => 255])
            ->addColumn('latitude', 'float', ['null' => true])
            ->addColumn('longitude', 'float', ['null' => true])
            ->addColumn('heading', 'float', ['null' => true])
            ->addColumn('planet_radius', 'integer', ['null' => true])
            ->addColumn('commodity', 'string', ['limit' => 255, 'null' => true])
            ->addColumn('rigs', 'integer', ['null' => true])
            ->addColumn('amount', 'string', ['limit' => 255, 'null' => true])
            ->addColumn('density', 'string', ['limit' => 255, 'null' => true])
            ->addColumn('terrain', 'string', ['limit' => 255, 'null' => true])
            ->addColumn('depleted', 'boolean', ['null' => true])
            ->addColumn('depleted_at', 'datetime', ['null' => true])
            ->addColumn('mined_again_at', 'datetime', ['null' => true])
            ->addColumn('marked_at', 'datetime', ['null' => true])
            ->addColumn('source_updated_at', 'datetime', ['null' => true])
            ->addColumn('received_at', 'datetime')
            ->addColumn('payload_snapshot', 'text', ['null' => true])
            ->addColumn('removed_at', 'datetime', ['null' => true])
            ->addColumn('created_at', 'datetime')
            ->addIndex(
                ['account_id', 'plugin_deposit_id'],
                ['unique' => true, 'name' => 'deposits_account_plugin_unique'],
            )
            ->addIndex(['body_record_id'], ['name' => 'deposits_body_lookup'])
            ->addIndex(['crash_id'], ['name' => 'deposits_crash_lookup'])
            ->addForeignKey('account_id', 'accounts', 'id', ['delete' => 'CASCADE'])
            ->addForeignKey('body_record_id', 'bodies', 'id', ['delete' => 'RESTRICT'])
            ->create();
    }
}
