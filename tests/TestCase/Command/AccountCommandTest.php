<?php
declare(strict_types=1);

namespace App\Test\TestCase\Command;

use Cake\Console\TestSuite\ConsoleIntegrationTestTrait;
use Cake\TestSuite\TestCase;

class AccountCommandTest extends TestCase
{
    use ConsoleIntegrationTestTrait;

    protected array $fixtures = ['app.AccountCommandAccounts'];

    public function testAccountDefaultsToList(): void
    {
        $this->exec('account');

        $this->assertExitCode(0);
        $this->assertOutputContains('ID');
        $this->assertOutputContains('Commander');
        $this->assertOutputContains('Account Command Commander');
        $this->assertOutputContains('no');
    }

    public function testExplicitListActionShowsAccounts(): void
    {
        $this->exec('account list');

        $this->assertExitCode(0);
        $this->assertOutputContains('Account Command Commander');
    }
}
