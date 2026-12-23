<?php
declare(strict_types=1);

namespace App\Model\Service;

use App\Model\Entity\Account;
use App\Model\Entity\CrashMembership;
use App\Model\Exception\CrashMembershipConflictException;
use App\Model\Exception\CrashNotVisibleException;
use App\Model\Exception\CrashPermissionException;
use Cake\ORM\TableRegistry;

/**
 * Transfers crash ownership and applies deletion rules.
 *
 * The manager owns the unique-owner invariant and related transactions.
 * Ordinary member and join-request management stay in other workflows.
 */
final class CrashOwnershipManager
{
    /**
     * Transfer ownership from the current owner to a moderator.
     *
     * @param \App\Model\Entity\Account $account Current account.
     * @param int $crashId Crash ID.
     * @param int $accountId New owner account ID.
     * @return array<string, int|string>
     */
    public function transfer(Account $account, int $crashId, int $accountId): array
    {
        /** @var \App\Model\Table\CrashMembershipsTable $memberships */
        $memberships = TableRegistry::getTableLocator()->get('CrashMemberships');

        return $memberships->getConnection()->transactional(
            function () use ($account, $crashId, $accountId, $memberships): array {
                $actor = $this->membership(
                    $crashId,
                    (int)$account->id,
                );
                if ($actor->role !== 'owner') {
                    throw new CrashPermissionException(
                        'Only the crash owner can transfer ownership.',
                    );
                }

                $target = $this->membership(
                    $crashId,
                    $accountId,
                    'The target account is not a crash member.',
                );
                if ($target->role !== 'moderator') {
                    throw new CrashMembershipConflictException(
                        'Ownership can be transferred only to a current moderator.',
                    );
                }

                $memberships->patchEntity($actor, ['role' => 'moderator'], [
                    'fields' => ['role'],
                ]);
                $memberships->saveOrFail($actor);
                $memberships->patchEntity($target, ['role' => 'owner'], [
                    'fields' => ['role'],
                ]);
                $saved = $memberships->saveOrFail($target);

                $saved->account = $memberships->Accounts
                    ->get((int)$saved->account_id, fields: [
                        'id',
                        'commander_display_name',
                    ]);

                /** @var \App\Model\Table\CrashDepositSharesTable $shares */
                $shares = TableRegistry::getTableLocator()
                    ->get('CrashDepositShares');

                return $this->membershipData(
                    $saved,
                    $shares->summaryForMember($crashId, $accountId),
                );
            },
        );
    }

    /**
     * Delete a crash when the owner is its only member.
     *
     * @param \App\Model\Entity\Account $account Current account.
     * @param int $crashId Crash ID.
     * @return void
     */
    public function delete(Account $account, int $crashId): void
    {
        /** @var \App\Model\Table\CrashesTable $crashes */
        $crashes = TableRegistry::getTableLocator()->get('Crashes');
        /** @var \App\Model\Table\CrashMembershipsTable $memberships */
        $memberships = TableRegistry::getTableLocator()->get('CrashMemberships');
        $crashes->getConnection()->transactional(
            function () use ($account, $crashId, $crashes, $memberships): void {
                $membership = $this->membership(
                    $crashId,
                    (int)$account->id,
                );
                if ($membership->role !== 'owner') {
                    throw new CrashPermissionException(
                        'Only the crash owner can delete the crash.',
                    );
                }
                $otherMembers = $memberships->find()
                    ->where([
                        'crash_id' => $crashId,
                        'account_id !=' => $account->id,
                    ])
                    ->select(['account_id'])
                    ->first();
                if ($otherMembers !== null) {
                    throw new CrashMembershipConflictException(
                        'The crash cannot be deleted while other members remain.',
                    );
                }

                $crash = $crashes->get($crashId);
                $crashes->deleteOrFail($crash);
                (new CrashBookmarkAccessService())->reconcileAccount(
                    (int)$account->id,
                );
            },
        );
    }

    /**
     * @param int $crashId Crash ID.
     * @param int $accountId Account ID.
     * @param string $message Failure message.
     * @return \App\Model\Entity\CrashMembership
     */
    private function membership(
        int $crashId,
        int $accountId,
        string $message = 'The crash does not exist or is not visible to this account.',
    ): CrashMembership {
        /** @var \App\Model\Table\CrashMembershipsTable $memberships */
        $memberships = TableRegistry::getTableLocator()->get('CrashMemberships');
        /** @var \App\Model\Entity\CrashMembership|null $membership */
        $membership = $memberships->find()
            ->where([
                'crash_id' => $crashId,
                'account_id' => $accountId,
            ])
            ->first();
        if ($membership === null) {
            throw new CrashNotVisibleException($message);
        }

        return $membership;
    }

    /**
     * @param \App\Model\Entity\CrashMembership $membership Membership.
     * @return array<string, int|string|null>
     */
    /**
     * @param array{
     *   shared_bookmark_count: int,
     *   last_shared_bookmark_updated_at: string|null
     * } $sharingSummary Sharing contribution summary.
     */
    private function membershipData(
        CrashMembership $membership,
        array $sharingSummary,
    ): array {
        $memberAccount = $membership->get('account');

        return [
            'account_id' => $membership->account_id,
            'commander_display_name' => $memberAccount?->commander_display_name,
            'role' => $membership->role,
            'created_at' => $membership->created_at
                ->toRfc3339String(),
            'shared_bookmark_count' => $sharingSummary['shared_bookmark_count'],
            'last_shared_bookmark_updated_at' => $sharingSummary['last_shared_bookmark_updated_at'],
        ];
    }
}
