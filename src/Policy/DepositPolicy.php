<?php
declare(strict_types=1);

namespace App\Policy;

use App\Model\Entity\Account;
use App\Model\Entity\Deposit;
use Authorization\IdentityInterface;
use Cake\ORM\TableRegistry;

final class DepositPolicy
{
    /**
     * @param \App\Model\Entity\Account $identity Current account.
     * @param \App\Model\Entity\Deposit $deposit Deposit.
     * @return bool
     */
    public function canView(IdentityInterface $identity, Deposit $deposit): bool
    {
        $identity = $this->account($identity);
        if (
            $deposit->deposit_type === 'source'
            && (int)$deposit->account_id === (int)$identity->id
        ) {
            return true;
        }
        if (
            $deposit->deposit_type !== 'crash'
            || $deposit->crash_id === null
        ) {
            return false;
        }
        /** @var \App\Model\Table\CrashMembershipsTable $memberships */
        $memberships = TableRegistry::getTableLocator()->get('CrashMemberships');

        return $memberships->exists([
            'crash_id' => $deposit->crash_id,
            'account_id' => $identity->id,
        ]);
    }

    /**
     * @param \App\Model\Entity\Account $identity Current account.
     * @param \App\Model\Entity\Deposit $deposit Deposit.
     * @return bool
     */
    public function canDelete(IdentityInterface $identity, Deposit $deposit): bool
    {
        $identity = $this->account($identity);

        return $deposit->deposit_type === 'source'
            && (int)$deposit->account_id === (int)$identity->id;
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
