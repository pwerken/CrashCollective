<?php
declare(strict_types=1);

namespace App\Test\TestCase\Command;

use Cake\Console\TestSuite\ConsoleIntegrationTestTrait;
use Cake\Datasource\ConnectionManager;
use Cake\TestSuite\TestCase;

class AdminCommandTest extends TestCase
{
    use ConsoleIntegrationTestTrait;

    private const SUBJECT = 'admin-command-test';

    private int $accountId;

    protected function setUp(): void
    {
        parent::setUp();

        $connection = ConnectionManager::get('test');
        $connection->insert('accounts', [
            'frontier_subject' => self::SUBJECT,
            'commander_display_name' => 'Admin Command Commander',
            'plugin_feed_revision' => 0,
            'is_admin' => false,
            'created_at' => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s'),
        ]);
        $this->accountId = (int)$connection->selectQuery()
            ->select(['id'])
            ->from('accounts')
            ->where(['frontier_subject' => self::SUBJECT])
            ->execute()
            ->fetch('assoc')['id'];
    }

    protected function tearDown(): void
    {
        ConnectionManager::get('test')->delete('accounts', [
            'frontier_subject' => self::SUBJECT,
        ]);

        parent::tearDown();
    }

    public function testGrantAndRevokeAdministratorAccess(): void
    {
        $this->exec('admin grant ' . $this->accountId);

        $this->assertExitCode(0);
        $this->assertTrue($this->isAdmin());

        $this->exec('admin revoke ' . $this->accountId);

        $this->assertExitCode(0);
        $this->assertFalse($this->isAdmin());
    }

    public function testInvalidAccountIdFails(): void
    {
        $this->exec('admin grant invalid');

        $this->assertExitCode(1);
        $this->assertErrorContains('positive integer');
    }

    public function testMissingAccountFails(): void
    {
        $this->exec('admin grant 2147483647');

        $this->assertExitCode(1);
        $this->assertErrorContains('does not exist');
    }

    private function isAdmin(): bool
    {
        /** @var \App\Model\Table\AccountsTable $accounts */
        $accounts = $this->getTableLocator()->get('Accounts');

        return (bool)$accounts->get($this->accountId)->is_admin;
    }
}
