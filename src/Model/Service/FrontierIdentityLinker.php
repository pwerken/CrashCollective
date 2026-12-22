<?php
declare(strict_types=1);

namespace App\Model\Service;

use App\Model\Entity\Account;
use App\Model\Entity\FrontierIdentity;
use App\Model\Integration\FrontierIdentityClaims;
use App\Model\Integration\FrontierIdentityProvider;
use App\Model\Table\AccountsTable;
use App\Model\Table\FrontierIdentitiesTable;
use Cake\ORM\TableRegistry;

/**
 * Links a verified Frontier identity to a local account.
 *
 * The linker owns account selection, creation, and recovery constraints. It
 * does not implement the external OAuth protocol.
 */
final class FrontierIdentityLinker
{
    /**
     * @param \App\Model\Integration\FrontierIdentityProvider $provider Frontier
     *        identity-provider boundary.
     */
    public function __construct(
        private FrontierIdentityProvider $provider,
    ) {
    }

    /**
     * Sign in through the configured provider and return the linked account.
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

        return $this->linkIdentity($claims);
    }

    /**
     * Link provider claims to an account in one transaction.
     *
     * @param \App\Model\Integration\FrontierIdentityClaims $claims Provider
     *        claims.
     * @return \App\Model\Entity\Account
     */
    private function linkIdentity(FrontierIdentityClaims $claims): Account
    {
        /** @var \App\Model\Table\AccountsTable $accounts */
        $accounts = TableRegistry::getTableLocator()->get('Accounts');
        /** @var \App\Model\Table\FrontierIdentitiesTable $identities */
        $identities = TableRegistry::getTableLocator()->get('FrontierIdentities');

        return $accounts->getConnection()->transactional(
            fn(): Account => $this->linkInTransaction(
                $accounts,
                $identities,
                $claims,
            ),
        );
    }

    /**
     * Perform identity lookup and account selection inside the transaction.
     *
     * @param \App\Model\Table\AccountsTable $accounts Account table.
     * @param \App\Model\Table\FrontierIdentitiesTable $identities Frontier
     *        identity table.
     * @param \App\Model\Integration\FrontierIdentityClaims $claims Provider
     *        claims.
     * @return \App\Model\Entity\Account
     */
    private function linkInTransaction(
        AccountsTable $accounts,
        FrontierIdentitiesTable $identities,
        FrontierIdentityClaims $claims,
    ): Account {
        $identity = $identities->find()
            ->contain(['Accounts'])
            ->where(['FrontierIdentities.subject' => $claims->subject])
            ->first();

        if ($identity instanceof FrontierIdentity) {
            /** @var \App\Model\Entity\Account $account */
            $account = $identity->account;

            return $account;
        }

        $email = $claims->verifiedEmail();
        if ($email === null) {
            throw FrontierIdentityLinkingException::verifiedEmailRequired();
        }

        $account = $accounts->find()
            ->contain(['FrontierIdentities'])
            ->where(['Accounts.email' => $email])
            ->first();

        if ($account instanceof Account) {
            if ($account->frontier_identity instanceof FrontierIdentity) {
                throw FrontierIdentityLinkingException::accountAlreadyLinked();
            }

            $account = $accounts->patchEntity($account, [
                'email' => null,
                'password_hash' => null,
            ]);
            $accounts->saveOrFail($account);
        } else {
            $account = $accounts->newEntity([
                'attribution_enabled' => false,
            ]);
            $accounts->saveOrFail($account);
        }

        $identity = $identities->newEntity(
            [
                'account_id' => $account->id,
                'subject' => $claims->subject,
            ],
            [
                'accessibleFields' => [
                    'account_id' => true,
                ],
            ],
        );
        $identities->saveOrFail($identity);

        return $account;
    }
}
