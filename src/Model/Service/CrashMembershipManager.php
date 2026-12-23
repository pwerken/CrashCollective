<?php
declare(strict_types=1);

namespace App\Model\Service;

use App\Model\Entity\Account;
use App\Model\Entity\Crash;
use App\Model\Entity\CrashMembership;
use App\Model\Exception\CrashMembershipConflictException;
use App\Model\Exception\CrashNotVisibleException;
use App\Model\Exception\CrashPermissionException;
use App\Model\Table\CrashMembershipsTable;
use Cake\ORM\TableRegistry;

/**
 * Manages member addition, role changes, removal, and leaving.
 *
 * The manager owns permission checks and membership transitions. Ownership
 * transfer and join method validation stay in separate workflows.
 */
final class CrashMembershipManager
{
    /**
     * Create a crash and its owner membership in one transaction.
     *
     * @param \App\Model\Entity\Account $owner Crash owner.
     * @param array{name: string, description: string|null} $values Crash values.
     * @return \App\Model\Entity\Crash
     */
    public function create(Account $owner, array $values): Crash
    {
        if (
            !is_string($owner->commander_display_name)
            || trim($owner->commander_display_name) === ''
        ) {
            throw new CrashMembershipConflictException(
                'Set a commander display name before creating a crash.',
            );
        }

        /** @var \App\Model\Table\CrashesTable $crashes */
        $crashes = TableRegistry::getTableLocator()->get('Crashes');
        /** @var \App\Model\Table\CrashMembershipsTable $memberships */
        $memberships = TableRegistry::getTableLocator()->get('CrashMemberships');

        return $crashes->getConnection()->transactional(
            function () use ($owner, $values, $crashes, $memberships): Crash {
                $crash = $crashes->newEntity($values, [
                    'fields' => ['name', 'description'],
                ]);
                $savedCrash = $crashes->saveOrFail($crash);
                $membership = $memberships->newEntity([
                    'crash_id' => $savedCrash->id,
                    'account_id' => $owner->id,
                    'role' => 'owner',
                ]);
                $memberships->saveOrFail($membership);

                return $savedCrash;
            },
        );
    }

    /**
     * List crashes that the account currently belongs to.
     *
     * @param \App\Model\Entity\Account $account Current account.
     * @return list<array<string, bool|int|string|null>>
     */
    public function crashesFor(Account $account): array
    {
        /** @var \App\Model\Table\CrashMembershipsTable $memberships */
        $memberships = TableRegistry::getTableLocator()->get('CrashMemberships');
        $rows = $memberships->find()
            ->contain(['Crashes'])
            ->where(['CrashMemberships.account_id' => $account->id])
            ->orderBy(['Crashes.name' => 'ASC', 'Crashes.id' => 'ASC'])
            ->all();

        $result = [];
        foreach ($rows as $membership) {
            /** @var \App\Model\Entity\Crash $crash */
            $crash = $membership->crash;
            $result[] = $this->crashData($crash, (string)$membership->role);
        }

        return $result;
    }

    /**
     * Return members visible to a current crash member.
     *
     * @param \App\Model\Entity\Account $account Current account.
     * @param int $crashId Crash ID.
     * @return list<array<string, int|string|null>>
     */
    public function members(Account $account, int $crashId): array
    {
        /** @var \App\Model\Table\CrashMembershipsTable $memberships */
        $memberships = TableRegistry::getTableLocator()->get('CrashMemberships');
        if (!$this->isMember($memberships, $crashId, (int)$account->id)) {
            throw new CrashNotVisibleException(
                'The crash does not exist or is not visible to this account.',
            );
        }

        $rows = $memberships->find()
            ->select(['account_id', 'role', 'created_at'])
            ->contain(['Accounts' => ['fields' => [
                'id',
                'commander_display_name',
            ]]])
            ->where(['crash_id' => $crashId])
            ->orderBy(['account_id' => 'ASC'])
            ->all();
        /** @var \App\Model\Table\CrashDepositSharesTable $shares */
        $shares = TableRegistry::getTableLocator()->get('CrashDepositShares');
        $summaries = $shares->summariesForCrash($crashId);

        $result = [];
        foreach ($rows as $membership) {
            $result[] = $this->membershipData(
                $membership,
                $summaries[(int)$membership->account_id] ?? null,
            );
        }

        return $result;
    }

