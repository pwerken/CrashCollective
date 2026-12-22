<?php
declare(strict_types=1);

namespace App\Model\Service;

use App\Model\Entity\Account;
use App\Security\PluginKeyCipher;
use App\Security\PluginKeyDigest;
use Cake\Chronos\Chronos;
use Cake\ORM\TableRegistry;
use Cake\Utility\Security;
use DateTimeInterface;
use LogicException;

/**
 * Issues, reveals, rotates, and revokes account plugin access keys.
 *
 * The manager owns key lifecycle transactions and digest storage. It uses
 * encryption and lookup helpers but never logs plaintext keys.
 */
final class PluginKeyManager
{
    /**
     * Return the current key without changing it.
     *
     * @param \App\Model\Entity\Account $account Authenticated account.
     * @return array{access_key: string, issued_at: string}|null
     */
    public function current(Account $account): ?array
    {
        if (
            $account->plugin_key_ciphertext === null
            && $account->plugin_key_digest === null
            && $account->plugin_key_issued_at === null
        ) {
            return null;
        }
        if (
            $account->plugin_key_ciphertext === null
            || $account->plugin_key_digest === null
            || $account->plugin_key_issued_at === null
        ) {
            throw new LogicException('The stored plugin key fields are inconsistent.');
        }

        return [
            'access_key' => PluginKeyCipher::decrypt(
                $account->plugin_key_ciphertext,
            ),
            'issued_at' => $account->plugin_key_issued_at->format(
                DateTimeInterface::ATOM,
            ),
        ];
    }

    /**
     * Issue or rotate the account key.
     *
     * @param \App\Model\Entity\Account $account Authenticated account.
     * @return array{
     *     access_key: string,
     *     issued_at: string,
     *     rotated: bool
     * }
     */
    public function rotate(Account $account): array
    {
        /** @var \App\Model\Table\AccountsTable $accounts */
        $accounts = TableRegistry::getTableLocator()->get('Accounts');

        return $accounts->getConnection()->transactional(
            function () use ($account, $accounts): array {
                $rotated = $account->plugin_key_digest !== null;
                $pluginKey = 'cc_' . Security::randomString(64);
                $issuedAt = Chronos::now();

                $account->set(
                    'plugin_key_ciphertext',
                    PluginKeyCipher::encrypt($pluginKey),
                );
                $account->set('plugin_key_digest', PluginKeyDigest::hash($pluginKey));
                $account->set('plugin_key_issued_at', $issuedAt);
                $accounts->saveOrFail($account);

                return [
                    'access_key' => $pluginKey,
                    'issued_at' => $issuedAt->format(DateTimeInterface::ATOM),
                    'rotated' => $rotated,
                ];
            },
        );
    }

    /**
     * Revoke the account key.
     *
     * @param \App\Model\Entity\Account $account Authenticated account.
     * @return void
     */
    public function revoke(Account $account): void
    {
        if (
            $account->plugin_key_ciphertext === null
            && $account->plugin_key_digest === null
            && $account->plugin_key_issued_at === null
        ) {
            return;
        }

        /** @var \App\Model\Table\AccountsTable $accounts */
        $accounts = TableRegistry::getTableLocator()->get('Accounts');
        $accounts->getConnection()->transactional(
            function () use ($account, $accounts): void {
                $account->set('plugin_key_ciphertext', null);
                $account->set('plugin_key_digest', null);
                $account->set('plugin_key_issued_at', null);
                $accounts->saveOrFail($account);
            },
        );
    }
}
