<?php
declare(strict_types=1);

use Migrations\BaseMigration;

class CreateCrashJoinFlow extends BaseMigration
{
    /**
     * Create crash join settings, tokens, and requests.
     *
     * @return void
     */
    public function change(): void
    {
        $this->table('crash_join_settings', [
            'id' => false,
            'primary_key' => 'crash_id',
        ])
            ->addColumn('crash_id', 'integer')
            ->addColumn('link_enabled', 'boolean', ['default' => false])
            ->addColumn('link_requires_approval', 'boolean', ['default' => false])
            ->addColumn(
                'public_join_requires_approval',
                'boolean',
                ['default' => false],
            )
            ->addForeignKey('crash_id', 'crashes', 'id', ['delete' => 'CASCADE'])
            ->create();

        $this->table('crash_join_tokens')
            ->addColumn('crash_id', 'integer')
            ->addColumn('token_type', 'string', ['limit' => 8])
            ->addColumn('token_digest', 'string', ['limit' => 64])
            ->addColumn('created_by', 'integer')
            ->addColumn('use_policy', 'string', ['limit' => 16])
            ->addColumn('expires_at', 'datetime', ['null' => true])
            ->addColumn('created_at', 'datetime')
            ->addIndex(['token_digest'], [
                'name' => 'crash_join_tokens_digest_unique',
                'unique' => true,
            ])
            ->addIndex(['crash_id'], [
                'name' => 'crash_join_tokens_crash_lookup',
            ])
            ->addForeignKey('crash_id', 'crashes', 'id', ['delete' => 'CASCADE'])
            ->addForeignKey('created_by', 'accounts', 'id', ['delete' => 'CASCADE'])
            ->create();

        $this->table('crash_join_requests')
            ->addColumn('crash_id', 'integer')
            ->addColumn('account_id', 'integer')
            ->addColumn('join_method', 'string', ['limit' => 8])
            ->addColumn('join_token_id', 'integer', ['null' => true])
            ->addColumn('status', 'string', ['limit' => 16])
            ->addColumn('requested_at', 'datetime')
            ->addColumn('decided_at', 'datetime', ['null' => true])
            ->addColumn('decided_by', 'integer', ['null' => true])
            ->addIndex(['crash_id', 'status'], [
                'name' => 'crash_join_requests_crash_status',
            ])
            ->addIndex(['account_id'], [
                'name' => 'crash_join_requests_account_lookup',
            ])
            ->addForeignKey('crash_id', 'crashes', 'id', ['delete' => 'CASCADE'])
            ->addForeignKey('account_id', 'accounts', 'id', ['delete' => 'CASCADE'])
            ->addForeignKey('join_token_id', 'crash_join_tokens', 'id', [
                'delete' => 'SET_NULL',
            ])
            ->addForeignKey('decided_by', 'accounts', 'id', [
                'delete' => 'SET_NULL',
            ])
            ->create();
    }
}
