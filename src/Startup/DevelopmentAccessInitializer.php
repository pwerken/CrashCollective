<?php
declare(strict_types=1);

namespace App\Startup;

use App\Security\PluginKeyDigest;
use Cake\Chronos\Chronos;
use Cake\Core\Configure;
use Cake\Datasource\ConnectionManager;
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
        $account = $connection->selectQuery()
            ->select(['id', 'commander_display_name', 'plugin_key_digest'])
            ->from('accounts')
            ->where(['email' => $email])
            ->execute()
            ->fetch('assoc');
        $digest = PluginKeyDigest::hash($pluginKey);
        $now = Chronos::now()->toDateTimeString();

        if ($account === false) {
            $connection->insert('accounts', [
                'email' => $email,
                'attribution_enabled' => false,
                'commander_display_name' => $commander,
                'plugin_key_digest' => $digest,
                'plugin_key_issued_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            return;
        }

        if (
            $account['commander_display_name'] === $commander
            && hash_equals($account['plugin_key_digest'] ?? '', $digest)
        ) {
            return;
        }

        $connection->update(
            'accounts',
            [
                'commander_display_name' => $commander,
                'plugin_key_digest' => $digest,
                'plugin_key_issued_at' => $now,
                'updated_at' => $now,
            ],
            ['id' => $account['id']],
        );
    }
}
