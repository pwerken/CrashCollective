<?php
declare(strict_types=1);

namespace App\Model\Service;

use App\Model\Entity\Account;
use App\Model\Integration\FrontierIdentityProvider;
use App\Model\Table\AccountsTable;
use Cake\ORM\TableRegistry;

/**
 * Completes Frontier sign-in and returns its local account.
 */
final class FrontierAccountService
{
    private AccountsTable $accounts;

    /**
     * @param \App\Model\Integration\FrontierIdentityProvider $provider Frontier
     *        identity provider.
     */
    public function __construct(
        private FrontierIdentityProvider $provider,
    ) {
        /** @var \App\Model\Table\AccountsTable $accounts */
        $accounts = TableRegistry::getTableLocator()->get('Accounts');
        $this->accounts = $accounts;
    }

    /**
     * Sign in and return the existing or newly created account.
     *
     * @param string $authorizationCode Provider authorization code.
     * @param string $state Opaque authorization state.
     * @param string $codeVerifier PKCE code verifier.
     * @return \App\Model\Entity\Account
     */
    public function signIn(
        string $authorizationCode,
        string $state,
        string $codeVerifier,
    ): Account {
        $claims = $this->provider->exchange(
            $authorizationCode,
            $state,
            $codeVerifier,
        );

        return $this->accounts->getConnection()->transactional(
            function () use ($claims): Account {
                $account = $this->accounts->find()
                    ->where(['frontier_subject' => $claims->subject])
                    ->first();
                if ($account instanceof Account) {
                    return $account;
                }
                $account = $this->accounts->newEntity(
                    ['frontier_subject' => $claims->subject],
                    [
                        'accessibleFields' => [
                            'frontier_subject' => true,
                        ],
                    ],
                );

                return $this->accounts->saveOrFail($account);
            },
        );
    }
}
