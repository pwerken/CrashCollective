<?php
declare(strict_types=1);

namespace App\Test\TestCase\Startup;

use App\Security\PluginKeyDigest;
use App\Startup\DevelopmentAccessInitializer;
use Cake\Core\Configure;
use Cake\Datasource\ConnectionManager;
use Cake\TestSuite\TestCase;
use RuntimeException;

class DevelopmentAccessInitializerTest extends TestCase
{
    private const ACCOUNT_EMAIL = 'initializer-development@example.test';

    protected function setUp(): void
    {
        parent::setUp();

        $this->clearConfiguration();
        ConnectionManager::get('test')->delete('accounts', ['email' => self::ACCOUNT_EMAIL]);
    }

    protected function tearDown(): void
    {
        ConnectionManager::get('test')->delete('accounts', ['email' => self::ACCOUNT_EMAIL]);
        $this->clearConfiguration();

        parent::tearDown();
    }

    public function testInitializerCreatesDevelopmentAccountWithDigest(): void
    {
        $pluginKey = 'development-initializer-test-key';
        $this->configureDevelopmentAccess($pluginKey);

        (new DevelopmentAccessInitializer())->run();

        $account = ConnectionManager::get('test')
            ->selectQuery()
            ->select(['email', 'commander_display_name', 'plugin_key_digest'])
            ->from('accounts')
            ->where(['email' => self::ACCOUNT_EMAIL])
            ->execute()
            ->fetch('assoc');

        $this->assertSame(self::ACCOUNT_EMAIL, $account['email']);
        $this->assertSame('Development Commander', $account['commander_display_name']);
        $this->assertSame(PluginKeyDigest::hash($pluginKey), $account['plugin_key_digest']);
        $this->assertNotSame($pluginKey, $account['plugin_key_digest']);
    }

    public function testInitializerUpdatesExistingDevelopmentKey(): void
    {
        $this->configureDevelopmentAccess('old-development-key');
        (new DevelopmentAccessInitializer())->run();
        $firstAccount = $this->findAccount();

        $this->configureDevelopmentAccess('new-development-key');
        (new DevelopmentAccessInitializer())->run();
        $secondAccount = $this->findAccount();

        $this->assertSame($firstAccount['id'], $secondAccount['id']);
        $this->assertSame(
            PluginKeyDigest::hash('new-development-key'),
            $secondAccount['plugin_key_digest'],
        );
    }

    public function testInitializerRejectsDevelopmentAccessOutsideDebugMode(): void
    {
        $this->configureDevelopmentAccess('development-key');
        Configure::write('debug', false);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Development access cannot be enabled outside debug mode.');

        (new DevelopmentAccessInitializer())->run();
    }

    public function testInitializerRejectsIncompleteDevelopmentAccess(): void
    {
        Configure::write('debug', true);
        Configure::write('CrashCollective.developmentPluginKey', 'development-key');
        Configure::write('CrashCollective.developmentAccountEmail', '');
        Configure::write('CrashCollective.developmentCommanderDisplayName', '');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage(
            'Development access requires an account email, commander name, and plugin key.',
        );

        (new DevelopmentAccessInitializer())->run();
    }

    private function configureDevelopmentAccess(string $pluginKey): void
    {
        Configure::write('debug', true);
        Configure::write('CrashCollective.developmentPluginKey', $pluginKey);
        Configure::write('CrashCollective.developmentAccountEmail', self::ACCOUNT_EMAIL);
        Configure::write(
            'CrashCollective.developmentCommanderDisplayName',
            'Development Commander',
        );
    }

    private function clearConfiguration(): void
    {
        Configure::write('debug', true);
        Configure::write('CrashCollective.developmentPluginKey', '');
        Configure::write('CrashCollective.developmentAccountEmail', '');
        Configure::write('CrashCollective.developmentCommanderDisplayName', '');
    }

    private function findAccount(): array
    {
        $account = ConnectionManager::get('test')
            ->selectQuery()
            ->select(['id', 'plugin_key_digest'])
            ->from('accounts')
            ->where(['email' => self::ACCOUNT_EMAIL])
            ->execute()
            ->fetch('assoc');

        $this->assertIsArray($account);

        return $account;
    }
}
