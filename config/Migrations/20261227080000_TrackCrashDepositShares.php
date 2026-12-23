<?php
declare(strict_types=1);

use Migrations\BaseMigration;

class TrackCrashDepositShares extends BaseMigration
{
    /**
     * Store every rule as an include rule and track source contributions.
     *
     * @return void
     */
    public function change(): void
    {
        $this->table('share_include_rules_new')
            ->addColumn('crash_id', 'integer')
            ->addColumn('account_id', 'integer')
            ->addColumn('target_type', 'string', ['limit' => 16])
            ->addColumn('system_address', 'biginteger', ['null' => true])
            ->addColumn('system_name', 'string', ['limit' => 255, 'null' => true])
            ->addColumn('body_record_id', 'integer', ['null' => true])
            ->addColumn('location_key', 'integer', ['null' => true])
            ->addColumn('source_deposit_id', 'integer', ['null' => true])
            ->addIndex(['crash_id', 'account_id'], [
                'name' => 'share_include_rules_member_lookup_new',
            ])
            ->addForeignKey('crash_id', 'crashes', 'id', [
                'delete' => 'CASCADE',
            ])
            ->addForeignKey('account_id', 'accounts', 'id', [
                'delete' => 'CASCADE',
            ])
            ->addForeignKey('body_record_id', 'bodies', 'id', [
                'delete' => 'CASCADE',
            ])
            ->addForeignKey('source_deposit_id', 'deposits', 'id', [
                'delete' => 'CASCADE',
            ])
            ->create();
        $this->execute(
            'INSERT INTO share_include_rules_new ('
            . 'id, crash_id, account_id, target_type, system_address, '
            . 'system_name, body_record_id, location_key, source_deposit_id'
            . ') SELECT id, crash_id, account_id, target_type, system_address, '
            . 'system_name, body_record_id, location_key, source_deposit_id '
            . 'FROM share_include_rules',
        );
        $this->execute(
            'INSERT INTO share_include_rules_new (crash_id, account_id, target_type) '
            . "SELECT crash_id, account_id, 'everything' "
            . 'FROM crash_share_settings WHERE share_everything = 1',
        );
        $this->table('share_include_rules')->drop()->save();
        $this->table('share_include_rules_new')
            ->rename('share_include_rules')
            ->save();
        $this->execute(
            'CREATE UNIQUE INDEX share_include_rules_one_everything '
            . 'ON share_include_rules (crash_id, account_id) '
            . "WHERE target_type = 'everything'",
        );
        $this->table('crash_share_settings')->drop()->save();

        $this->table('crash_deposit_shares', [
            'id' => false,
            'primary_key' => ['source_deposit_id', 'crash_id'],
        ])
            ->addColumn('source_deposit_id', 'integer')
            ->addColumn('crash_id', 'integer')
            ->addColumn('crash_deposit_id', 'integer')
            ->addColumn('share_include_rule_id', 'integer')
            ->addIndex(['crash_id', 'share_include_rule_id'], [
                'name' => 'crash_deposit_shares_rule_lookup',
            ])
            ->addIndex(['crash_deposit_id'], [
                'name' => 'crash_deposit_shares_copy_lookup',
            ])
            ->addForeignKey('source_deposit_id', 'deposits', 'id', [
                'delete' => 'CASCADE',
            ])
            ->addForeignKey('crash_id', 'crashes', 'id', [
                'delete' => 'CASCADE',
            ])
            ->addForeignKey('crash_deposit_id', 'deposits', 'id', [
                'delete' => 'CASCADE',
            ])
            ->addForeignKey('share_include_rule_id', 'share_include_rules', 'id', [
                'delete' => 'CASCADE',
            ])
            ->create();
        $this->execute(
            'INSERT OR IGNORE INTO crash_deposit_shares ('
            . 'source_deposit_id, crash_id, crash_deposit_id, '
            . 'share_include_rule_id'
            . ') SELECT source.id, copy.crash_id, MIN(copy.id), MIN(rule.id) '
            . 'FROM deposits source '
            . 'JOIN share_include_rules rule '
            . 'ON rule.crash_id IN ('
            . 'SELECT crash_id FROM crash_memberships '
            . 'WHERE account_id = source.account_id'
            . ') '
            . 'AND rule.account_id = source.account_id '
            . 'JOIN deposits copy '
            . 'ON copy.deposit_type = \'crash\' '
            . 'AND copy.crash_id = rule.crash_id '
            . 'AND copy.body_record_id = source.body_record_id '
            . 'AND LOWER(COALESCE(copy.material, \'\')) = '
            . 'LOWER(COALESCE(source.material, \'\')) '
            . 'AND copy.latitude = source.latitude '
            . 'AND copy.longitude = source.longitude '
            . 'JOIN bodies body ON body.id = source.body_record_id '
            . 'LEFT JOIN systems system ON system.system_address = '
            . 'body.system_address '
            . "WHERE source.deposit_type = 'source' "
            . "AND (rule.target_type = 'everything' "
            . "OR (rule.target_type = 'source' "
            . 'AND rule.source_deposit_id = source.id) '
            . "OR (rule.target_type = 'body' "
            . 'AND rule.body_record_id = source.body_record_id) '
            . "OR (rule.target_type = 'location' "
            . 'AND rule.body_record_id = source.body_record_id '
            . 'AND rule.location_key = source.location) '
            . "OR (rule.target_type = 'system' "
            . 'AND rule.system_address = system.system_address)) '
            . 'GROUP BY source.id, copy.crash_id',
        );
    }
}
