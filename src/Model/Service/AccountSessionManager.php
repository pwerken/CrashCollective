<?php
declare(strict_types=1);

namespace App\Model\Service;

use App\Model\Entity\Account;
use Cake\Core\Configure;
use Cake\ORM\TableRegistry;

/**
 * Manages browser sign-in, sign-out, and authenticated account state.
 *
 * The manager owns credential and session lifecycle rules. Cookie and CSRF
 * mechanics remain with the framework middleware.
 */
final class AccountSessionManager
{
    /**
     * Return the account available to the development browser.
     *
     * Real session authentication replaces this development-only resolution
     * in the account milestone.
     *
     * @return \App\Model\Entity\Account|null
     */
    public function currentAccount(): ?Account
    {
        $email = (string)Configure::read(
            'CrashCollective.developmentAccountEmail',
            '',
        );
        if ($email === '') {
            return null;
        }

        /** @var \App\Model\Table\AccountsTable $accounts */
        $accounts = TableRegistry::getTableLocator()->get('Accounts');
        $account = $accounts->find()
            ->where(['email' => $email])
            ->first();

        return $account;
    }
}
