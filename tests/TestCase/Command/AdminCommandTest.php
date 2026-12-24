<?php
declare(strict_types=1);

namespace App\Test\TestCase\Command;

use Cake\Console\TestSuite\ConsoleIntegrationTestTrait;
use Cake\TestSuite\TestCase;

class AdminCommandTest extends TestCase
{
    use ConsoleIntegrationTestTrait;

    private const ACCOUNT_ID = 900002;

    protected array $fixtures = ['app.AdminCommandAccounts'];

    public function testGrantAndRevokeAdministratorAccess(): void
    {
        $this->exec('admin grant ' . self::ACCOUNT_ID);

        $this->assertExitCode(0);
        $this->assertTrue($this->isAdmin());

        $this->exec('admin revoke ' . self::ACCOUNT_ID);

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

        return (bool)$accounts->get(self::ACCOUNT_ID)->is_admin;
    }
}
