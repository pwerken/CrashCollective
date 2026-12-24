<?php
declare(strict_types=1);

namespace App\Test\Fixture;

use Cake\Database\Connection;
use Cake\Datasource\ConnectionManager;
use Cake\TestSuite\Fixture\TestFixture;

abstract class AbstractAccountsFixture extends TestFixture
{
    public string $table = 'accounts';

    /**
     * Reflect the migration-managed schema without configuring an ORM Table.
     *
     * @return void
     */
    public function init(): void
    {
        $connection = ConnectionManager::get($this->connection());
        assert($connection instanceof Connection);
        $this->_schema = $connection->getSchemaCollection()
            ->describe('accounts');
    }
}
