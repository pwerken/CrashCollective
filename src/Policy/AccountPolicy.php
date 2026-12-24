<?php
declare(strict_types=1);

namespace App\Policy;

use App\Model\Entity\Account;
use Authorization\IdentityInterface;

final class AccountPolicy
{
    /**
     * @param \Authorization\IdentityInterface $identity Current identity.
     * @param \App\Model\Entity\Account $account Account used as policy resource.
     * @return bool
     */
    public function canAdministerSite(
        IdentityInterface $identity,
        Account $account,
    ): bool {
        $original = $identity->getOriginalData();

        return $original instanceof Account
            && (int)$original->id === (int)$account->id
            && (bool)$original->is_admin;
    }
}
