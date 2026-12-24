<?php
declare(strict_types=1);

namespace App\Test\TestCase\Startup;

use App\Startup\StartupMigrator;
use Cake\Datasource\ConnectionManager;
use Cake\TestSuite\TestCase;
use Migrations\Migrations;
use RuntimeException;

class StartupMigratorTest extends TestCase
{
    public function testMigrationFailurePreventsStartup(): void
    {
        $migrations = new class extends Migrations {
            public function migrate(array $options = []): bool
            {
                return false;
            }
        };

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Database migration failed');

        (new StartupMigrator($migrations))->run();
    }

    public function testPersistedDataSurvivesAnotherStartup(): void
    {
        $database = TMP . 'startup-migrator-' . bin2hex(random_bytes(4)) . '.sqlite';
        $connectionName = 'startup_persistence';
        ConnectionManager::setConfig($connectionName, [
            'className' => 'Cake\Database\Connection',
            'driver' => 'Cake\Database\Driver\Sqlite',
            'database' => $database,
            'url' => null,
        ]);

        try {
            $runner = new StartupMigrator(new Migrations([
                'connection' => $connectionName,
                'source' => 'Migrations',
            ]));
            $runner->run();

            $connection = ConnectionManager::get($connectionName);
            $accountColumns = array_column(
                $connection->execute('PRAGMA table_info(accounts)')->fetchAll('assoc'),
                'name',
            );
            $this->assertContains('frontier_subject', $accountColumns);
            $this->assertNotContains('email', $accountColumns);
            $this->assertNotContains('password_hash', $accountColumns);
            $this->assertNotContains('attribution_enabled', $accountColumns);
            $sharingTables = array_column(
                $connection->execute(
                    "SELECT name FROM sqlite_master WHERE type = 'table' "
                    . "AND name IN ('crash_share_settings', "
                    . "'share_include_rules', 'crash_deposit_shares')",
                )->fetchAll('assoc'),
                'name',
            );
            $this->assertNotContains('crash_share_settings', $sharingTables);
            $this->assertNotContains('share_include_rules', $sharingTables);
            $this->assertContains('crash_deposit_shares', $sharingTables);
            $materialCount = (int)$connection
                ->execute('SELECT COUNT(*) AS count FROM materials')
                ->fetch('assoc')['count'];
            $this->assertSame(37, $materialCount);
            $contributionColumns = array_column(
                $connection
                    ->execute('PRAGMA table_info(crash_deposit_shares)')
                    ->fetchAll('assoc'),
                'name',
            );
            $this->assertNotContains(
                'share_include_rule_id',
                $contributionColumns,
            );
            $depositColumns = array_column(
                $connection->execute('PRAGMA table_info(deposits)')->fetchAll('assoc'),
                'type',
                'name',
            );
            $this->assertArrayNotHasKey('planet_radius', $depositColumns);
            $this->assertArrayNotHasKey('removed_at', $depositColumns);
            $table = $connection
                ->execute(
                    "SELECT name FROM sqlite_master WHERE type = 'table' "
                    . "AND name = 'frontier_identities'",
                )
                ->fetch('assoc');
            $this->assertFalse($table);

            $connection->insert('accounts', [
                'frontier_subject' => 'startup-retained-subject',
                'created_at' => '2026-12-20 00:00:00',
                'updated_at' => '2026-12-20 00:00:00',
            ]);
            $connection->insert('systems', [
                'system_address' => 1,
                'name' => 'Retained system',
            ]);
            $connection->insert('bodies', [
                'identity_key' => hash(
                    'sha256',
                    json_encode(['address', 1, 'body_id', 2], JSON_THROW_ON_ERROR),
                ),
                'body_id' => 2,
                'body' => 'Retained body',
                'radius' => 1500000.0,
                'system_address' => 1,
            ]);
            $connection->insert('deposits', [
                'deposit_type' => 'source',
                'account_id' => 1,
                'plugin_deposit_id' => 3,
                'body_record_id' => 1,
                'location' => 4,
                'commander' => 'CMDR Retained',
                'material' => 'Alexandrite',
                'density' => 'High',
                'amount' => 'Low',
                'received_at' => '2026-12-20 00:00:00',
                'payload_snapshot' => '{"unknown":"retained"}',
                'created_at' => '2026-12-20 00:00:00',
            ]);
            ConnectionManager::drop($connectionName);

            ConnectionManager::setConfig($connectionName, [
                'className' => 'Cake\Database\Connection',
                'driver' => 'Cake\Database\Driver\Sqlite',
                'database' => $database,
                'url' => null,
            ]);
            $runner->run();

            $result = ConnectionManager::get($connectionName)
                ->execute('SELECT payload_snapshot FROM deposits WHERE plugin_deposit_id = :id', [
                    'id' => 3,
                ])
                ->fetch('assoc');

            $this->assertSame('{"unknown":"retained"}', $result['payload_snapshot']);
            $materialCount = (int)ConnectionManager::get($connectionName)
                ->execute('SELECT COUNT(*) AS count FROM materials')
                ->fetch('assoc')['count'];
            $this->assertSame(37, $materialCount);
        } finally {
            ConnectionManager::drop($connectionName);
            if (file_exists($database)) {
                unlink($database);
            }
        }
    }
}
