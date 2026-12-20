<?php
declare(strict_types=1);

namespace App\Startup;

use App\Model\Table\AccountsTable;
use App\Security\PluginKeyDigest;
use Cake\Chronos\Chronos;
use Cake\Core\Configure;
use Cake\Datasource\ConnectionManager;
use Cake\ORM\TableRegistry;
use LogicException;
use RuntimeException;

class DevelopmentAccessInitializer
{
    /**
     * Create or update the configured development account.
     *
     * @return void
     */
    public function run(): void
    {
        $pluginKey = (string)Configure::read('CrashCollective.developmentPluginKey', '');
        $email = (string)Configure::read('CrashCollective.developmentAccountEmail', '');
        $commander = (string)Configure::read('CrashCollective.developmentCommanderDisplayName', '');
        $configured = array_filter([$pluginKey, $email, $commander], fn(string $value): bool => $value !== '');

        if ($configured === []) {
            return;
        }

        if (!Configure::read('debug')) {
            throw new RuntimeException('Development access cannot be enabled outside debug mode.');
        }

        if ($pluginKey === '' || $email === '' || $commander === '') {
            throw new RuntimeException(
                'Development access requires an account email, commander name, and plugin key.',
            );
        }

        $connectionName = (string)Configure::read('Migrations.startup.connection', 'default');
        $connection = ConnectionManager::get($connectionName);
        $digest = PluginKeyDigest::hash($pluginKey);
        $keyIssuedAt = Chronos::now()->toDateTimeString();
        $accounts = TableRegistry::getTableLocator()->get('Accounts', [
            'connection' => $connection,
        ]);
        if (!$accounts instanceof AccountsTable) {
            throw new LogicException('The Accounts model table is not configured.');
        }

        $accounts->storeDevelopmentAccess($email, $commander, $digest, $keyIssuedAt);
    }
}
