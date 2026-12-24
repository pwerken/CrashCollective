<?php
declare(strict_types=1);

namespace App\Test\TestCase\Command;

use Cake\Console\TestSuite\ConsoleIntegrationTestTrait;
use Cake\Datasource\ConnectionManager;
use Cake\TestSuite\TestCase;

class AccountCommandTest extends TestCase
{
    use ConsoleIntegrationTestTrait;

    private const SUBJECT = 'account-command-test';

    protected function setUp(): void
    {
        parent::setUp();

        ConnectionManager::get('test')->insert('accounts', [
            'frontier_subject' => self::SUBJECT,
            'commander_display_name' => 'Account Command Commander',
            'plugin_feed_revision' => 0,
            'is_admin' => false,
            'created_at' => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s'),
        ]);
    }

    protected function tearDown(): void
    {
        ConnectionManager::get('test')->delete('accounts', [
            'frontier_subject' => self::SUBJECT,
        ]);

        parent::tearDown();
    }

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