    /**
     * Promote or demote a membership.
     *
     * @param \App\Model\Entity\Account $account Current account.
     * @param int $crashId Crash ID.
     * @param int $accountId Target account ID.
     * @param string $role New member or moderator role.
     * @return array<string, int|string|null>
     */
    public function changeRole(
        Account $account,
        int $crashId,
        int $accountId,
        string $role,
    ): array {
        /** @var \App\Model\Table\CrashMembershipsTable $memberships */
        $memberships = TableRegistry::getTableLocator()->get('CrashMemberships');

        return $memberships->getConnection()->transactional(
            function () use (
                $account,
                $crashId,
                $accountId,
                $role,
                $memberships,
            ): array {
                $actor = $this->memberOrFail(
                    $memberships,
                    $crashId,
                    (int)$account->id,
                );
                $this->requireModerator($actor);
                $target = $this->memberOrFail(
                    $memberships,
                    $crashId,
                    $accountId,
                    'The target account is not a crash member.',
                );
                if ($target->role === 'owner') {
                    throw new CrashMembershipConflictException(
                        'Ownership transfer is handled by the crash ownership workflow.',
                    );
                }

                $memberships->patchEntity($target, ['role' => $role], [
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
     * Remove a non-owner membership.
     *
     * @param \App\Model\Entity\Account $account Current account.
     * @param int $crashId Crash ID.
     * @param int $accountId Target account ID.
     * @return void
     */
    public function remove(
        Account $account,
        int $crashId,
        int $accountId,
    ): void {
        /** @var \App\Model\Table\CrashMembershipsTable $memberships */
        $memberships = TableRegistry::getTableLocator()->get('CrashMemberships');
        $memberships->getConnection()->transactional(
            function () use ($account, $crashId, $accountId, $memberships): void {
                $actor = $this->memberOrFail(
                    $memberships,
                    $crashId,
                    (int)$account->id,
                );
                $this->requireModerator($actor);
                $target = $this->memberOrFail(
                    $memberships,
                    $crashId,
                    $accountId,
                    'The target account is not a crash member.',
                );
                if ($target->role === 'owner') {
                    throw new CrashMembershipConflictException(
                        'The crash owner shall remain a member until ownership changes.',
                    );
                }
                if ($actor->role === 'moderator' && $target->role === 'moderator') {
                    throw new CrashPermissionException(
                        'A moderator cannot remove another moderator.',
                    );
                }

                $memberships->deleteOrFail($target);
                $this->deleteSharingRules($crashId, $accountId);
                (new CrashBookmarkAccessService())->reconcileAccount($accountId);
            },
        );
    }

    /**
     * Leave a crash without removing its owner.
     *
     * @param \App\Model\Entity\Account $account Current account.
     * @param int $crashId Crash ID.
     * @return void
     */
    public function leave(Account $account, int $crashId): void
    {
        /** @var \App\Model\Table\CrashMembershipsTable $memberships */
        $memberships = TableRegistry::getTableLocator()->get('CrashMemberships');
        $memberships->getConnection()->transactional(
            function () use ($account, $crashId, $memberships): void {
                $membership = $this->memberOrFail(
                    $memberships,
                    $crashId,
                    (int)$account->id,
                );
                if ($membership->role === 'owner') {
                    throw new CrashMembershipConflictException(
                        'The owner shall transfer ownership or delete the crash before leaving.',
                    );
                }

                $memberships->deleteOrFail($membership);
                $this->deleteSharingRules($crashId, (int)$account->id);
                (new CrashBookmarkAccessService())->reconcileAccount(
                    (int)$account->id,
                );
            },
        );
    }

    /**
     * @return array<string, bool|int|string|null>
     */
    private function crashData(Crash $crash, string $role): array
    {
        return [
            'id' => $crash->id,
            'name' => $crash->name,
            'description' => $crash->description,
            'is_public' => (bool)$crash->is_public,
            'role' => $role,
        ];
    }

    /**
     * @param array{
     *   shared_bookmark_count: int,
     *   last_shared_bookmark_updated_at: string|null
     * }|null $sharingSummary Sharing contribution summary.
     * @return array<string, int|string|null>
     */
    private function membershipData(
        CrashMembership $membership,
        ?array $sharingSummary = null,
    ): array {
        $memberAccount = $membership->get('account');

        return [
            'account_id' => $membership->account_id,
            'commander_display_name' => $memberAccount?->commander_display_name,
            'role' => $membership->role,
            'created_at' => $membership->created_at
                ->toRfc3339String(),
            'shared_bookmark_count' => $sharingSummary['shared_bookmark_count'] ?? 0,
            'last_shared_bookmark_updated_at' => $sharingSummary['last_shared_bookmark_updated_at'] ?? null,
        ];
    }

    /**
     * @param \App\Model\Table\CrashMembershipsTable $memberships Membership table.
     * @param int $crashId Crash ID.
     * @param int $accountId Account ID.
     * @return bool
     */
    private function isMember(
        CrashMembershipsTable $memberships,
        int $crashId,
        int $accountId,
    ): bool {
        return $memberships->find()
            ->select(['crash_id'])
            ->where([
                'crash_id' => $crashId,
                'account_id' => $accountId,
            ])
            ->first() !== null;
    }

    /**
     * Remove a departing member's sharing rules and contribution links.
     *
     * @param int $crashId Crash ID.
     * @param int $accountId Departing account ID.
     * @return void
     */
    private function deleteSharingRules(int $crashId, int $accountId): void
    {
        TableRegistry::getTableLocator()
            ->get('ShareIncludeRules')
            ->deleteAll([
                'crash_id' => $crashId,
                'account_id' => $accountId,
            ]);
    }

    /**
     * @param \App\Model\Table\CrashMembershipsTable $memberships Membership table.
     * @param int $crashId Crash ID.
     * @param int $accountId Account ID.
     * @param string $message Failure message.
     * @return \App\Model\Entity\CrashMembership
     */
    private function memberOrFail(
        CrashMembershipsTable $memberships,
        int $crashId,
        int $accountId,
        string $message = 'The crash does not exist or is not visible to this account.',
    ): CrashMembership {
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
     * @param \App\Model\Entity\CrashMembership $membership Actor membership.
     * @return void
     */
    private function requireModerator(CrashMembership $membership): void
    {
        if (!in_array($membership->role, ['owner', 'moderator'], true)) {
            throw new CrashPermissionException(
                'The current player shall be a crash owner or moderator.',
            );
        }
    }
}
