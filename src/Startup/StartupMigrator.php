<?php
declare(strict_types=1);

namespace App\Startup;

use Cake\Cache\Cache;
use Cake\Core\Configure;
use Cake\Database\Driver\Sqlite;
use Cake\Datasource\ConnectionManager;
use Migrations\Migrations;
use RuntimeException;

class StartupMigrator
{
    /**
     * @param \Migrations\Migrations|null $migrations Migration service override.
     */
    public function __construct(private ?Migrations $migrations = null)
    {
    }

    /**
     * Run pending migrations after preparing the persistent paths.
     *
     * @return void
     */
    public function run(): void
    {
        $this->ensurePersistentPathsExist();

        $connection = (string)Configure::read('Migrations.startup.connection', 'default');
        $source = (string)Configure::read('Migrations.startup.source', 'Migrations');
        $migrations = $this->migrations ?? new Migrations([
            'connection' => $connection,
            'source' => $source,
        ]);

        if (!$migrations->migrate()) {
            throw new RuntimeException('Database migration failed. The application cannot start.');
        }
        if (!$migrations->seed(['seed' => 'Materials'])) {
            throw new RuntimeException(
                'Material catalogue seed failed. The application cannot start.',
            );
        }
        if ($this->migrations === null) {
            $queueMigrations = new Migrations([
                'connection' => $connection,
                'plugin' => 'Queue',
            ]);
            if (!$queueMigrations->migrate()) {
                throw new RuntimeException(
                    'Queue migration failed. The application cannot start.',
                );
            }
        }

        Cache::clear('_cake_model_');
    }

    /**
     * Create persistent paths before SQLite opens its database file.
     *
     * @return void
     */
    private function ensurePersistentPathsExist(): void
    {
        $this->ensureDirectoryExists(DATA_DIR);

        $connection = (string)Configure::read('Migrations.startup.connection', 'default');
        $config = ConnectionManager::getConfig($connection);
        $scheme = $config['scheme'] ?? null;
        $driver = $config['driver'] ?? null;
        $database = $config['database'] ?? null;
        $usesSqlite = $scheme === 'sqlite' || $driver === Sqlite::class;

        if ($usesSqlite && is_string($database) && $database !== '' && $database !== ':memory:') {
            $this->ensureDirectoryExists(dirname($database));
        }
    }

    /**
     * Create a persistent directory or abort startup.
     *
     * @param string $path Directory path.
     * @return void
     */
    private function ensureDirectoryExists(string $path): void
    {
        if (is_dir($path)) {
            return;
        }

        if (!mkdir($path, 0770, true) && !is_dir($path)) {
            throw new RuntimeException(sprintf('Unable to create persistent data directory "%s".', $path));
        }
    }
}
