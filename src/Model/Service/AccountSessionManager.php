<?php
declare(strict_types=1);

namespace App\Model\Service;

use App\Model\Entity\Account;
use Cake\Http\Session;
use Cake\ORM\TableRegistry;

/**
 * Manages browser sign-in, sign-out, and authenticated account state.
 *
 * The manager owns credential and session lifecycle rules. Cookie and CSRF
 * mechanics remain with the framework middleware.
 */
final class AccountSessionManager
{
    private const ACCOUNT_ID_KEY = 'CrashCollective.account_id';

    /**
     * @param \Cake\Http\Session $session Current request session.
     */
    public function __construct(
        private Session $session,
    ) {
    }

    /**
     * Return the account stored in the current browser session.
     *
     * @return \App\Model\Entity\Account|null
     */
    public function currentAccount(): ?Account
    {
        $accountId = $this->session->read(self::ACCOUNT_ID_KEY);
        if (!is_int($accountId) || $accountId < 1) {
            if (is_numeric($accountId) && (int)$accountId > 0) {
                $accountId = (int)$accountId;
            } else {
                return null;
            }
        }

        /** @var \App\Model\Table\AccountsTable $accounts */
        $accounts = TableRegistry::getTableLocator()->get('Accounts');

        return $accounts->find()
            ->where(['Accounts.id' => $accountId])
            ->first();
    }

    /**
     * Start a fresh session for an account.
     *
     * @param \App\Model\Entity\Account $account Authenticated account.
     * @return void
     */
    public function signIn(Account $account): void
    {
        $this->session->renew();
        $this->session->write(self::ACCOUNT_ID_KEY, $account->id);
    }

    /**
     * Destroy the current browser session.
     *
     * @return void
     */
    public function signOut(): void
    {
        $this->session->destroy();
    }
}
