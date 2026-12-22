<?php
declare(strict_types=1);

namespace App\Policy;

use App\Model\Entity\Account;
use App\Model\Entity\Crash;
use App\Model\Entity\CrashMembership;
use Authorization\IdentityInterface;
use Cake\ORM\TableRegistry;

final class CrashPolicy
{
    /**
     * @param \App\Model\Entity\Account $identity Current account.
     * @param \App\Model\Entity\Crash $crash Crash.
     * @return bool
     */
    public function canView(IdentityInterface $identity, Crash $crash): bool
    {
        return $this->membership($this->account($identity), $crash) !== null;
    }

    /**
     * @param \App\Model\Entity\Account $identity Current account.
     * @param \App\Model\Entity\Crash $crash Crash.
     * @return bool
     */
    public function canManage(IdentityInterface $identity, Crash $crash): bool
    {
        return in_array(
            $this->membership($this->account($identity), $crash)?->role,
            ['owner', 'moderator'],
            true,
        );
    }

    /**
     * @param \App\Model\Entity\Account $identity Current account.
     * @param \App\Model\Entity\Crash $crash Crash.
     * @return bool
     */
    public function canDelete(IdentityInterface $identity, Crash $crash): bool
    {
        return $this->membership($this->account($identity), $crash)?->role
            === 'owner';
    }

    /**
     * @return \App\Model\Entity\CrashMembership|null
     */
    private function membership(Account $identity, Crash $crash): ?CrashMembership
    {
        /** @var \App\Model\Table\CrashMembershipsTable $memberships */
        $memberships = TableRegistry::getTableLocator()->get('CrashMemberships');

        return $memberships->find()
            ->where([
                'crash_id' => $crash->id,
                'account_id' => $identity->id,
            ])
            ->first();
    }

    /**
     * @return \App\Model\Entity\Account
     */
    private function account(IdentityInterface $identity): Account
    {
        $account = $identity->getOriginalData();
        if (!$account instanceof Account) {
            return new Account(['id' => -1]);
        }

        return $account;
    }
}
